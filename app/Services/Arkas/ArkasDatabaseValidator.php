<?php

namespace App\Services\Arkas;

use InvalidArgumentException;
use PDO;
use Throwable;

class ArkasDatabaseValidator
{
    public const MAX_FILE_SIZE_BYTES = 157_286_400; // 150 MB

    /** @var list<string> */
    public const ALLOWED_EXTENSIONS = ['db', 'sqlite', 'sqlite3'];

    /** @var list<string> */
    public const REQUIRED_TABLES = [
        'mst_sekolah',
        'kas_umum',
        'kas_umum_nota',
        'anggaran',
        'ref_bku',
        'rapbs',
        'rapbs_periode',
    ];

    public function __construct(
        private readonly ArkasDatabaseDecryptor $decryptor,
    ) {}

    public function validateFile(string $path, ?string $originalFilename = null): void
    {
        $this->decryptor->withReadableDatabase(
            $path,
            function (string $readablePath): void {
                $this->validatePlainSqlite($readablePath);
            },
            $originalFilename
        );
    }

    public function validatePlainSqlite(string $path): void
    {
        if (! $this->decryptor->isPlainSqlite($path)) {
            throw new InvalidArgumentException('File bukan database SQLite yang valid (signature header tidak cocok).');
        }

        $pdo = $this->openReadOnlyConnection($path);

        try {
            $existingTables = $pdo
                ->query("SELECT name FROM sqlite_master WHERE type = 'table'")
                ->fetchAll(PDO::FETCH_COLUMN);

            $missing = array_values(array_diff(self::REQUIRED_TABLES, $existingTables ?: []));

            if ($missing !== []) {
                throw new InvalidArgumentException(
                    'Struktur database bukan file ARKAS yang valid. Tabel tidak ditemukan: '.implode(', ', $missing)
                );
            }

            // Verifikasi tabel inti benar-benar dapat dibaca
            $pdo->query('SELECT 1 FROM mst_sekolah LIMIT 1');
            $pdo->query('SELECT 1 FROM kas_umum LIMIT 1');
        } catch (InvalidArgumentException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new InvalidArgumentException(
                'Database ARKAS tidak dapat dibaca atau terenkripsi: '.$e->getMessage(),
                previous: $e
            );
        }
    }

    public function openReadOnlyConnection(string $path): PDO
    {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];

        if (defined('PDO::SQLITE_ATTR_OPEN_FLAGS') && defined('PDO::SQLITE_OPEN_READONLY')) {
            $options[PDO::SQLITE_ATTR_OPEN_FLAGS] = PDO::SQLITE_OPEN_READONLY;
        }

        try {
            $pdo = new PDO('sqlite:'.$path, null, null, $options);
            $pdo->exec('PRAGMA query_only = ON');

            return $pdo;
        } catch (Throwable $e) {
            throw new InvalidArgumentException(
                'Gagal membuka koneksi SQLite secara read-only: '.$e->getMessage(),
                previous: $e
            );
        }
    }
}
