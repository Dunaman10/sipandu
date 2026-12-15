<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClusteringController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DesilController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WargaController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Modul Data Warga (Semua peran dapat melihat data warga & cetak laporan)
    Route::get('warga/export-pdf', [WargaController::class, 'exportPdf'])->name('warga.exportPdf');
    Route::get('warga/export-excel', [WargaController::class, 'exportExcel'])->name('warga.exportExcel');
    Route::get('warga', [WargaController::class, 'index'])->name('warga.index');

    // Ketua RT: Mengelola Data Master Warga (Tambah, Edit, Hapus, Import)
    Route::middleware('role:ketua_rt')->group(function () {
        Route::get('warga/download-template', [WargaController::class, 'downloadTemplate'])->name('warga.downloadTemplate');
        Route::post('warga/import-excel', [WargaController::class, 'importExcel'])->name('warga.importExcel');
        Route::get('warga/create', [WargaController::class, 'create'])->name('warga.create');
        Route::post('warga', [WargaController::class, 'store'])->name('warga.store');
        Route::get('warga/{warga}/edit', [WargaController::class, 'edit'])->name('warga.edit');
        Route::put('warga/{warga}', [WargaController::class, 'update'])->name('warga.update');
        Route::patch('warga/{warga}', [WargaController::class, 'update']);
        Route::delete('warga/{warga}', [WargaController::class, 'destroy'])->name('warga.destroy');
    });

    // Detail Warga (diletakkan setelah warga/create agar tidak tertangkap oleh wildcard {warga})
    Route::get('warga/{warga}', [WargaController::class, 'show'])->name('warga.show');

    // Modul Mesin Algoritma K-Means Clustering (Ketua RT)
    Route::middleware('role:ketua_rt')->group(function () {
        Route::get('clustering', [ClusteringController::class, 'index'])->name('clustering.index');
        Route::post('clustering/run', [ClusteringController::class, 'run'])->name('clustering.run');
        Route::get('clustering/{session}', [ClusteringController::class, 'show'])->name('clustering.show');
        Route::get('clustering/{session}/export-pdf', [ClusteringController::class, 'exportPdf'])->name('clustering.exportPdf');
        Route::get('clustering/{session}/export-excel', [ClusteringController::class, 'exportExcel'])->name('clustering.exportExcel');
        Route::delete('clustering/{session}', [ClusteringController::class, 'destroy'])->name('clustering.destroy');
    });

    // Modul Pemetaan Desil Kesejahteraan (Ketua RT & Bendahara)
    Route::middleware('role:ketua_rt,bendahara')->group(function () {
        Route::get('desil', [DesilController::class, 'index'])->name('desil.index');
    });

    // Modul Manajemen Pengguna (Ketua RT Only)
    Route::middleware('role:ketua_rt')->group(function () {
        Route::resource('pengguna', UserController::class);
    });
});
