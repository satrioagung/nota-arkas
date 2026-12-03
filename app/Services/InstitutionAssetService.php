<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\Penyedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\ImageManager;
use InvalidArgumentException;

class InstitutionAssetService
{
    /** @var list<string> */
    public const ALLOWED_MIMES = ['image/png', 'image/jpeg', 'image/webp'];

    /** @var array<string, string> */
    public const ASSET_COLUMNS = [
        'logo' => 'logo_path',
        'letterhead' => 'letterhead_path',
        'stamp' => 'stamp_path',
        'signature' => 'signature_path',
        'treasurer_signature' => 'treasurer_signature_path',
    ];

    public function storeInstitutionAsset(
        Institution $institution,
        string $assetType,
        UploadedFile $file,
        bool $preserveTransparency = true,
    ): string {
        if (! isset(self::ASSET_COLUMNS[$assetType])) {
            throw new InvalidArgumentException('Tipe aset dokumen tidak dikenali.');
        }

        $mime = $file->getMimeType();
        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new InvalidArgumentException('Format gambar harus PNG, JPG, atau WEBP.');
        }

        $maxWidth = $assetType === 'letterhead' ? 1800 : 900;
        $maxHeight = $assetType === 'letterhead' ? 500 : 900;

        $isPng = $mime === 'image/png' || $preserveTransparency;
        $extension = $isPng ? 'png' : 'jpg';

        $encoded = $this->encodeImage($file->getRealPath(), $maxWidth, $maxHeight, $isPng);

        $relativePath = sprintf(
            'institutions/%d/assets/%s-%s.%s',
            $institution->id,
            $assetType,
            Str::uuid()->toString(),
            $extension
        );

        Storage::disk('local')->put($relativePath, $encoded);

        return $relativePath;
    }

    public function storePenyediaStamp(Penyedia $penyedia, UploadedFile $file): string
    {
        $mime = $file->getMimeType();
        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new InvalidArgumentException('Format stempel toko harus PNG, JPG, atau WEBP.');
        }

        $encoded = $this->encodeImage($file->getRealPath(), 700, 700, true);

        $relativePath = sprintf(
            'institutions/%d/penyedia/%d-stamp-%s.png',
            $penyedia->institution_id,
            $penyedia->id,
            Str::uuid()->toString()
        );

        Storage::disk('local')->put($relativePath, $encoded);

        return $relativePath;
    }

    public function deleteLocalFile(?string $relativePath): void
    {
        if ($relativePath === null || trim($relativePath) === '' || str_contains($relativePath, '..')) {
            return;
        }

        if (Storage::disk('local')->exists($relativePath)) {
            Storage::disk('local')->delete($relativePath);
        }
    }

    public function resolveLocalImagePath(?string $relativePath): ?string
    {
        if ($relativePath === null || trim($relativePath) === '' || str_contains($relativePath, '..')) {
            return null;
        }

        $diskRoot = realpath(Storage::disk('local')->path(''));
        $fullPath = realpath(Storage::disk('local')->path($relativePath));

        if ($diskRoot === false || $fullPath === false || ! str_starts_with($fullPath, $diskRoot.DIRECTORY_SEPARATOR) || ! is_file($fullPath)) {
            return null;
        }

        return $fullPath;
    }

    /**
     * Buat data URI base64 agar pratinjau HTML di browser dapat merender gambar private storage.
     */
    public function toDataUri(?string $relativePath): ?string
    {
        $real = $this->resolveLocalImagePath($relativePath);
        if ($real === null) {
            return null;
        }

        $mime = mime_content_type($real) ?: 'image/png';
        $binary = file_get_contents($real);

        if ($binary === false) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($binary);
    }

    private function encodeImage(string $path, int $maxWidth, int $maxHeight, bool $asPng): string
    {
        $manager = new ImageManager(new GdDriver);
        $image = $manager->decodePath($path);
        $image->orient();
        $image->scaleDown(width: $maxWidth, height: $maxHeight);

        $encoder = $asPng
            ? new PngEncoder
            : new JpegEncoder(quality: 88, strip: true);

        return (string) $image->encode($encoder);
    }
}
