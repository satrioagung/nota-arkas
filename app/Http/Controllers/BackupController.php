<?php

namespace App\Http\Controllers;

use App\Services\BackupService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    public function download(string $filename, BackupService $backupService): BinaryFileResponse
    {
        try {
            $path = $backupService->resolveBackupPath($filename);
        } catch (\Throwable) {
            abort(404, 'File backup tidak ditemukan.');
        }

        return response()->download($path, basename($path), [
            'Content-Type' => 'application/zip',
        ]);
    }
}
