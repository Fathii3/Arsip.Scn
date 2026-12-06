<?php

namespace App\Http\Controllers;

use App\Services\DatabasePortableService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StorageController extends Controller
{
    public function __construct(private readonly DatabasePortableService $portable) {}

    public function status(): JsonResponse
    {
        return response()->json(array_merge(['ok' => true], $this->portable->status()));
    }

    public function switchDriver(Request $request): JsonResponse
    {
        $data = $request->validate([
            'driver' => ['required', 'in:mysql,sqlite'],
            'sync_data' => ['nullable', 'boolean'],
        ]);

        $target = $data['driver'];
        $current = DB::getDriverName();
        $syncData = (bool) ($data['sync_data'] ?? true);

        // cek dulu db tujuannya siap atau enggak biar admin gak kekunci keluar
        try {
            $this->portable->ensureSchema($target);
            DB::connection($target)->getPdo();
        } catch (\Throwable) {
            $msg = $target === 'mysql'
                ? 'MySQL (XAMPP) belum aktif atau database db_arsip_scan belum dibuat di phpMyAdmin.'
                : 'Gagal menyiapkan file database SQLite lokal.';

            return response()->json(['ok' => false, 'message' => $msg, 'code' => 'DB_UNREACHABLE'], 409);
        }

        $synced = null;
        $targetHasAdmin = DB::connection($target)->table('admin')->exists();
        if ($target !== $current && ($syncData || ! $targetHasAdmin)) {
            $synced = $this->portable->migrateData($current, $target);
        }

        $this->portable->switchEnvConnection($target);

        $label = $target === 'sqlite' ? 'SQLite Lokal' : 'MySQL (XAMPP)';
        $extra = $synced !== null ? ' & ' . array_sum($synced) . ' baris data ikut disalin' : '';

        return response()->json([
            'ok' => true,
            'active_driver' => $target,
            'synced_tables' => $synced,
            'message' => "Penyimpanan aktif sekarang: {$label}{$extra}.",
        ]);
    }

    public function importSqlToSqlite(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sql_content' => ['required', 'string', 'min:20', 'max:20000000'],
            'switch_to_sqlite' => ['nullable', 'boolean'],
        ]);

        try {
            $summary = $this->portable->importMysqlDumpToSqlite($data['sql_content']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage(), 'code' => 'INVALID_SQL_DUMP'], 422);
        }

        $switched = (bool) ($data['switch_to_sqlite'] ?? true);
        if ($switched) {
            $this->portable->switchEnvConnection('sqlite');
        }

        $totalRows = array_sum($summary);
        $tableCount = count($summary);

        return response()->json([
            'ok' => true,
            'active_driver' => $switched ? 'sqlite' : DB::getDriverName(),
            'summary' => $summary,
            'total_rows' => $totalRows,
            'message' => "Import .sql ke SQLite Lokal berhasil ({$tableCount} tabel, {$totalRows} baris)" . ($switched ? ' & mode SQLite Lokal langsung aktif.' : '.'),
        ]);
    }

    public function exportMysqlSql(): Response
    {
        $sql = $this->portable->exportToMysqlSql();
        $filename = 'arsip_untuk_xampp_'.now()->format('Ymd_His').'.sql';

        return response($sql, 200, [
            'Content-Type' => 'application/sql; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function backup(): JsonResponse
    {
        $res = $this->portable->createBackup();

        return response()->json([
            'ok' => true,
            'driver' => $res['driver'],
            'files' => array_map('basename', $res['files']),
            'message' => 'Backup tersimpan di folder backups/ (' . count($res['files']) . ' file).',
        ]);
    }
}
