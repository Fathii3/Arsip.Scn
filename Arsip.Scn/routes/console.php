<?php

use App\Enums\ArsipEnums;
use App\Services\DatabasePortableService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('devices:disconnect-all', function () {
    $affected = DB::table('perangkat_hp')
        ->whereIn('status', [ArsipEnums::DEVICE_CONNECTED, ArsipEnums::DEVICE_WAITING])
        ->whereNull('deleted_at')
        ->update([
            'status' => ArsipEnums::DEVICE_DISCONNECTED,
            'auth_token_hash' => null,
            'status_updated_at' => now(),
        ]);

    DB::table('qr_pairing_token')
        ->whereIn('status', [ArsipEnums::QR_ACTIVE, ArsipEnums::QR_CLAIMED])
        ->update(['status' => ArsipEnums::QR_EXPIRED]);

    $this->info("Sesi perangkat direset ({$affected} perangkat diputus, wajib sambung ulang via QR).");
})->purpose('Putus semua sesi HP aktif saat server lokal mati atau dinyalakan ulang');

Artisan::command('arsip:switch-db {driver : mysql atau sqlite}', function (string $driver, DatabasePortableService $svc) {
    $svc->switchEnvConnection(strtolower($driver));
    $this->info("Mode database aktif diubah ke: {$driver}. Restart server Laravel agar aktif.");
})->purpose('Ganti mode database aktif antara MySQL (XAMPP) dan Lokal (SQLite)');

Artisan::command('arsip:migrate-db {from : mysql atau sqlite} {to : mysql atau sqlite}', function (string $from, string $to, DatabasePortableService $svc) {
    $summary = $svc->migrateData(strtolower($from), strtolower($to));
    $totalRows = array_sum($summary);
    $this->info("Migrasi {$from} -> {$to} selesai (" . count($summary) . " tabel, {$totalRows} baris tersalin):");
    foreach ($summary as $tbl => $cnt) {
        $this->line("  - {$tbl}: {$cnt} baris");
    }
})->purpose('Salin seluruh tabel inti dan tabel dinamis arsip_cat_* antar MySQL dan Lokal SQLite');

Artisan::command('arsip:backup', function (DatabasePortableService $svc) {
    $res = $svc->createBackup();
    $this->info("Backup selesai (engine: {$res['driver']}):");
    foreach ($res['files'] as $f) {
        $this->line("  - {$f}");
    }
})->purpose('Buat backup database ganda (native .sql/.sqlite + portable .json) di folder backups/');

Artisan::command('arsip:import-sql {file : Path file .sql hasil export XAMPP/phpMyAdmin} {--switch : Langsung aktifkan mode SQLite lokal}', function (string $file, DatabasePortableService $svc) {
    if (! is_file($file)) {
        $this->error("File tidak ditemukan: {$file}");
        return 1;
    }
    $summary = $svc->importMysqlDumpToSqlite((string) file_get_contents($file));
    $total = array_sum($summary);
    $this->info('Import .sql ke SQLite Lokal selesai (' . count($summary) . " tabel, {$total} baris):");
    foreach ($summary as $tbl => $cnt) {
        $this->line("  - {$tbl}: {$cnt} baris");
    }
    if ($this->option('switch')) {
        $svc->switchEnvConnection('sqlite');
        $this->info('Mode penyimpanan aktif sekarang: SQLite Lokal.');
    }
    return 0;
})->purpose('Import file .sql hasil export MySQL/phpMyAdmin XAMPP langsung ke SQLite lokal');
