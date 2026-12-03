<?php

use App\Http\Controllers\ArkasUploadController;
use App\Http\Controllers\ModulePlaceholderController;
use App\Http\Controllers\TransactionAttachmentController;
use App\Http\Controllers\TransactionDocumentController;
use App\Livewire\Arkas\ImportIndex as ArkasImportIndex;
use App\Livewire\Dashboard\Overview;
use App\Livewire\Institutions\Index as InstitutionsIndex;
use App\Livewire\MasterData\Index as MasterDataIndex;
use App\Livewire\Transactions\Index as TransactionsIndex;
use App\Livewire\Transactions\Show as TransactionsShow;
use Illuminate\Support\Facades\Route;

Route::get('/', Overview::class)->name('dashboard');

Route::get('/lembaga', InstitutionsIndex::class)->name('lembaga.index');

Route::get('/data-arkas', ArkasImportIndex::class)->name('arkas.index');
Route::post('/data-arkas/upload-chunk', [ArkasUploadController::class, 'uploadChunk'])
    ->name('arkas.upload-chunk');

Route::get('/transaksi', TransactionsIndex::class)->name('transaksi.index');
Route::get('/transaksi/{transaction}', TransactionsShow::class)->name('transaksi.show');
Route::get('/transaksi/{transaction}/lampiran/{attachment}', [TransactionAttachmentController::class, 'show'])
    ->name('transaksi.attachments.show');
Route::get('/transaksi/{transaction}/dokumen/{generation}/download', [TransactionDocumentController::class, 'download'])
    ->name('transaksi.documents.download');

Route::get('/master-data', MasterDataIndex::class)->name('master-data.index');

Route::get('/dokumen', [ModulePlaceholderController::class, 'show'])
    ->defaults('module', 'dokumen')
    ->name('dokumen.index');

Route::get('/pengaturan', [ModulePlaceholderController::class, 'show'])
    ->defaults('module', 'pengaturan')
    ->name('pengaturan.index');
