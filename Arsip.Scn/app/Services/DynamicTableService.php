<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Urus tabel dinamis per jenis dokumen (arsip_cat_<slug>). Semua nama tabel/kolom disaring biar bebas SQL injection. */
class DynamicTableService
{
    private const TABLE_PREFIX = 'arsip_cat_';

    private const RESERVED_COLUMNS = [
        'id', 'arsip_id', 'perangkat_id', 'boks_id', 'status',
        'catatan_custom', 'scanned_at', 'verified_at', 'deleted_at',
        'select', 'table', 'where', 'from', 'index', 'key', 'order', 'group', 'values',
    ];

    public function sanitizeFieldName(string $raw): string
    {
        $slug = strtolower(trim($raw));
        $slug = preg_replace('/[^a-z0-9]+/', '_', $slug) ?? '';
        $slug = trim($slug, '_');
        if ($slug === '' || ! preg_match('/^[a-z]/', $slug)) {
            $slug = 'f_'.$slug;
        }
        $slug = substr($slug, 0, 48);

        if (in_array($slug, self::RESERVED_COLUMNS, true)) {
            $slug = 'field_'.$slug;
        }
        $this->assertValidColumnName($slug);

        return $slug;
    }

    public function buildUniqueTableName(string $kodeBagian, string $kodeBerkas): string
    {
        $raw = strtolower(trim($kodeBagian.'_'.$kodeBerkas));
        $slug = trim(preg_replace('/[^a-z0-9]+/', '_', $raw) ?? '', '_');
        $slug = substr($slug ?: 'kategori', 0, 44);
        $base = self::TABLE_PREFIX.$slug;

        $candidate = $base;
        $counter = 2;
        while ($this->tableExists($candidate)) {
            $candidate = substr($base, 0, 56).'_'.$counter;
            $counter++;
        }

        $this->assertValidTableName($candidate);

        return $candidate;
    }

    public function assertValidTableName(string $tableName): void
    {
        if (! preg_match('/^arsip_cat_[a-z0-9_]{1,50}$/', $tableName)) {
            throw new InvalidArgumentException("Nama tabel fisik tidak valid: {$tableName}");
        }
    }

    public function assertValidColumnName(string $column): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]{0,49}$/', $column) || in_array($column, self::RESERVED_COLUMNS, true)) {
            throw new InvalidArgumentException("Nama kolom tidak valid atau reserved: {$column}");
        }
    }

    public function tableExists(string $tableName, ?string $connection = null): bool
    {
        $conn = DB::connection($connection);
        if ($conn->getDriverName() === 'sqlite') {
            $row = $conn->selectOne(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1",
                [$tableName]
            );

            return $row !== null;
        }

        $row = $conn->selectOne(
            'SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1',
            [$tableName]
        );

        return $row !== null;
    }

    /** @return list<string> */
    public function listExistingCategoryTables(?string $connection = null): array
    {
        $conn = DB::connection($connection);
        if ($conn->getDriverName() === 'sqlite') {
            $rows = $conn->select(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'arsip_cat_%'"
            );

            return array_map(static fn (object $r): string => (string) $r->name, $rows);
        }

        $rows = $conn->select(
            "SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'arsip_cat_%'"
        );

        return array_map(static fn (object $r): string => (string) $r->TABLE_NAME, $rows);
    }

    /** @return list<string> */
    public function getExistingColumns(string $tableName, ?string $connection = null): array
    {
        $this->assertValidTableName($tableName);
        $conn = DB::connection($connection);
        if ($conn->getDriverName() === 'sqlite') {
            $rows = $conn->select("PRAGMA table_info(`{$tableName}`)");

            return array_map(static fn (object $r): string => (string) $r->name, $rows);
        }

        $rows = $conn->select(
            'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$tableName]
        );

        return array_map(static fn (object $r): string => (string) $r->COLUMN_NAME, $rows);
    }

    /**
     * Bikin tabel fisik baru buat satu jenis dokumen (jalan di MySQL & SQLite).
     *
     * @param array<int, array{nama_field: string, tipe_data?: string}> $fields
     */
    public function createCategoryTable(string $tableName, array $fields, ?string $connection = null): void
    {
        $this->assertValidTableName($tableName);
        $conn = DB::connection($connection);

        if ($conn->getDriverName() === 'sqlite') {
            $colsBlock = $this->buildDynamicColumnsSql($fields);
            $fkSuffix = substr(md5($tableName), 0, 10);
            $ddl = <<<SQL
CREATE TABLE IF NOT EXISTS `{$tableName}` (
    `id` INTEGER PRIMARY KEY AUTOINCREMENT,
    `arsip_id` INTEGER NOT NULL UNIQUE,
    `perangkat_id` INTEGER NULL,
    `boks_id` INTEGER NOT NULL,
    `status` TEXT NOT NULL DEFAULT 'PENDING' CHECK (`status` IN ('PENDING', 'APPROVED', 'DELETED')),
{$colsBlock}    `catatan_custom` TEXT NULL,
    `scanned_at` TEXT NOT NULL DEFAULT (datetime('now', '+7 hours')),
    `verified_at` TEXT NULL,
    `deleted_at` TEXT NULL,
    FOREIGN KEY (`arsip_id`) REFERENCES `arsip_dokumen`(`id`) ON UPDATE CASCADE ON DELETE CASCADE,
    FOREIGN KEY (`boks_id`) REFERENCES `boks`(`id`) ON UPDATE CASCADE ON DELETE RESTRICT
)
SQL;
            $conn->statement($ddl);
            $conn->statement("CREATE INDEX IF NOT EXISTS `idx_{$fkSuffix}_status` ON `{$tableName}` (`status`, `scanned_at`)");

            return;
        }

        $conn->statement($this->buildMysqlCreateTableSql($tableName, $fields, true));
    }

    /**
     * Rakit DDL MySQL untuk tabel kategori arsip_cat_<slug> (dipakai createCategoryTable & export .sql).
     *
     * @param array<int, array{nama_field: string, tipe_data?: string}> $fields
     */
    public function buildMysqlCreateTableSql(string $tableName, array $fields, bool $ifNotExists = true): string
    {
        $this->assertValidTableName($tableName);
        $colsBlock = $this->buildDynamicColumnsSql($fields);
        $fkSuffix = substr(md5($tableName), 0, 10);
        $clause = $ifNotExists ? 'CREATE TABLE IF NOT EXISTS' : 'CREATE TABLE';

        return <<<SQL
{$clause} `{$tableName}` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `arsip_id` BIGINT UNSIGNED NOT NULL UNIQUE,
    `perangkat_id` BIGINT UNSIGNED NULL,
    `boks_id` BIGINT UNSIGNED NOT NULL,
    `status` ENUM('PENDING', 'APPROVED', 'DELETED') NOT NULL DEFAULT 'PENDING',
{$colsBlock}    `catatan_custom` JSON NULL,
    `scanned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `verified_at` TIMESTAMP NULL,
    `deleted_at` TIMESTAMP NULL,
    INDEX `idx_{$fkSuffix}_status` (`status`, `scanned_at`),
    CONSTRAINT `fk_{$fkSuffix}_arsip`
        FOREIGN KEY (`arsip_id`) REFERENCES `arsip_dokumen`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_{$fkSuffix}_boks`
        FOREIGN KEY (`boks_id`) REFERENCES `boks`(`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL;
    }

    /** @param array<int, array{nama_field: string, tipe_data?: string}> $fields */
    private function buildDynamicColumnsSql(array $fields): string
    {
        $dynamicCols = [];
        $seen = [];
        foreach ($fields as $field) {
            $col = $this->sanitizeFieldName((string) $field['nama_field']);
            if (isset($seen[$col])) {
                continue;
            }
            $seen[$col] = true;
            $sqlType = $this->columnSqlType($field['tipe_data'] ?? 'TEXT');
            $dynamicCols[] = "    `{$col}` {$sqlType} NULL";
        }

        return $dynamicCols ? implode(",\n", $dynamicCols).",\n" : '';
    }

    /**
     * Tambah kolom baru kalau admin centang kolom tambahan; kolom lama tetap disimpan biar data lawas aman.
     *
     * @param array<int, array{nama_field: string, tipe_data?: string}> $fields
     */
    public function ensureColumnsExist(string $tableName, array $fields, ?string $connection = null): void
    {
        $this->assertValidTableName($tableName);
        if (! $this->tableExists($tableName, $connection)) {
            $this->createCategoryTable($tableName, $fields, $connection);
            return;
        }

        $conn = DB::connection($connection);
        $isSqlite = $conn->getDriverName() === 'sqlite';
        $existing = array_flip($this->getExistingColumns($tableName, $connection));
        foreach ($fields as $field) {
            $col = $this->sanitizeFieldName((string) $field['nama_field']);
            if (isset($existing[$col])) {
                continue;
            }
            $sqlType = $this->columnSqlType($field['tipe_data'] ?? 'TEXT');
            $suffix = $isSqlite ? '' : ' AFTER `status`';
            $conn->statement("ALTER TABLE `{$tableName}` ADD COLUMN `{$col}` {$sqlType} NULL{$suffix}");
            $existing[$col] = true;
        }
    }

    /**
     * Samakan isi 1 data arsip ke tabel fisik kategorinya.
     *
     * @param array<string, mixed> $fieldValues
     */
    public function syncRow(
        string $tableName,
        int $arsipId,
        ?int $perangkatId,
        int $boksId,
        string $status,
        array $fieldValues,
        ?string $verifiedAt = null,
        ?string $deletedAt = null,
    ): void {
        $this->assertValidTableName($tableName);
        if (! $this->tableExists($tableName)) {
            return;
        }

        $existingCols = array_flip($this->getExistingColumns($tableName));
        $payload = [
            'perangkat_id' => $perangkatId,
            'boks_id' => $boksId,
            'status' => $status,
            'verified_at' => $verifiedAt,
            'deleted_at' => $deletedAt,
        ];

        $customExtra = [];
        foreach ($fieldValues as $key => $val) {
            $strVal = is_scalar($val) ? trim((string) $val) : '';
            if (isset($existingCols[$key]) && ! in_array($key, self::RESERVED_COLUMNS, true)) {
                $payload[$key] = $strVal !== '' ? $strVal : null;
            } elseif ($strVal !== '') {
                $customExtra[$key] = $strVal;
            }
        }
        $payload['catatan_custom'] = $customExtra ? json_encode($customExtra, JSON_UNESCAPED_UNICODE) : null;

        $exists = DB::table($tableName)->where('arsip_id', $arsipId)->exists();
        if ($exists) {
            DB::table($tableName)->where('arsip_id', $arsipId)->update($payload);
        } else {
            $payload['arsip_id'] = $arsipId;
            $payload['scanned_at'] = now();
            DB::table($tableName)->insert($payload);
        }
    }

    public function updateStatus(
        string $tableName,
        int $arsipId,
        string $status,
        ?string $verifiedAt = null,
        ?string $deletedAt = null,
    ): void {
        $this->assertValidTableName($tableName);
        if (! $this->tableExists($tableName)) {
            return;
        }

        DB::table($tableName)->where('arsip_id', $arsipId)->update([
            'status' => $status,
            'verified_at' => $verifiedAt,
            'deleted_at' => $deletedAt,
        ]);
    }

    /**
     * Ambil baris isi tabel kategori sekalian info lokasi lemari/rak/boks.
     *
     * @param list<string> $fieldNames
     * @return array<int, object>
     */
    public function fetchRows(string $tableName, array $fieldNames, ?string $status = null, ?string $q = null, int $limit = 100): array
    {
        $this->assertValidTableName($tableName);
        if (! $this->tableExists($tableName)) {
            return [];
        }

        $existing = array_flip($this->getExistingColumns($tableName));
        $locExpr = DB::getDriverName() === 'sqlite'
            ? "(l.kode_lemari || ' > ' || r.kode_rak || ' > ' || b.kode_boks) AS lokasi_fisik"
            : "CONCAT(l.kode_lemari, ' > ', r.kode_rak, ' > ', b.kode_boks) AS lokasi_fisik";
        $select = [
            't.id', 't.arsip_id', 't.status', 't.scanned_at', 't.verified_at', 't.catatan_custom',
            'a.judul_dokumen',
            DB::raw("COALESCE(p.nama_perangkat, 'Input Admin') AS nama_perangkat"),
            DB::raw($locExpr),
            'l.ruangan',
        ];
        $validDynamic = [];
        foreach ($fieldNames as $fn) {
            if (isset($existing[$fn]) && ! in_array($fn, self::RESERVED_COLUMNS, true)) {
                $select[] = "t.{$fn}";
                $validDynamic[] = $fn;
            }
        }

        $query = DB::table("{$tableName} as t")
            ->join('arsip_dokumen as a', 'a.id', '=', 't.arsip_id')
            ->leftJoin('perangkat_hp as p', 'p.id', '=', 't.perangkat_id')
            ->join('boks as b', 'b.id', '=', 't.boks_id')
            ->join('rak as r', 'r.id', '=', 'b.rak_id')
            ->join('lemari as l', 'l.id', '=', 'r.lemari_id')
            ->select($select)
            ->where('t.status', '!=', 'DELETED');

        if ($status && in_array($status, ['PENDING', 'APPROVED'], true)) {
            $query->where('t.status', $status);
        }

        if ($q !== null && trim($q) !== '') {
            $like = '%'.trim($q).'%';
            $query->where(function ($sub) use ($like, $validDynamic) {
                $sub->where('a.judul_dokumen', 'LIKE', $like)
                    ->orWhere('a.raw_ocr_text', 'LIKE', $like);
                foreach ($validDynamic as $col) {
                    $sub->orWhere("t.{$col}", 'LIKE', $like);
                }
            });
        }

        return $query->orderByDesc('t.scanned_at')->limit($limit)->get()->all();
    }

    private function columnSqlType(string $tipeData): string
    {
        // pakai VARCHAR biar hasil bacaan OCR yang formatnya bebas gak gagal masuk DB
        return match (strtoupper($tipeData)) {
            'NUMBER', 'CURRENCY', 'DATE' => 'VARCHAR(120)',
            default => 'VARCHAR(255)',
        };
    }
}
