<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\TransactionAttachment;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;
use InvalidArgumentException;

class TransactionAttachmentService
{
    public const MAX_FILE_SIZE_KB = 10240; // 10 MB

    /** @var list<string> */
    public const ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        private readonly TransactionStatusService $statusService,
    ) {}

    public function upload(Transaction $transaction, UploadedFile $file, ?string $description = null): TransactionAttachment
    {
        $mime = $file->getMimeType();
        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new InvalidArgumentException('Format foto tidak didukung. Gunakan JPG, PNG, atau WEBP.');
        }

        $manager = new ImageManager(new GdDriver);
        $image = $manager->decodePath($file->getRealPath());
        $image->orient();
        $image->scaleDown(width: 1600, height: 1600);

        $encoded = $image->encode(new JpegEncoder(quality: 85, strip: true));
        $relativePath = sprintf(
            'attachments/%d/%d/%s.jpg',
            $transaction->institution_id,
            $transaction->id,
            Str::uuid()->toString()
        );

        Storage::disk('local')->put($relativePath, (string) $encoded);

        return DB::transaction(function () use ($transaction, $relativePath, $file, $description): TransactionAttachment {
            $nextSort = ((int) $transaction->attachments()->max('sort_order')) + 1;

            $attachment = $transaction->attachments()->create([
                'file_path' => $relativePath,
                'original_filename' => basename($file->getClientOriginalName()),
                'file_type' => 'image/jpeg',
                'description' => $description !== null && trim($description) !== '' ? trim($description) : null,
                'sort_order' => $nextSort,
            ]);

            $transaction->audits()->create([
                'user_id' => Auth::id(),
                'action' => 'attachment_added',
                'old_values' => null,
                'new_values' => [
                    'attachment_id' => $attachment->id,
                    'original_filename' => $attachment->original_filename,
                    'description' => $attachment->description,
                ],
                'created_at' => now(),
            ]);

            $this->statusService->sync($transaction->fresh());

            return $attachment;
        });
    }

    public function updateDescription(Transaction $transaction, TransactionAttachment $attachment, ?string $description): TransactionAttachment
    {
        $this->assertOwnership($transaction, $attachment);

        $oldDesc = $attachment->description;
        $newDesc = $description !== null && trim($description) !== '' ? trim($description) : null;

        $attachment->update(['description' => $newDesc]);

        $transaction->audits()->create([
            'user_id' => Auth::id(),
            'action' => 'attachment_updated',
            'old_values' => ['attachment_id' => $attachment->id, 'description' => $oldDesc],
            'new_values' => ['attachment_id' => $attachment->id, 'description' => $newDesc],
            'created_at' => now(),
        ]);

        return $attachment->fresh();
    }

    public function moveUp(Transaction $transaction, TransactionAttachment $attachment): void
    {
        $this->assertOwnership($transaction, $attachment);

        $ordered = $transaction->attachments()->orderBy('sort_order')->orderBy('id')->get();
        $index = $ordered->search(fn (TransactionAttachment $item) => $item->id === $attachment->id);

        if ($index === false || $index === 0) {
            return;
        }

        $this->swapSortOrder($ordered[$index], $ordered[$index - 1]);
    }

    public function moveDown(Transaction $transaction, TransactionAttachment $attachment): void
    {
        $this->assertOwnership($transaction, $attachment);

        $ordered = $transaction->attachments()->orderBy('sort_order')->orderBy('id')->get();
        $index = $ordered->search(fn (TransactionAttachment $item) => $item->id === $attachment->id);

        if ($index === false || $index >= $ordered->count() - 1) {
            return;
        }

        $this->swapSortOrder($ordered[$index], $ordered[$index + 1]);
    }

    public function delete(Transaction $transaction, TransactionAttachment $attachment): void
    {
        $this->assertOwnership($transaction, $attachment);

        DB::transaction(function () use ($transaction, $attachment): void {
            $path = $attachment->file_path;
            $meta = [
                'attachment_id' => $attachment->id,
                'original_filename' => $attachment->original_filename,
            ];

            $attachment->delete();

            if ($path !== '' && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }

            $transaction->audits()->create([
                'user_id' => Auth::id(),
                'action' => 'attachment_deleted',
                'old_values' => $meta,
                'new_values' => null,
                'created_at' => now(),
            ]);

            $this->statusService->sync($transaction->fresh());
        });
    }

    public function resolveSafeAbsolutePath(TransactionAttachment $attachment): string
    {
        if (str_contains($attachment->file_path, '..')) {
            throw new DomainException('Path lampiran foto tidak valid.');
        }

        $diskRoot = realpath(Storage::disk('local')->path(''));
        $candidate = Storage::disk('local')->path($attachment->file_path);
        $real = realpath($candidate);

        if ($diskRoot === false || $real === false || ! str_starts_with($real, $diskRoot.DIRECTORY_SEPARATOR) || ! is_file($real)) {
            throw new DomainException('File lampiran foto tidak ditemukan atau akses ditolak.');
        }

        return $real;
    }

    private function swapSortOrder(TransactionAttachment $first, TransactionAttachment $second): void
    {
        DB::transaction(function () use ($first, $second): void {
            $firstOrder = $first->sort_order;
            $secondOrder = $second->sort_order;

            if ($firstOrder === $secondOrder) {
                $firstOrder = $first->id;
                $secondOrder = $second->id;
            }

            $first->update(['sort_order' => $secondOrder]);
            $second->update(['sort_order' => $firstOrder]);
        });
    }

    private function assertOwnership(Transaction $transaction, TransactionAttachment $attachment): void
    {
        if ($attachment->transaction_id !== $transaction->id) {
            throw new DomainException('Foto lampiran tidak milik transaksi ini.');
        }
    }
}
