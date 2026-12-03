<?php

namespace App\Services;

use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;
use ZipArchive;

class BackupService
{
    public const FORMAT_VERSION = 1;

    public const APP_IDENTIFIER = 'BKP & Nota Manager';

    /** @var list<string> */
    private const EXCLUDED_PRIVATE_DIRS = [
        'arkas-tmp',
        'backups',
        'backups-tmp',
    ];

    /** @var list<string> */
    private const REQUIRED_SQLITE_TABLES = [
        'institutions',
        'institution_settings',
        'penyedia',
        'transactions',
        'transaction_items',
        'transaction_attachments',
        'document_templates',
        'document_generations',
        'migrations',
    ];

    public function backupDirectory(): string
    {
        $dir = storage_path('app/private/backups');

        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        return $dir;
    }

    public function tempDirectory(): string
    {
        $dir = storage_path('app/private/backups-tmp');

        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        return $dir;
    }

    /**
     * Daftar file backup ZIP yang tersimpan lokal, urut terbaru.
     *
     * @return list<array<string, mixed>>
     */
    public function listBackups(): array
    {
        $dir = $this->backupDirectory();
        $files = glob($dir.DIRECTORY_SEPARATOR.'*.zip') ?: [];
        $items = [];

        foreach ($files as $filePath) {
            if (! is_file($filePath)) {
                continue;
            }

            $filename = basename($filePath);
            $meta = $this->readManifestQuick($filePath);

            $items[] = [
                'filename' => $filename,
                'size' => filesize($filePath) ?: 0,
                'created_at' => $meta['created_at'] ?? date('c', filemtime($filePath) ?: time()),
                'modified_ts' => filemtime($filePath) ?: 0,
                'is_pre_restore' => str_starts_with($filename, 'pre-restore-'),
                'summary' => $meta['summary'] ?? [],
                'categories' => $meta['categories'] ?? [],
            ];
        }

        usort($items, fn (array $a, array $b): int => $b['modified_ts'] <=> $a['modified_ts']);

        return $items;
    }

    /**
     * Buat backup lengkap (database SQLite + storage aset/foto/template/dokumen + konfigurasi) ke file ZIP.
     *
     * @return array<string, mixed>
     */
    public function createBackup(string $prefix = 'backup'): array
    {
        $safePrefix = preg_replace('/[^a-z0-9\-]/i', '-', $prefix) ?: 'backup';
        $timestamp = now('Asia/Jakarta')->format('Y-m-d_His');
        $filename = "{$safePrefix}-bkp-nota-{$timestamp}-".Str::lower(Str::random(4)).'.zip';
        $targetPath = $this->backupDirectory().DIRECTORY_SEPARATOR.$filename;
        $stagingDir = $this->tempDirectory().DIRECTORY_SEPARATOR.'create-'.Str::uuid();
        mkdir($stagingDir, 0750, true);

        $snapshotDbPath = $stagingDir.DIRECTORY_SEPARATOR.'database.sqlite';
        $tempZipPath = $this->tempDirectory().DIRECTORY_SEPARATOR.Str::uuid().'.zip';

        return $this->withLock(function () use ($targetPath, $filename, $snapshotDbPath, $tempZipPath, $stagingDir): array {
            try {
                // 1. Snapshot konsisten database SQLite tanpa terganggu proses tulis berjalan
                $this->createConsistentSqliteSnapshot($snapshotDbPath);

                // 2. Hitung ringkasan langsung dari snapshot database yang konsisten
                $dbSummary = $this->readSummaryFromSqlite($snapshotDbPath);

                // 3. Buat arsip ZIP sementara
                $zip = new ZipArchive;
                if ($zip->open($tempZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                    throw new DomainException('Gagal membuat arsip ZIP backup.');
                }

                $checksums = [];
                $categories = [
                    'database' => 1,
                    'transaction_photos' => 0,
                    'institution_assets' => 0,
                    'templates' => 0,
                    'generated_documents' => 0,
                    'other_storage' => 0,
                    'config' => 0,
                ];

                $zip->addFile($snapshotDbPath, 'database/database.sqlite');
                $checksums['database/database.sqlite'] = hash_file('sha256', $snapshotDbPath) ?: '';

                // 4. Salin seluruh file pada storage/app/private (kecuali folder temp & folder backups)
                $privateRoot = realpath(storage_path('app/private')) ?: storage_path('app/private');
                foreach ($this->collectFiles($privateRoot, self::EXCLUDED_PRIVATE_DIRS) as $file) {
                    $relative = $this->relativePath($privateRoot, $file->getPathname());
                    if ($relative === '.gitignore') {
                        continue;
                    }

                    $archiveEntry = 'storage/'.$relative;
                    $zip->addFile($file->getPathname(), $archiveEntry);
                    $checksums[$archiveEntry] = hash_file('sha256', $file->getPathname()) ?: '';

                    $categories[$this->categorizeStorageRelative($relative)]++;
                }

                // 5. Salin file pada storage/app/public bila ada
                $publicRoot = realpath(storage_path('app/public')) ?: storage_path('app/public');
                if (is_dir($publicRoot)) {
                    foreach ($this->collectFiles($publicRoot, []) as $file) {
                        $relative = $this->relativePath($publicRoot, $file->getPathname());
                        if ($relative === '.gitignore') {
                            continue;
                        }

                        $archiveEntry = 'storage_public/'.$relative;
                        $zip->addFile($file->getPathname(), $archiveEntry);
                        $checksums[$archiveEntry] = hash_file('sha256', $file->getPathname()) ?: '';
                        $categories['other_storage']++;
                    }
                }

                // 6. Konfigurasi penting aplikasi
                $settingsPayload = json_encode([
                    'app_name' => config('app.name'),
                    'app_env' => config('app.env'),
                    'timezone' => config('app.timezone'),
                    'locale' => config('app.locale'),
                    'db_connection' => config('database.default'),
                    'arkas' => config('arkas'),
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

                $zip->addFromString('config/settings.json', $settingsPayload);
                $checksums['config/settings.json'] = hash('sha256', $settingsPayload);
                $categories['config']++;

                $envPath = base_path('.env');
                if (is_file($envPath)) {
                    $envContent = (string) file_get_contents($envPath);
                    $zip->addFromString('config/.env.backup', $envContent);
                    $checksums['config/.env.backup'] = hash('sha256', $envContent);
                    $categories['config']++;
                }

                $manifest = [
                    'app' => self::APP_IDENTIFIER,
                    'format_version' => self::FORMAT_VERSION,
                    'created_at' => now('Asia/Jakarta')->toIso8601String(),
                    'timezone' => config('app.timezone'),
                    'locale' => config('app.locale'),
                    'database_checksum' => $checksums['database/database.sqlite'],
                    'summary' => $dbSummary,
                    'categories' => $categories,
                    'files' => $checksums,
                ];

                $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
                $zip->addFromString('manifest.json', $manifestJson);
                $zip->close();

                if (! @rename($tempZipPath, $targetPath)) {
                    if (! @copy($tempZipPath, $targetPath)) {
                        throw new DomainException('Gagal memindahkan file backup ke direktori tujuan.');
                    }
                    @unlink($tempZipPath);
                }

                Log::info('Backup aplikasi berhasil dibuat', [
                    'filename' => $filename,
                    'size' => filesize($targetPath),
                    'summary' => $dbSummary,
                ]);

                return [
                    'filename' => $filename,
                    'path' => $targetPath,
                    'size' => filesize($targetPath) ?: 0,
                    'created_at' => $manifest['created_at'],
                    'summary' => $dbSummary,
                    'categories' => $categories,
                ];
            } finally {
                $this->deleteDirectory($stagingDir);
                if (is_file($tempZipPath)) {
                    @unlink($tempZipPath);
                }
            }
        });
    }

    /**
     * Validasi isi ZIP backup dan kembalikan pratinjau lengkap tanpa mengubah data aktif.
     *
     * @return array<string, mixed>
     */
    public function inspectBackup(string $zipPath): array
    {
        if (! is_file($zipPath) || ! is_readable($zipPath)) {
            throw new DomainException('File backup tidak ditemukan atau tidak dapat dibaca.');
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new DomainException('File bukan arsip ZIP yang valid atau arsip mengalami kerusakan.');
        }

        $stagingDir = $this->tempDirectory().DIRECTORY_SEPARATOR.'inspect-'.Str::uuid();
        mkdir($stagingDir, 0750, true);

        try {
            $hasManifest = false;
            $hasDatabase = false;
            $totalUncompressedSize = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $entryName = $stat['name'] ?? '';
                $this->assertSafeZipEntryName($entryName);

                $totalUncompressedSize += (int) ($stat['size'] ?? 0);

                if ($entryName === 'manifest.json') {
                    $hasManifest = true;
                } elseif ($entryName === 'database/database.sqlite') {
                    $hasDatabase = true;
                }
            }

            if (! $hasManifest || ! $hasDatabase) {
                throw new DomainException('Struktur backup tidak valid: manifest.json atau database/database.sqlite tidak ditemukan.');
            }

            $manifestRaw = $zip->getFromName('manifest.json');
            $manifest = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;

            if (! is_array($manifest) || ($manifest['app'] ?? null) !== self::APP_IDENTIFIER) {
                throw new DomainException('File ZIP bukan merupakan backup resmi aplikasi BKP & Nota Manager.');
            }

            if (empty($manifest['format_version']) || ! is_int($manifest['format_version'])) {
                throw new DomainException('Metadata versi format backup tidak valid.');
            }

            // Ekstrak seluruh isi ke direktori staging sementara untuk verifikasi integritas file & checksum
            $this->extractEntriesSafely($zip, $stagingDir);
            $zip->close();

            $expectedFiles = $manifest['files'] ?? [];
            if (! is_array($expectedFiles) || ! isset($expectedFiles['database/database.sqlite'])) {
                throw new DomainException('Manifest backup tidak menyertakan daftar checksum file yang valid.');
            }

            $verifiedFilesCount = 0;
            foreach ($expectedFiles as $entryPath => $expectedSha) {
                $this->assertSafeZipEntryName((string) $entryPath);
                $extractedFile = $stagingDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, (string) $entryPath);

                if (! is_file($extractedFile)) {
                    throw new DomainException("File backup tidak lengkap: {$entryPath} hilang dari arsip.");
                }

                $actualSha = hash_file('sha256', $extractedFile);
                if (! hash_equals((string) $expectedSha, (string) $actualSha)) {
                    throw new DomainException("Checksum file tidak cocok untuk {$entryPath}. File backup mungkin rusak atau dimodifikasi.");
                }

                $verifiedFilesCount++;
            }

            $stagedDb = $stagingDir.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'database.sqlite';
            $this->validateSqliteFileIntegrity($stagedDb);
            $liveSummary = $this->readSummaryFromSqlite($stagedDb);

            return [
                'app' => $manifest['app'],
                'format_version' => $manifest['format_version'],
                'created_at' => $manifest['created_at'] ?? null,
                'summary' => $liveSummary,
                'categories' => $manifest['categories'] ?? [],
                'verified_files_count' => $verifiedFilesCount,
                'total_size' => $totalUncompressedSize,
                'zip_size' => filesize($zipPath) ?: 0,
                'checksum_verified' => true,
            ];
        } catch (Throwable $e) {
            if ($zip->filename) {
                @$zip->close();
            }
            throw $e;
        } finally {
            $this->deleteDirectory($stagingDir);
        }
    }

    /**
     * Restore data aplikasi dari file backup ZIP yang sudah tervalidasi.
     * Selalu membuat backup otomatis kondisi saat ini sebelum melakukan restore.
     *
     * @return array<string, mixed>
     */
    public function restoreBackup(string $zipPath): array
    {
        // 1. Validasi ketat terlebih dahulu sebelum menyentuh data aktif apa pun
        $inspection = $this->inspectBackup($zipPath);

        // 2. Buat backup otomatis kondisi saat ini sebagai pengaman sebelum restore
        $preRestoreBackup = $this->createBackup('pre-restore');

        $stagingDir = $this->tempDirectory().DIRECTORY_SEPARATOR.'restore-'.Str::uuid();
        mkdir($stagingDir, 0750, true);

        return $this->withLock(function () use ($zipPath, $inspection, $preRestoreBackup, $stagingDir): array {
            $zip = new ZipArchive;
            if ($zip->open($zipPath) !== true) {
                throw new DomainException('Gagal membuka ulang file backup ZIP.');
            }

            try {
                $this->extractEntriesSafely($zip, $stagingDir);
                $zip->close();

                $stagedDb = $stagingDir.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'database.sqlite';
                $this->validateSqliteFileIntegrity($stagedDb);

                // 3. Ganti database SQLite secara aman
                $targetDbPath = $this->resolveSqliteDatabasePath();
                $targetDbDir = dirname($targetDbPath);
                if (! is_dir($targetDbDir)) {
                    mkdir($targetDbDir, 0750, true);
                }

                DB::disconnect('sqlite');

                $tempDbTarget = $targetDbPath.'.restore-tmp';
                if (! @copy($stagedDb, $tempDbTarget)) {
                    DB::reconnect('sqlite');
                    throw new DomainException('Gagal menyalin database hasil restore ke disk.');
                }

                $this->validateSqliteFileIntegrity($tempDbTarget);

                @unlink($targetDbPath.'-wal');
                @unlink($targetDbPath.'-shm');

                if (! @rename($tempDbTarget, $targetDbPath)) {
                    if (! @copy($tempDbTarget, $targetDbPath)) {
                        @unlink($tempDbTarget);
                        DB::reconnect('sqlite');
                        throw new DomainException('Gagal mengganti file database aktif.');
                    }
                    @unlink($tempDbTarget);
                }

                DB::reconnect('sqlite');

                // 4. Pulihkan folder storage (private & public) sambil tetap mempertahankan backups/ & arkas-tmp/
                $restoredStorageFiles = $this->replaceStorageDirectories($stagingDir);

                // 5. Verifikasi hasil restore langsung ke database yang baru aktif
                $integrityRows = DB::connection('sqlite')->select('PRAGMA integrity_check');
                $integrityStatus = $integrityRows[0]->integrity_check ?? null;
                if ($integrityStatus !== 'ok') {
                    throw new DomainException('Verifikasi PRAGMA integrity_check setelah restore gagal.');
                }

                $verifiedSummary = [
                    'institutions' => (int) DB::connection('sqlite')->table('institutions')->count(),
                    'transactions' => (int) DB::connection('sqlite')->table('transactions')->count(),
                    'penyedia' => (int) DB::connection('sqlite')->table('penyedia')->count(),
                    'document_templates' => (int) DB::connection('sqlite')->table('document_templates')->count(),
                    'document_generations' => (int) DB::connection('sqlite')->table('document_generations')->count(),
                    'attachments' => (int) DB::connection('sqlite')->table('transaction_attachments')->count(),
                ];

                Log::info('Restore aplikasi berhasil diselesaikan', [
                    'pre_restore_backup' => $preRestoreBackup['filename'],
                    'restored_summary' => $verifiedSummary,
                    'restored_files' => $restoredStorageFiles,
                ]);

                return [
                    'pre_restore_backup' => $preRestoreBackup,
                    'inspection' => $inspection,
                    'verified_summary' => $verifiedSummary,
                    'restored_files_count' => $restoredStorageFiles,
                    'integrity_ok' => true,
                ];
            } catch (Throwable $e) {
                if ($zip->filename) {
                    @$zip->close();
                }
                DB::reconnect('sqlite');

                throw $e;
            } finally {
                $this->deleteDirectory($stagingDir);
            }
        });
    }

    public function resolveBackupPath(string $filename): string
    {
        $clean = basename($filename);
        if ($clean === '' || $clean !== $filename || ! str_ends_with(strtolower($clean), '.zip')) {
            throw new DomainException('Nama file backup tidak valid.');
        }

        $root = realpath($this->backupDirectory());
        $path = realpath($this->backupDirectory().DIRECTORY_SEPARATOR.$clean);

        if ($root === false || $path === false || ! str_starts_with($path, $root.DIRECTORY_SEPARATOR) || ! is_file($path)) {
            throw new DomainException('File backup tidak ditemukan.');
        }

        return $path;
    }

    public function deleteBackup(string $filename): void
    {
        $path = $this->resolveBackupPath($filename);
        @unlink($path);
    }

    public function cleanupStaleTempFiles(int $maxAgeSeconds = 7200): void
    {
        $dir = $this->tempDirectory();
        $entries = glob($dir.DIRECTORY_SEPARATOR.'*') ?: [];
        $threshold = time() - $maxAgeSeconds;

        foreach ($entries as $entry) {
            if (@filemtime($entry) < $threshold) {
                if (is_dir($entry)) {
                    $this->deleteDirectory($entry);
                } elseif (is_file($entry)) {
                    @unlink($entry);
                }
            }
        }
    }

    private function createConsistentSqliteSnapshot(string $destinationPath): void
    {
        $connection = DB::connection('sqlite');
        $pdo = $connection->getPdo();

        if (! $pdo->inTransaction()) {
            try {
                $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
            } catch (Throwable) {
                // Abaikan bila journal_mode bukan WAL
            }

            $escaped = str_replace("'", "''", $destinationPath);
            $pdo->exec("VACUUM INTO '{$escaped}'");
            $this->validateSqliteFileIntegrity($destinationPath);

            return;
        }

        $sourcePath = $this->resolveSqliteDatabasePath();
        if ($sourcePath !== ':memory:' && is_file($sourcePath)) {
            if (! @copy($sourcePath, $destinationPath)) {
                throw new DomainException('Gagal menyalin snapshot database SQLite.');
            }
            $this->validateSqliteFileIntegrity($destinationPath);

            return;
        }

        throw new DomainException('Snapshot tidak dapat dijalankan di dalam transaksi database in-memory.');
    }

    private function resolveSqliteDatabasePath(): string
    {
        $dbPath = (string) config('database.connections.sqlite.database');

        if ($dbPath === '' || $dbPath === ':memory:') {
            throw new DomainException('Backup dan restore file membutuhkan database SQLite berbasis file.');
        }

        return $dbPath;
    }

    private function validateSqliteFileIntegrity(string $dbPath): void
    {
        if (! is_file($dbPath) || filesize($dbPath) < 100) {
            throw new DomainException('File database SQLite pada backup kosong atau rusak.');
        }

        $header = @file_get_contents($dbPath, false, null, 0, 16);
        if ($header !== "SQLite format 3\0") {
            throw new DomainException('Header file database dalam backup bukan SQLite yang valid.');
        }

        $pdo = new PDO('sqlite:'.$dbPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        try {
            $integrity = (string) $pdo->query('PRAGMA integrity_check')->fetchColumn();
            if ($integrity !== 'ok') {
                throw new DomainException("Pemeriksaan integritas database gagal: {$integrity}");
            }

            $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")
                ->fetchAll(PDO::FETCH_COLUMN);

            foreach (self::REQUIRED_SQLITE_TABLES as $requiredTable) {
                if (! in_array($requiredTable, $tables, true)) {
                    throw new DomainException("Struktur database backup tidak lengkap: tabel '{$requiredTable}' tidak ditemukan.");
                }
            }
        } finally {
            unset($pdo);
        }
    }

    /**
     * @return array<string, int>
     */
    private function readSummaryFromSqlite(string $dbPath): array
    {
        $pdo = new PDO('sqlite:'.$dbPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        try {
            return [
                'institutions' => (int) $pdo->query('SELECT COUNT(*) FROM institutions')->fetchColumn(),
                'transactions' => (int) $pdo->query('SELECT COUNT(*) FROM transactions')->fetchColumn(),
                'penyedia' => (int) $pdo->query('SELECT COUNT(*) FROM penyedia')->fetchColumn(),
                'document_templates' => (int) $pdo->query('SELECT COUNT(*) FROM document_templates')->fetchColumn(),
                'document_generations' => (int) $pdo->query('SELECT COUNT(*) FROM document_generations')->fetchColumn(),
                'attachments' => (int) $pdo->query('SELECT COUNT(*) FROM transaction_attachments')->fetchColumn(),
            ];
        } finally {
            unset($pdo);
        }
    }

    private function replaceStorageDirectories(string $stagingDir): int
    {
        $privateRoot = storage_path('app/private');
        if (! is_dir($privateRoot)) {
            mkdir($privateRoot, 0750, true);
        }

        // Hapus subdirektori data di storage/app/private selain arkas-tmp, backups, dan backups-tmp
        $entries = scandir($privateRoot) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.gitignore') {
                continue;
            }
            if (in_array($entry, self::EXCLUDED_PRIVATE_DIRS, true)) {
                continue;
            }

            $target = $privateRoot.DIRECTORY_SEPARATOR.$entry;
            if (is_dir($target)) {
                $this->deleteDirectory($target);
            } else {
                @unlink($target);
            }
        }

        $restoredCount = 0;

        $stagedStorage = $stagingDir.DIRECTORY_SEPARATOR.'storage';
        if (is_dir($stagedStorage)) {
            foreach ($this->collectFiles($stagedStorage, []) as $file) {
                $relative = $this->relativePath($stagedStorage, $file->getPathname());
                $dest = $privateRoot.DIRECTORY_SEPARATOR.$relative;
                $destDir = dirname($dest);
                if (! is_dir($destDir)) {
                    mkdir($destDir, 0750, true);
                }
                copy($file->getPathname(), $dest);
                $restoredCount++;
            }
        }

        $stagedPublic = $stagingDir.DIRECTORY_SEPARATOR.'storage_public';
        if (is_dir($stagedPublic)) {
            $publicRoot = storage_path('app/public');
            foreach ($this->collectFiles($stagedPublic, []) as $file) {
                $relative = $this->relativePath($stagedPublic, $file->getPathname());
                $dest = $publicRoot.DIRECTORY_SEPARATOR.$relative;
                $destDir = dirname($dest);
                if (! is_dir($destDir)) {
                    mkdir($destDir, 0755, true);
                }
                copy($file->getPathname(), $dest);
                $restoredCount++;
            }
        }

        return $restoredCount;
    }

    private function extractEntriesSafely(ZipArchive $zip, string $destinationRoot): void
    {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $this->assertSafeZipEntryName($name);

            if (str_ends_with($name, '/')) {
                $dirPath = $destinationRoot.DIRECTORY_SEPARATOR.rtrim(str_replace('/', DIRECTORY_SEPARATOR, $name), DIRECTORY_SEPARATOR);
                if (! is_dir($dirPath)) {
                    mkdir($dirPath, 0750, true);
                }

                continue;
            }

            $targetPath = $destinationRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $name);
            $targetDir = dirname($targetPath);
            if (! is_dir($targetDir)) {
                mkdir($targetDir, 0750, true);
            }

            $stream = $zip->getStream($name);
            if ($stream === false) {
                throw new DomainException("Gagal membaca entry '{$name}' dari arsip backup.");
            }

            $out = fopen($targetPath, 'wb');
            if ($out === false) {
                fclose($stream);
                throw new DomainException("Gagal mengekstrak entry '{$name}' ke direktori sementara.");
            }

            stream_copy_to_stream($stream, $out);
            fclose($out);
            fclose($stream);
        }
    }

    private function assertSafeZipEntryName(string $name): void
    {
        if (
            $name === ''
            || str_contains($name, "\0")
            || str_starts_with($name, '/')
            || str_starts_with($name, '\\')
            || str_contains($name, '\\')
            || preg_match('/^[A-Za-z]:/', $name) === 1
            || in_array('..', explode('/', $name), true)
        ) {
            throw new DomainException("Path entry tidak aman terdeteksi di dalam arsip ZIP: {$name}");
        }
    }

    /**
     * @param  list<string>  $excludedTopDirs
     * @return list<SplFileInfo>
     */
    private function collectFiles(string $root, array $excludedTopDirs): array
    {
        if (! is_dir($root)) {
            return [];
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        $results = [];
        foreach ($iterator as $file) {
            /** @var SplFileInfo $file */
            if (! $file->isFile()) {
                continue;
            }

            $relative = $this->relativePath($root, $file->getPathname());
            $topSegment = explode('/', str_replace('\\', '/', $relative))[0] ?? '';

            if (in_array($topSegment, $excludedTopDirs, true)) {
                continue;
            }

            $results[] = $file;
        }

        return $results;
    }

    private function categorizeStorageRelative(string $relative): string
    {
        $normalized = str_replace('\\', '/', $relative);

        return match (true) {
            str_starts_with($normalized, 'transactions/') => 'transaction_photos',
            str_starts_with($normalized, 'institutions/') => 'institution_assets',
            str_starts_with($normalized, 'templates/') => 'templates',
            str_starts_with($normalized, 'documents/') => 'generated_documents',
            default => 'other_storage',
        };
    }

    private function relativePath(string $root, string $fullPath): string
    {
        $normRoot = rtrim(str_replace('\\', '/', $root), '/').'/';
        $normFull = str_replace('\\', '/', $fullPath);

        if (str_starts_with($normFull, $normRoot)) {
            return substr($normFull, strlen($normRoot));
        }

        return ltrim($normFull, '/');
    }

    /**
     * @return array<string, mixed>
     */
    private function readManifestQuick(string $zipPath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            return [];
        }

        try {
            $raw = $zip->getFromName('manifest.json');
            $decoded = is_string($raw) ? json_decode($raw, true) : [];

            return is_array($decoded) ? $decoded : [];
        } finally {
            $zip->close();
        }
    }

    private function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir.DIRECTORY_SEPARATOR.$item;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withLock(callable $callback): mixed
    {
        $lockPath = $this->backupDirectory().DIRECTORY_SEPARATOR.'.backup.lock';
        $handle = fopen($lockPath, 'c+');

        if ($handle === false) {
            throw new DomainException('Tidak dapat membuka lock file backup.');
        }

        if (! flock($handle, LOCK_EX)) {
            fclose($handle);
            throw new DomainException('Proses backup atau restore lain sedang berjalan.');
        }

        try {
            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
