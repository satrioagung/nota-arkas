<?php

namespace App\Http\Controllers;

use App\Services\Arkas\ArkasDatabaseValidator;
use App\Services\Arkas\ArkasImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class ArkasUploadController extends Controller
{
    public function uploadChunk(
        Request $request,
        ArkasImportService $importService,
    ): JsonResponse {
        $validated = $request->validate([
            'upload_id' => ['required', 'uuid'],
            'chunk_index' => ['required', 'integer', 'min:0', 'max:500'],
            'total_chunks' => ['required', 'integer', 'min:1', 'max:500'],
            'original_name' => ['required', 'string', 'max:255'],
            'chunk' => ['required', 'file', 'max:2048'],
        ]);

        $originalName = basename($validated['original_name']);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (! in_array($extension, ArkasDatabaseValidator::ALLOWED_EXTENSIONS, true)) {
            return response()->json([
                'message' => 'Ekstensi file tidak valid. Gunakan file .db atau .sqlite.',
            ], 422);
        }

        $uploadId = $validated['upload_id'];
        $chunkIndex = (int) $validated['chunk_index'];
        $totalChunks = (int) $validated['total_chunks'];
        $chunkDir = $importService->tempDirectory().DIRECTORY_SEPARATOR.'chunks'.DIRECTORY_SEPARATOR.$uploadId;

        if (! is_dir($chunkDir)) {
            mkdir($chunkDir, 0750, true);
        }

        $chunkFile = $request->file('chunk');
        $chunkPath = $chunkDir.DIRECTORY_SEPARATOR.sprintf('%05d.part', $chunkIndex);
        $chunkFile->move($chunkDir, basename($chunkPath));

        if ($chunkIndex < $totalChunks - 1) {
            return response()->json([
                'status' => 'uploading',
                'chunk_index' => $chunkIndex,
            ]);
        }

        $rawAssembledPath = $importService->tempDirectory().DIRECTORY_SEPARATOR.'raw-'.Str::uuid()->toString().'.'.$extension;
        $stagedPath = null;

        try {
            $out = fopen($rawAssembledPath, 'wb');
            if ($out === false) {
                throw new InvalidArgumentException('Gagal membuat file gabungan sementara.');
            }

            $totalBytes = 0;

            for ($i = 0; $i < $totalChunks; $i++) {
                $partPath = $chunkDir.DIRECTORY_SEPARATOR.sprintf('%05d.part', $i);
                if (! is_file($partPath)) {
                    fclose($out);
                    throw new InvalidArgumentException("Potongan file ke-{$i} tidak ditemukan.");
                }

                $in = fopen($partPath, 'rb');
                if ($in === false) {
                    fclose($out);
                    throw new InvalidArgumentException('Gagal membaca potongan file upload.');
                }

                while (! feof($in)) {
                    $buffer = fread($in, 65536);
                    if ($buffer === false) {
                        break;
                    }
                    $totalBytes += strlen($buffer);
                    if ($totalBytes > ArkasDatabaseValidator::MAX_FILE_SIZE_BYTES) {
                        fclose($in);
                        fclose($out);
                        throw new InvalidArgumentException('Ukuran file melebihi batas maksimum 150 MB.');
                    }
                    fwrite($out, $buffer);
                }
                fclose($in);
            }

            fclose($out);
            @chmod($rawAssembledPath, 0640);

            $staged = $importService->stageDatabase($rawAssembledPath, $originalName);
            $stagedPath = $staged['path'];
            $token = basename($stagedPath, '.sqlite');

            return response()->json([
                'status' => 'ready',
                'token' => $token,
                'original_name' => $originalName,
                'decrypted' => $staged['decrypted'],
            ]);
        } catch (Throwable $e) {
            $importService->cleanupTempFile($stagedPath);

            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        } finally {
            $importService->cleanupTempFile($rawAssembledPath);
            File::deleteDirectory($chunkDir);
        }
    }
}
