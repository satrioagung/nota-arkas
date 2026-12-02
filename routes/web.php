<?php

use App\Http\Controllers\ModulePlaceholderController;
use App\Livewire\Dashboard\Overview;
use App\Livewire\Institutions\Index as InstitutionsIndex;
use Illuminate\Support\Facades\Route;

Route::get('/', Overview::class)->name('dashboard');

Route::get('/lembaga', InstitutionsIndex::class)->name('lembaga.index');

Route::get('/data-arkas', [ModulePlaceholderController::class, 'show'])
    ->defaults('module', 'arkas')
    ->name('arkas.index');

Route::get('/transaksi', [ModulePlaceholderController::class, 'show'])
    ->defaults('module', 'transaksi')
    ->name('transaksi.index');

Route::get('/master-data', [ModulePlaceholderController::class, 'show'])
    ->defaults('module', 'master-data')
    ->name('master-data.index');

Route::get('/dokumen', [ModulePlaceholderController::class, 'show'])
    ->defaults('module', 'dokumen')
    ->name('dokumen.index');

Route::get('/pengaturan', [ModulePlaceholderController::class, 'show'])
    ->defaults('module', 'pengaturan')
    ->name('pengaturan.index');
