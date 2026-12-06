<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/** Atur mode db ganda (MySQL XAMPP <-> SQLite lokal), pindah data bolak-balik, dan bikin backup. */
class DatabasePortableService
{
    /** Urutan tabel dari induk ke anak biar foreign key aman. */
    public const CORE_TABLES = [
        'admin',
        'perangkat_hp',
        'qr_pairing_token',
        'log_perangkat_hp',
        'lemari',
        'rak',
        'boks',
        'bagian',
        'jenis_berkas',
        'master_field_preset',
        'template_field_berkas',
        'arsip_dokumen',
        'log_verifikasi_arsip',
    ];

    public static function activeDriverFilePath(): string
    {
        return storage_path('app/active_db_driver.txt');
    }

    public static function readActiveDriverFile(): ?string
    {
        $path = self::activeDriverFilePath();
        if (! is_file($path)) {
            return null;
        }
        $val = strtolower(trim((string) @file_get_contents($path)));

        return in_array($val, ['mysql', 'sqlite'], true) ? $val : null;
    }

    public function __construct(
        private readonly DynamicTableService $dynamicTable,
        private readonly MysqlDumpParser $dumpParser,
    ) {}

    /** Pastikan SQLite siap dipakai dari nol (bikin file, skema, & seed admin bila masih kosong). */
    public function ensureSqliteReady(): void
    {
        $this->ensureSchema('sqlite');
        if (! DB::connection('sqlite')->table('admin')->exists()) {
            $seedFile = dirname(base_path()).DIRECTORY_SEPARATOR.'sql'.DIRECTORY_SEPARATOR.'seed.sql';
            if (is_file($seedFile)) {
                $this->importMysqlDumpToSqlite((string) file_get_contents($seedFile));
            }
        }
    }

    public function ensureSchema(string $connection): void
    {
        $this->assertSupportedDriver($connection);

        if ($connection === 'sqlite') {
            $dbPath = (string) config('database.connections.sqlite.database');
            $dir = dirname($dbPath);
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            if (! is_file($dbPath)) {
                touch($dbPath);
            }
            $schemaFile = dirname(base_path()).DIRECTORY_SEPARATOR.'sql'.DIRECTORY_SEPARATOR.'schema_sqlite.sql';
            if (! is_file($schemaFile)) {
                throw new RuntimeException("File skema SQLite tidak ditemukan: {$schemaFile}");
            }
            DB::connection('sqlite')->getPdo()->exec((string) file_get_contents($schemaFile));

            return;
        }

        $schemaFile = dirname(base_path()).DIRECTORY_SEPARATOR.'sql'.DIRECTORY_SEPARATOR.'schema.sql';
        if (! is_file($schemaFile)) {
            throw new RuntimeException("File skema MySQL tidak ditemukan: {$schemaFile}");
        }
        $sql = (string) file_get_contents($schemaFile);
        $conn = DB::connection('mysql');
        foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $stmt) {
            $clean = trim(preg_replace('/^\s*--.*$/m', '', $stmt) ?? '');
            if ($clean === '' || preg_match('/^(CREATE DATABASE|USE)\b/i', $clean)) {
                continue;
            }
            $conn->unprepared($clean);
        }
    }

    /**
     * Pindahkan semua 13 tabel inti + tabel arsip_cat_* dari satu db ke db lain.
     *
     * @return array<string, int>
     */
    public function migrateData(string $from, string $to): array
    {
        $this->assertSupportedDriver($from);
        $this->assertSupportedDriver($to);
        if ($from === $to) {
            throw new InvalidArgumentException('Database sumber dan tujuan tidak boleh sama.');
        }

        $this->ensureSchema($to);

        $src = DB::connection($from);
        $dst = DB::connection($to);
        $summary = [];

        $this->setForeignKeys($dst, false);
        try {
            // 1. bersihkan dulu tabel lama di db tujuan
            $this->clearTargetTables($dst);

            foreach (self::CORE_TABLES as $table) {
                $rows = $src->table($table)->get()->map(static fn (object $r): array => (array) $r)->all();
                foreach (array_chunk($rows, 100) as $chunk) {
                    $dst->table($table)->insert($chunk);
                }
                $summary[$table] = count($rows);
            }

            // 3. salin semua tabel dinamis arsip_cat_<slug> beserta isinya
            $categories = $src->table('jenis_berkas')->whereNotNull('nama_tabel_fisik')->get();
            foreach ($categories as $cat) {
                $tbl = (string) $cat->nama_tabel_fisik;
                if (! $this->dynamicTable->tableExists($tbl, $from)) {
                    continue;
                }
                $this->dynamicTable->assertValidTableName($tbl);

                $fields = $src->table('template_field_berkas')
                    ->where('jenis_berkas_id', $cat->id)
                    ->orderBy('urutan')
                    ->get()
                    ->map(static fn (object $f): array => [
                        'nama_field' => (string) $f->nama_field,
                        'tipe_data' => (string) $f->tipe_data,
                    ])->all();

                // kolom lama di tabel sumber tetap ikut disalin biar gak hilang
                $srcCols = $this->dynamicTable->getExistingColumns($tbl, $from);
                $known = array_flip(array_merge(
                    ['id', 'arsip_id', 'perangkat_id', 'boks_id', 'status', 'catatan_custom', 'scanned_at', 'verified_at', 'deleted_at'],
                    array_column($fields, 'nama_field')
                ));
                foreach ($srcCols as $col) {
                    if (! isset($known[$col])) {
                        $fields[] = ['nama_field' => $col, 'tipe_data' => 'TEXT'];
                    }
                }

                $dst->statement("DROP TABLE IF EXISTS `{$tbl}`");
                $this->dynamicTable->createCategoryTable($tbl, $fields, $to);

                $dynRows = $src->table($tbl)->get()->map(static fn (object $r): array => (array) $r)->all();
                foreach (array_chunk($dynRows, 100) as $chunk) {
                    $dst->table($tbl)->insert($chunk);
                }
                $summary[$tbl] = count($dynRows);
            }
        } finally {
            $this->setForeignKeys($dst, true);
        }

        return $summary;
    }

    /**
     * Bikin backup ganda: file JSON portable + file bawaan (.sqlite atau .sql).
     *
     * @return array{driver: string, files: list<string>}
     */
    public function createBackup(?string $targetDir = null): array
    {
        $dir = $targetDir ?: dirname(base_path()).DIRECTORY_SEPARATOR.'backups';
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $driver = DB::getDriverName();
        $stamp = now()->format('Ymd_His');
        $files = [];

        // 1. simpan backup versi JSON portable
        $dump = [
            'app' => 'ArsipScan',
            'exported_at_wib' => now()->toIso8601String(),
            'source_driver' => $driver,
            'core_tables' => [],
            'dynamic_tables' => [],
        ];
        foreach (self::CORE_TABLES as $table) {
            $dump['core_tables'][$table] = DB::table($table)->get()->all();
        }
        $dynTables = DB::table('jenis_berkas')->whereNotNull('nama_tabel_fisik')->pluck('nama_tabel_fisik')->all();
        foreach ($dynTables as $tbl) {
            if (is_string($tbl) && $this->dynamicTable->tableExists($tbl)) {
                $dump['dynamic_tables'][$tbl] = DB::table($tbl)->get()->all();
            }
        }

        $jsonFile = $dir.DIRECTORY_SEPARATOR."arsip_portable_{$stamp}.json";
        file_put_contents($jsonFile, json_encode($dump, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $files[] = $jsonFile;

        // 2. simpan backup asli sesuai db yang lagi aktif
        if ($driver === 'sqlite') {
            $sqliteCopy = $dir.DIRECTORY_SEPARATOR."arsip_sqlite_{$stamp}.sqlite";
            $escaped = str_replace("'", "''", $sqliteCopy);
            DB::connection('sqlite')->statement("VACUUM INTO '{$escaped}'");
            $files[] = $sqliteCopy;

            // ikut simpan file .sql siap import langsung ke phpMyAdmin XAMPP
            $mysqlExportFile = $dir.DIRECTORY_SEPARATOR."arsip_untuk_xampp_{$stamp}.sql";
            file_put_contents($mysqlExportFile, $this->exportToMysqlSql('sqlite'));
            $files[] = $mysqlExportFile;
        } else {
            $sqlFile = $dir.DIRECTORY_SEPARATOR."arsip_mysql_{$stamp}.sql";
            $mysqldump = is_file('C:\\xampp\\mysql\\bin\\mysqldump.exe') ? 'C:\\xampp\\mysql\\bin\\mysqldump.exe' : 'mysqldump';
            $dbName = (string) config('database.connections.mysql.database');
            $user = (string) config('database.connections.mysql.username', 'root');
            $host = (string) config('database.connections.mysql.host', '127.0.0.1');
            $port = (string) config('database.connections.mysql.port', '3306');
            $pass = (string) config('database.connections.mysql.password', '');

            $args = [
                escapeshellarg($mysqldump),
                '--single-transaction',
                '--routines',
                '-h', escapeshellarg($host),
                '-P', escapeshellarg($port),
                '-u', escapeshellarg($user),
            ];
            if ($pass !== '') {
                $args[] = '-p'.escapeshellarg($pass);
            }
            $args[] = escapeshellarg($dbName);
            $cmd = implode(' ', $args).' > '.escapeshellarg($sqlFile);
            exec($cmd, $out, $exitCode);
            if ($exitCode === 0 && is_file($sqlFile) && filesize($sqlFile) > 0) {
                $files[] = $sqlFile;
            } elseif (is_file($sqlFile)) {
                @unlink($sqlFile);
            }
        }

        return ['driver' => $driver, 'files' => $files];
    }

    public function switchEnvConnection(string $driver): void
    {
        $this->assertSupportedDriver($driver);
        if ($driver === 'sqlite') {
            $this->ensureSqliteReady();
        } else {
            $this->ensureSchema($driver);
        }

        $dir = dirname(self::activeDriverFilePath());
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents(self::activeDriverFilePath(), $driver);
        config(['database.default' => $driver]);

        $envFile = base_path('.env');
        if (is_file($envFile)) {
            $content = (string) file_get_contents($envFile);
            if (preg_match('/^DB_CONNECTION=.*$/m', $content)) {
                $content = (string) preg_replace('/^DB_CONNECTION=.*$/m', "DB_CONNECTION={$driver}", $content, 1);
            } else {
                $content .= "\nDB_CONNECTION={$driver}\n";
            }
            file_put_contents($envFile, $content);
        }
    }

    /**
     * Cek apakah MySQL XAMPP & SQLite lokal siap dipakai, sekalian hitung jumlah arsipnya.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $active = DB::getDriverName();
        $probe = function (string $conn): array {
            try {
                if ($conn === 'sqlite') {
                    $path = (string) config('database.connections.sqlite.database');
                    if (! is_file($path)) {
                        return ['ready' => false, 'arsip' => 0, 'kategori' => 0, 'detail' => 'Belum dibuat (otomatis dibuat saat dipakai)'];
                    }
                }
                $db = DB::connection($conn);
                $db->getPdo();
                $arsip = $db->table('arsip_dokumen')->whereNull('deleted_at')->where('status', '!=', 'DELETED')->count();
                $kat = $db->table('jenis_berkas')->where('is_active', 1)->count();

                return ['ready' => true, 'arsip' => $arsip, 'kategori' => $kat, 'detail' => 'Siap digunakan'];
            } catch (\Throwable) {
                return [
                    'ready' => false,
                    'arsip' => 0,
                    'kategori' => 0,
                    'detail' => $conn === 'mysql' ? 'MySQL XAMPP belum aktif / database belum dibuat' : 'Belum diinisialisasi',
                ];
            }
        };

        return [
            'active_driver' => $active,
            'mysql' => $probe('mysql'),
            'sqlite' => $probe('sqlite'),
            'mysql_database' => (string) config('database.connections.mysql.database'),
            'sqlite_file' => basename((string) config('database.connections.sqlite.database')),
            'sqlite_path' => (string) config('database.connections.sqlite.database'),
        ];
    }

    /** Ekspor seluruh data (13 tabel inti + arsip_cat_*) menjadi file .sql siap import di phpMyAdmin/XAMPP. */
    public function exportToMysqlSql(?string $connection = null): string
    {
        $src = DB::connection($connection);
        $driver = $src->getDriverName();
        $schemaFile = dirname(base_path()).DIRECTORY_SEPARATOR.'sql'.DIRECTORY_SEPARATOR.'schema.sql';
        if (! is_file($schemaFile)) {
            throw new RuntimeException("File skema MySQL tidak ditemukan: {$schemaFile}");
        }

        $out = [
            '-- Export SQL ArsipScan siap import ke MySQL / MariaDB (phpMyAdmin XAMPP)',
            '-- Sumber: '.$driver.' | Waktu (WIB): '.now()->toDateTimeString(),
            'SET NAMES utf8mb4;',
            "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';",
            'SET FOREIGN_KEY_CHECKS = 0;',
            '',
        ];

        // 1. sertakan CREATE TABLE IF NOT EXISTS untuk 13 tabel inti (tanpa CREATE DATABASE/USE)
        foreach (preg_split('/;\s*(?:\r?\n|$)/', (string) file_get_contents($schemaFile)) ?: [] as $stmt) {
            $clean = trim(preg_replace('/^\s*--.*$/m', '', $stmt) ?? '');
            if ($clean === '' || preg_match('/^(CREATE DATABASE|USE)\b/i', $clean)) {
                continue;
            }
            $out[] = $clean.';';
        }
        $out[] = '';

        // 2. kosongkan data lama di 13 tabel inti (child -> parent) agar import aman diulang
        foreach (array_reverse(self::CORE_TABLES) as $tbl) {
            $out[] = "DELETE FROM `{$tbl}`;";
        }
        $out[] = '';

        // 3. tulis INSERT untuk 13 tabel inti (parent -> child)
        foreach (self::CORE_TABLES as $tbl) {
            $out = array_merge($out, $this->buildInsertSqlLines($src, $tbl));
        }

        // 4. tulis CREATE TABLE + INSERT untuk semua tabel dinamis arsip_cat_*
        $reservedDyn = array_flip([
            'id', 'arsip_id', 'perangkat_id', 'boks_id', 'status',
            'catatan_custom', 'scanned_at', 'verified_at', 'deleted_at',
        ]);
        $categories = $src->table('jenis_berkas')->whereNotNull('nama_tabel_fisik')->get();
        foreach ($categories as $cat) {
            $tbl = (string) $cat->nama_tabel_fisik;
            if (! MysqlDumpParser::isDynamicCategoryTable($tbl) || ! $this->dynamicTable->tableExists($tbl, $connection)) {
                continue;
            }
            $cols = $this->dynamicTable->getExistingColumns($tbl, $connection);
            $typeByCol = $src->table('template_field_berkas')
                ->where('jenis_berkas_id', $cat->id)
                ->pluck('tipe_data', 'nama_field')
                ->all();
            $fields = [];
            foreach ($cols as $col) {
                if (! isset($reservedDyn[$col]) && preg_match('/^[a-z][a-z0-9_]{0,49}$/', $col)) {
                    $fields[] = ['nama_field' => $col, 'tipe_data' => (string) ($typeByCol[$col] ?? 'TEXT')];
                }
            }

            $out[] = "DROP TABLE IF EXISTS `{$tbl}`;";
            $out[] = $this->dynamicTable->buildMysqlCreateTableSql($tbl, $fields, false).';';
            $out = array_merge($out, $this->buildInsertSqlLines($src, $tbl));
        }

        $out[] = 'SET FOREIGN_KEY_CHECKS = 1;';

        return implode("\n", $out)."\n";
    }

    /** @return list<string> */
    private function buildInsertSqlLines(\Illuminate\Database\Connection $src, string $table): array
    {
        $rows = $src->table($table)->get();
        if ($rows->isEmpty()) {
            return [];
        }

        $cols = array_keys((array) $rows->first());
        $colSql = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $cols));
        $lines = [];

        foreach ($rows->chunk(50) as $chunk) {
            $tuples = [];
            foreach ($chunk as $row) {
                $arr = (array) $row;
                $vals = array_map(fn (string $c): string => $this->quoteMysqlValue($arr[$c] ?? null), $cols);
                $tuples[] = '('.implode(', ', $vals).')';
            }
            $lines[] = "INSERT INTO `{$table}` ({$colSql}) VALUES\n".implode(",\n", $tuples).';';
        }
        $lines[] = '';

        return $lines;
    }

    private function quoteMysqlValue(mixed $val): string
    {
        if ($val === null) {
            return 'NULL';
        }
        if (is_int($val) || is_float($val)) {
            return (string) $val;
        }
        $escaped = str_replace(
            ['\\', "'", "\r", "\n", "\0"],
            ['\\\\', "\\'", '\\r', '\\n', '\\0'],
            (string) $val
        );

        return "'{$escaped}'";
    }

    /**
     * Import file .sql hasil download phpMyAdmin/mysqldump XAMPP langsung ke SQLite lokal.
     *
     * @return array<string, int>
     */
    public function importMysqlDumpToSqlite(string $sqlContent): array
    {
        $sql = ltrim($sqlContent, "\xEF\xBB\xBF");
        if (trim($sql) === '') {
            throw new InvalidArgumentException('Isi file .sql kosong.');
        }

        $parsed = $this->dumpParser->parse($sql, self::CORE_TABLES);
        if ($parsed['inserts'] === []) {
            throw new InvalidArgumentException('Tidak ditemukan data INSERT tabel ArsipScan di file .sql tersebut.');
        }

        $this->ensureSchema('sqlite');
        $dst = DB::connection('sqlite');
        $coreAllowed = array_flip(self::CORE_TABLES);
        $summary = [];

        $this->setForeignKeys($dst, false);
        try {
            $dst->beginTransaction();

            // 1. kosongkan tabel lama di sqlite dulu
            $this->clearTargetTables($dst);

            // 2. bikin ulang tabel dinamis arsip_cat_* dari CREATE TABLE di file .sql
            $reservedDyn = array_flip([
                'id', 'arsip_id', 'perangkat_id', 'boks_id', 'status',
                'catatan_custom', 'scanned_at', 'verified_at', 'deleted_at',
            ]);
            foreach ($parsed['dynamic_columns'] as $tbl => $cols) {
                $this->dynamicTable->assertValidTableName($tbl);
                $fields = [];
                foreach ($cols as $col) {
                    if (! isset($reservedDyn[$col])) {
                        $fields[] = ['nama_field' => $col, 'tipe_data' => 'TEXT'];
                    }
                }
                $dst->statement("DROP TABLE IF EXISTS `{$tbl}`");
                $this->dynamicTable->createCategoryTable($tbl, $fields, 'sqlite');
            }

            // 3. masukkan datanya, tabel utama dulu baru arsip_cat_*
            $orderedTables = array_merge(self::CORE_TABLES, array_keys($parsed['dynamic_columns']));
            foreach ($parsed['inserts'] as $tbl => $_) {
                if (! in_array($tbl, $orderedTables, true)) {
                    $orderedTables[] = $tbl;
                }
            }

            foreach ($orderedTables as $tbl) {
                if (empty($parsed['inserts'][$tbl])) {
                    continue;
                }
                $isCore = isset($coreAllowed[$tbl]);
                $isDyn = MysqlDumpParser::isDynamicCategoryTable($tbl);
                if (! $isCore && ! $isDyn) {
                    continue;
                }
                if ($isDyn && ! $this->dynamicTable->tableExists($tbl, 'sqlite')) {
                    // jaga-jaga kalau file .sql cuma berisi INSERT tanpa CREATE TABLE
                    $inferredCols = $parsed['inserts'][$tbl][0]['columns'] ?? [];
                    $fields = [];
                    foreach ($inferredCols as $c) {
                        if (! isset($reservedDyn[$c])) {
                            $fields[] = ['nama_field' => $c, 'tipe_data' => 'TEXT'];
                        }
                    }
                    $this->dynamicTable->createCategoryTable($tbl, $fields, 'sqlite');
                }

                $targetCols = array_map(
                    static fn (object $r): string => (string) $r->name,
                    $dst->select("PRAGMA table_info(`{$tbl}`)")
                );
                $targetColSet = array_flip($targetCols);
                $inserted = 0;

                foreach ($parsed['inserts'][$tbl] as $batch) {
                    $colList = $batch['columns'] ?? ($parsed['table_columns'][$tbl] ?? $targetCols);
                    $rowsToInsert = [];
                    foreach ($batch['rows'] as $tuple) {
                        $assoc = [];
                        foreach ($colList as $idx => $colName) {
                            if (isset($targetColSet[$colName]) && array_key_exists($idx, $tuple)) {
                                $assoc[$colName] = $tuple[$idx];
                            }
                        }
                        if ($assoc !== []) {
                            $rowsToInsert[] = $assoc;
                        }
                    }
                    foreach (array_chunk($rowsToInsert, 100) as $chunk) {
                        $dst->table($tbl)->insert($chunk);
                        $inserted += count($chunk);
                    }
                }
                $summary[$tbl] = $inserted;
            }

            // batalin import kalau gak ada akun admin biar gak kekunci keluar
            if (($summary['admin'] ?? 0) === 0) {
                throw new InvalidArgumentException('File .sql tidak berisi tabel admin ArsipScan yang valid (import dibatalkan agar data lama aman).');
            }

            $dst->commit();
        } catch (\Throwable $e) {
            if ($dst->transactionLevel() > 0) {
                $dst->rollBack();
            }
            throw $e;
        } finally {
            $this->setForeignKeys($dst, true);
        }

        return $summary;
    }

    private function clearTargetTables(\Illuminate\Database\Connection $dst): void
    {
        $oldDyn = $dst->table('jenis_berkas')->whereNotNull('nama_tabel_fisik')->pluck('nama_tabel_fisik')->all();
        foreach ($oldDyn as $tbl) {
            if (is_string($tbl) && MysqlDumpParser::isDynamicCategoryTable($tbl)) {
                $dst->statement("DROP TABLE IF EXISTS `{$tbl}`");
            }
        }
        foreach (array_reverse(self::CORE_TABLES) as $tbl) {
            $dst->table($tbl)->delete();
        }
    }

    private function assertSupportedDriver(string $driver): void
    {
        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new InvalidArgumentException("Engine database harus 'mysql' atau 'sqlite', diterima: {$driver}");
        }
    }

    private function setForeignKeys(\Illuminate\Database\Connection $conn, bool $enabled): void
    {
        if ($conn->getDriverName() === 'sqlite') {
            $conn->statement('PRAGMA foreign_keys = '.($enabled ? 'ON' : 'OFF'));
        } else {
            $conn->statement('SET FOREIGN_KEY_CHECKS = '.($enabled ? '1' : '0'));
        }
    }
}
