<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\Penyedia;
use App\Services\InstitutionAssetService;
use App\Services\InstitutionContext;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InstitutionAssetController extends Controller
{
    public function show(
        Institution $institution,
        string $type,
        InstitutionContext $context,
        InstitutionAssetService $assetService,
    ): BinaryFileResponse {
        $activeInstitutionId = $context->id();
        $column = InstitutionAssetService::ASSET_COLUMNS[$type] ?? null;

        abort_if($activeInstitutionId === null || $institution->id !== $activeInstitutionId || $column === null, 404);

        $setting = $institution->setting;
        $relativePath = $setting?->{$column};
        $real = $assetService->resolveLocalImagePath($relativePath);

        abort_if($real === null, 404);

        return response()->file($real);
    }

    public function penyediaStamp(
        Penyedia $penyedia,
        InstitutionContext $context,
        InstitutionAssetService $assetService,
    ): BinaryFileResponse {
        $activeInstitutionId = $context->id();

        abort_if($activeInstitutionId === null || $penyedia->institution_id !== $activeInstitutionId, 404);

        $real = $assetService->resolveLocalImagePath($penyedia->stempel);

        abort_if($real === null, 404);

        return response()->file($real);
    }
}
