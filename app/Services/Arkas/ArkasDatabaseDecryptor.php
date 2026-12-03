<?php

namespace App\Services\Arkas;

use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Process\Process;

class ArkasDatabaseDecryptor
{
    private const SQLITE_HEADER = "SQLite format 3\0";

    private const MIN_ENCRYPTED_SIZE_BYTES = 4096;

    /**
     * Cek apakah file merupakan SQLite plaintext standar (header "SQLite format 3\0").
     */
    public function isPlainSqlite(string $path): bool
    {
        if (! is_file($path) || ! is_readable($path)) {
            return false;
        }

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }

        $header = fread($handle, 16);
        fclose($handle);

        return $header === self::SQLITE_HEADER;
    }

    /**
     * Jalankan callback dengan path SQLite plaintext yang siap dibaca.
     * Jika file terenkripsi SQLCipher, file akan didekripsi sementara secara otomatis
     * lalu file hasil dekripsi dibersihkan setelah callback selesai.
     *
     * @template T
     *
     * @param  callable(string $readablePath, bool $wasEncrypted): T  $callback
     * @return T
     */
    public function withReadableDatabase(string $sourcePath, callable $callback, ?string $originalFilename = null): mixed
    {
        $this->assertValidContainerFile($sourcePath, $originalFilename);

        if ($this->isPlainSqlite($sourcePath)) {
            return $callback($sourcePath, false);
        }

        $tempDir = $this->tempDirectory();
        $decryptedPath = $tempDir.DIRECTORY_SEPARATOR.'dec-'.Str::uuid()->toString().'.sqlite';

        try {
            $this->decryptToPlainSqlite($sourcePath, $decryptedPath);

            return $callback($decryptedPath, true);
        } finally {
            if (is_file($decryptedPath)) {
                @unlink($decryptedPath);
            }
        }
    }

    /**
     * Siapkan file database siap baca di direktori sementara.
     *
     * @return array{path: string, decrypted: bool}
     */
    public function decryptIfNeededToTemp(string $sourcePath, ?string $originalFilename = null): array
    {
        $this->assertValidContainerFile($sourcePath, $originalFilename);

        if ($this->isPlainSqlite($sourcePath)) {
            $stagedPath = $this->tempDirectory().DIRECTORY_SEPARATOR.Str::uuid()->toString().'.sqlite';
            if (! copy($sourcePath, $stagedPath)) {
                throw new InvalidArgumentException('Gagal menyalin database ke direktori sementara.');
            }
            @chmod($stagedPath, 0640);

            return ['path' => $stagedPath, 'decrypted' => false];
        }

        $decryptedPath = $this->tempDirectory().DIRECTORY_SEPARATOR.Str::uuid()->toString().'.sqlite';

        try {
            $this->decryptToPlainSqlite($sourcePath, $decryptedPath);

            return ['path' => $decryptedPath, 'decrypted' => true];
        } catch (\Throwable $e) {
            if (is_file($decryptedPath)) {
                @unlink($decryptedPath);
            }
            throw $e;
        }
    }

    public function decryptToPlainSqlite(string $encryptedPath, string $outputPlainPath): void
    {
        $this->assertValidContainerFile($encryptedPath);

        $size = filesize($encryptedPath);
        if ($size === false || $size < self::MIN_ENCRYPTED_SIZE_BYTES) {
            throw new InvalidArgumentException(
                'File bukan database SQLite atau SQLCipher yang valid (ukuran header/halaman tidak valid).'
            );
        }

        $binary = $this->resolveSqlCipherBinary();
        $key = (string) config('arkas.decryption_key', 'K3md1kbudRIS3n4yan');
        $legacy = (int) config('arkas.cipher_legacy', 4);

        if (is_file($outputPlainPath)) {
            @unlink($outputPlainPath);
        }

        $escapedKey = str_replace("'", "''", $key);
        $escapedOutput = str_replace("'", "''", $outputPlainPath);

        $sql = implode("\n", [
            "PRAGMA cipher_default_compatibility = {$legacy};",
            "PRAGMA key = '{$escapedKey}';",
            "PRAGMA cipher_compatibility = {$legacy};",
            'SELECT count(*) FROM sqlite_master;',
            "ATTACH DATABASE '{$escapedOutput}' AS plaintext KEY '';",
            "SELECT sqlcipher_export('plaintext');",
            'DETACH DATABASE plaintext;',
        ])."\n";

        $process = new Process([$binary, $encryptedPath]);
        $process->setInput($sql);
        $process->setTimeout(120);
        $process->run();

        if (! $process->isSuccessful() || ! $this->isPlainSqlite($outputPlainPath)) {
            if (is_file($outputPlainPath)) {
                @unlink($outputPlainPath);
            }

            $errDetail = trim($process->getErrorOutput() ?: $process->getOutput());

            throw new InvalidArgumentException(
                'Database terenkripsi gagal didekripsi. Pastikan file merupakan database ARKAS SQLCipher (legacy='.$legacy.') yang valid.'
                .($errDetail !== '' ? ' Detail: '.$errDetail : '')
            );
        }

        @chmod($outputPlainPath, 0640);
    }

    public function resolveSqlCipherBinary(): string
    {
        $candidates = array_filter([
            config('arkas.sqlcipher_binary'),
            '/opt/homebrew/bin/sqlcipher',
            '/usr/local/bin/sqlcipher',
            '/usr/bin/sqlcipher',
            '/usr/local/bin/sqlite3',
            '/opt/homebrew/bin/sqlite3',
        ]);

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        $which = new Process(['which', 'sqlcipher']);
        $which->run();
        $found = trim($which->getOutput());

        if ($which->isSuccessful() && $found !== '' && is_executable($found)) {
            return $found;
        }

        throw new RuntimeException(
            'Binary SQLCipher tidak ditemukan pada sistem untuk mendekripsi database ARKAS terenkripsi.'
        );
    }

    private function assertValidContainerFile(string $path, ?string $originalFilename = null): void
    {
        if ($path === '' || ! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException('File database tidak ditemukan atau tidak dapat dibaca.');
        }

        $filename = $originalFilename ?: basename($path);
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (! in_array($extension, ArkasDatabaseValidator::ALLOWED_EXTENSIONS, true)) {
            throw new InvalidArgumentException('Ekstensi file tidak valid. Gunakan file .db atau .sqlite.');
        }

        $size = filesize($path);

        if ($size === false || $size <= 0) {
            throw new InvalidArgumentException('File database kosong atau tidak valid.');
        }

        if ($size > ArkasDatabaseValidator::MAX_FILE_SIZE_BYTES) {
            throw new InvalidArgumentException('Ukuran file melebihi batas maksimum 150 MB.');
        }

        if (is_executable($path) && in_array($extension, ['exe', 'sh', 'bat', 'php'], true)) {
            throw new InvalidArgumentException('File executable tidak diizinkan.');
        }
    }

    private function tempDirectory(): string
    {
        $dir = storage_path(ArkasImportService::TMP_DIR_RELATIVE);

        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        return $dir;
    }
}
