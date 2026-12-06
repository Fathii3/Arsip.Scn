<?php

use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\ArsipController;
use App\Http\Controllers\MasterController;
use App\Http\Controllers\OcrController;
use App\Http\Controllers\PairingController;
use App\Http\Controllers\StorageController;
use Illuminate\Support\Facades\Route;

// 1. login & api dashboard admin (khusus laptop lokal)
Route::middleware(['local.only', 'web'])->prefix('admin')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:20,1');

    Route::middleware(['admin.auth'])->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout']);
        Route::get('/me', [AdminAuthController::class, 'me']);

        // ganti mode penyimpanan (mysql / sqlite), import .sql, & backup
        Route::get('/storage', [StorageController::class, 'status']);
        Route::post('/storage/switch', [StorageController::class, 'switchDriver']);
        Route::post('/storage/import-sql', [StorageController::class, 'importSqlToSqlite']);
        Route::get('/storage/export-mysql-sql', [StorageController::class, 'exportMysqlSql']);
        Route::post('/storage/backup', [StorageController::class, 'backup']);

        // qr pairing & kontrol perangkat hp
        Route::post('/qr-pairing', [PairingController::class, 'createQr']);
        Route::get('/devices', [PairingController::class, 'listDevices']);
        Route::post('/devices/{id}/approve', [PairingController::class, 'approveDevice']);
        Route::patch('/devices/{id}/status', [PairingController::class, 'updateDeviceStatus']);

        // master lokasi, kamus ceklis kolom, bagian, & jenis dokumen
        Route::get('/master/lokasi', [MasterController::class, 'lokasi']);
        Route::post('/master/lemari', [MasterController::class, 'storeLemari']);
        Route::delete('/master/lemari/{id}', [MasterController::class, 'deleteLemari']);
        Route::post('/master/rak', [MasterController::class, 'storeRak']);
        Route::delete('/master/rak/{id}', [MasterController::class, 'deleteRak']);
        Route::post('/master/boks', [MasterController::class, 'storeBoks']);
        Route::delete('/master/boks/{id}', [MasterController::class, 'deleteBoks']);

        Route::get('/master/field-presets', [MasterController::class, 'listFieldPresets']);
        Route::post('/master/field-presets', [MasterController::class, 'storeFieldPreset']);
        Route::put('/master/field-presets/{id}', [MasterController::class, 'updateFieldPreset']);
        Route::delete('/master/field-presets/{id}', [MasterController::class, 'deleteFieldPreset']);

        Route::get('/master/bagian', [MasterController::class, 'listBagian']);
        Route::post('/master/bagian', [MasterController::class, 'storeBagian']);
        Route::delete('/master/bagian/{id}', [MasterController::class, 'deleteBagian']);

        Route::get('/master/jenis-berkas', [MasterController::class, 'listJenisBerkas']);
        Route::post('/master/jenis-berkas', [MasterController::class, 'storeJenisBerkas']);
        Route::put('/master/jenis-berkas/{id}/fields', [MasterController::class, 'updateJenisBerkasFields']);
        Route::delete('/master/jenis-berkas/{id}', [MasterController::class, 'deleteJenisBerkas']);

        // antrean verifikasi, cari arsip, edit/hapus, & tabel dokumen
        Route::get('/arsip/pending', [ArsipController::class, 'pending']);
        Route::get('/arsip/search', [ArsipController::class, 'search']);
        Route::get('/arsip/table/{jenisBerkasId}', [ArsipController::class, 'categoryTable']);
        Route::post('/arsip', [ArsipController::class, 'storeFromAdmin']);
        Route::get('/arsip/{id}', [ArsipController::class, 'show']);
        Route::put('/arsip/{id}', [ArsipController::class, 'update']);
        Route::post('/arsip/{id}/approve', [ArsipController::class, 'approve']);
        Route::delete('/arsip/{id}', [ArsipController::class, 'destroy']);
    });
});

// 2. pairing publik dari hp lewat kode qr
Route::post('/pairing/request', [PairingController::class, 'requestPairing'])->middleware('throttle:30,1');
Route::get('/pairing/status/{code}', [PairingController::class, 'pairingStatus'])->middleware('throttle:120,1');

// 3. scanner hp & ocr di RAM (wajib token hp yang sudah disetujui)
Route::middleware(['device.connected'])->group(function () {
    Route::get('/scanner/master-data', [MasterController::class, 'scannerMasterData']);
    Route::post('/scanner/arsip', [ArsipController::class, 'storeFromScanner']);
    Route::post('/ocr/extract', [OcrController::class, 'extract']);
});
