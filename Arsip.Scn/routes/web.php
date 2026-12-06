<?php

use App\Http\Controllers\PageController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'root']);

// halaman admin, cuma boleh dibuka dari laptop lokal
Route::middleware(['local.only'])->group(function () {
    Route::get('/admin/login', [PageController::class, 'adminLogin']);
    Route::get('/admin', [PageController::class, 'adminDashboard']);
});

// halaman scanner buat hp lewat link https tunnel
Route::get('/scanner/pairing', [PageController::class, 'scannerPairing']);
Route::get('/scanner', [PageController::class, 'scannerHome']);
