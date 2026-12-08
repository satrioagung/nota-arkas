<?php

use App\Http\Controllers\ArkasUploadController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BukuKasController;
use App\Http\Controllers\DocumentTemplateController;
use App\Http\Controllers\InstitutionAssetController;
use App\Http\Controllers\ManualImportController;
use App\Http\Controllers\PublicTransparencyController;
use App\Http\Controllers\TransactionAttachmentController;
use App\Http\Controllers\TransactionDocumentController;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Backup\Index as BackupIndex;
use App\Livewire\BukuKas\Index as BukuKasIndex;
use App\Livewire\Dashboard\Overview;
use App\Livewire\Documents\Index as DocumentsIndex;
use App\Livewire\Institutions\Index as InstitutionsIndex;
use App\Livewire\MasterData\Index as MasterDataIndex;
use App\Livewire\Public\TransparencyPortal;
use App\Livewire\Settings\DocumentSettingsPage;
use App\Livewire\Transactions\Index as TransactionsIndex;
use App\Livewire\Transactions\Show as TransactionsShow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::get('/register', Register::class)->name('register');
    Route::post('/register/upload-chunk', [ArkasUploadController::class, 'uploadChunk'])
        ->name('register.upload-chunk');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');

    Route::get('/', Overview::class)->name('dashboard');

    Route::get('/lembaga', InstitutionsIndex::class)->name('lembaga.index');

    Route::get('/data-arkas', fn () => redirect()->route('lembaga.index', ['tab' => 'arkas']))
        ->name('arkas.index');
    Route::post('/data-arkas/upload-chunk', [ArkasUploadController::class, 'uploadChunk'])
        ->name('arkas.upload-chunk');

    Route::get('/manual/template-excel', [ManualImportController::class, 'downloadTemplate'])
        ->name('manual.excel.template');

    Route::get('/transaksi', TransactionsIndex::class)->name('transaksi.index');
    Route::get('/transaksi/batch/{token}/download', [TransactionDocumentController::class, 'batchDownload'])
        ->name('transaksi.batch.download');
    Route::get('/transaksi/{transaction}', TransactionsShow::class)->name('transaksi.show');
    Route::get('/transaksi/{transaction}/lampiran/{attachment}', [TransactionAttachmentController::class, 'show'])
        ->name('transaksi.attachments.show');
    Route::get('/transaksi/{transaction}/lampiran-dokumen/{attachment}', [TransactionDocumentController::class, 'showCustomAttachment'])
        ->name('transaksi.document-attachments.show');
    Route::get('/transaksi/{transaction}/dokumen/{generation}/download', [TransactionDocumentController::class, 'download'])
        ->name('transaksi.documents.download');
    Route::get('/transaksi/{transaction}/download-docx', [DocumentTemplateController::class, 'downloadTransactionDocx'])
        ->name('transaksi.documents.download-docx');

    Route::get('/master-data', MasterDataIndex::class)->name('master-data.index');
    Route::get('/master-data/penyedia/{penyedia}/stempel', [InstitutionAssetController::class, 'penyediaStamp'])
        ->name('master-data.penyedia.stamp');

    Route::get('/dokumen', DocumentsIndex::class)->name('dokumen.index');
    Route::get('/dokumen/starter-docx/{type}', [DocumentTemplateController::class, 'downloadStarterDocx'])
        ->name('dokumen.starter-docx');
    Route::get('/dokumen/templates/{template}/download-docx', [DocumentTemplateController::class, 'downloadTemplateDocx'])
        ->name('dokumen.templates.download-docx');

    Route::get('/buku-kas', BukuKasIndex::class)->name('buku-kas.index');
    Route::get('/buku-kas/download', [BukuKasController::class, 'download'])
        ->name('buku-kas.download');

    Route::get('/pengaturan', DocumentSettingsPage::class)->name('pengaturan.index');
    Route::get('/pengaturan/assets/{institution}/{type}', [InstitutionAssetController::class, 'show'])
        ->name('pengaturan.assets.show');

    Route::get('/backup', BackupIndex::class)->name('backup.index');
    Route::get('/backup/{filename}/download', [BackupController::class, 'download'])
        ->where('filename', '[A-Za-z0-9._\-]+\.zip')
        ->name('backup.download');
});

/*
|--------------------------------------------------------------------------
| Halaman Publikasi Transparansi Publik (Tanpa Login, Aktif Sesuai Setting Lembaga)
|--------------------------------------------------------------------------
*/
Route::prefix('{slug}')
    ->where(['slug' => '[a-z0-9-]+'])
    ->group(function () {
        Route::get('/logo', [PublicTransparencyController::class, 'logo'])->name('publikasi.logo');
        Route::get('/transaksi/{transaction}/dokumen/{variant}', [PublicTransparencyController::class, 'transactionDocument'])
            ->name('publikasi.transaction.document');
        Route::get('/transaksi/{transaction}/foto/{attachment}', [PublicTransparencyController::class, 'transactionPhoto'])
            ->name('publikasi.transaction.photo');
        Route::get('/transaksi/{transaction}/lampiran/{attachment}', [PublicTransparencyController::class, 'transactionCustomAttachment'])
            ->name('publikasi.transaction.custom-attachment');
        Route::get('/', TransparencyPortal::class)->name('publikasi.show');
    });
