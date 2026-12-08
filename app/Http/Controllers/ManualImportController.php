<?php

namespace App\Http\Controllers;

use App\Services\Manual\ExcelTransactionService;
use Illuminate\Http\Response;

class ManualImportController extends Controller
{
    public function downloadTemplate(ExcelTransactionService $excelService): Response
    {
        $binary = $excelService->generateTemplateBinary();

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="template-impor-transaksi-non-arkas.xlsx"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
