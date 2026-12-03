<?php

namespace App\Services\Arkas;

use App\Models\ImportBatch;
use App\Models\Institution;
use App\Models\User;
use App\Services\InstitutionContext;
use App\Services\InstitutionService;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ArkasAuthService
{
    public function __construct(
        private readonly ArkasSourceReader $reader,
        private readonly ArkasSyncService $syncService,
        private readonly InstitutionService $institutionService,
        private readonly InstitutionContext $institutionContext,
    ) {}

    /**
     * Periksa file arkas.db untuk registrasi, termasuk deteksi apabila sekolah atau akun sudah terdaftar.
     *
     * @return array<string, mixed>
     */
    public function inspectForRegistration(string $stagedPath, ?int $academicYear = null): array
    {
        $preview = $this->reader->buildPreview($stagedPath, $academicYear);
        $arkasUsers = $this->reader->readSchoolUsers($stagedPath);
        $school = $preview['school'] ?? [];
        $npsn = $school['npsn'] ?? null;

        $existingInstitution = $npsn !== null
            ? Institution::query()->where('npsn', $npsn)->first()
            : null;

        $emails = array_values(array_filter(array_map(fn (array $u): string => $u['email'], $arkasUsers)));
        $existingUsers = $emails !== []
            ? User::query()
                ->whereIn(DB::raw('LOWER(TRIM(email))'), $emails)
                ->get(['id', 'name', 'email', 'institution_id'])
            : collect();

        $institutionHasUsers = $existingInstitution !== null
            && User::query()->where('institution_id', $existingInstitution->id)->exists();

        // Dianggap sudah terdaftar hanya jika akun user benar-benar sudah dibuat pada tabel users
        $alreadyRegistered = $existingUsers->isNotEmpty() || ($existingInstitution !== null && $institutionHasUsers);
        $claimingExistingInstitution = ! $alreadyRegistered && $existingInstitution !== null;
        $registeredReason = null;

        if ($existingInstitution !== null && $alreadyRegistered) {
            $registeredReason = sprintf(
                'Sekolah %s (NPSN %s)%s sudah terdaftar di aplikasi. Silakan langsung login menggunakan akun ARKAS sekolah tersebut.',
                $existingInstitution->name,
                $existingInstitution->npsn,
                $existingUsers->isNotEmpty() ? ' dengan akun '.$existingUsers->pluck('email')->implode(', ') : ''
            );
        } elseif ($existingUsers->isNotEmpty()) {
            $registeredReason = sprintf(
                'Akun email %s sudah terdaftar di aplikasi. Silakan langsung login.',
                $existingUsers->pluck('email')->implode(', ')
            );
        }

        return [
            'preview' => $preview,
            'school' => $school,
            'users' => $arkasUsers,
            'already_registered' => $alreadyRegistered,
            'claiming_existing_institution' => $claimingExistingInstitution,
            'registered_reason' => $registeredReason,
            'existing_institution' => $existingInstitution,
            'existing_emails' => $existingUsers->pluck('email')->values()->all(),
        ];
    }

    /**
     * Registrasi lembaga & akun user dari file arkas.db serta mengimpor/sinkronkan transaksi ARKAS.
     *
     * @return array{institution: Institution, users: list<User>, primary_user: User, batch: ImportBatch}
     */
    public function registerFromArkas(string $stagedPath, string $originalFilename, ?int $academicYear = null): array
    {
        $inspection = $this->inspectForRegistration($stagedPath, $academicYear);

        if ($inspection['already_registered']) {
            throw new DomainException((string) $inspection['registered_reason']);
        }

        if ($inspection['users'] === []) {
            throw new DomainException('Tidak ditemukan akun pengguna aktif di tabel pengguna pada database ARKAS ini.');
        }

        $school = $inspection['school'] ?? [];
        /** @var Institution|null $existingInstitution */
        $existingInstitution = $inspection['existing_institution'] ?? null;

        return DB::transaction(function () use ($inspection, $school, $existingInstitution, $stagedPath, $originalFilename, $academicYear): array {
            $institution = $existingInstitution ?? $this->institutionService->create([
                'name' => $school['nama'] ?? 'Sekolah Impor ARKAS',
                'npsn' => $school['npsn'] ?? null,
                'address' => $school['alamat'] ?? null,
                'phone' => $school['telepon'] ?? null,
                'education_level' => $this->mapEducationLevel($school['bentuk_pendidikan_id'] ?? null),
                'principal_name' => $school['kepsek'] ?? null,
                'principal_nip' => $school['nip_kepsek'] ?? null,
                'treasurer_name' => $school['bendahara'] ?? null,
                'treasurer_nip' => $school['nip_bendahara'] ?? null,
            ]);

            $batch = $this->syncService->synchronize(
                $stagedPath,
                $originalFilename,
                $institution,
                $academicYear
            );

            $createdUsers = [];
            foreach ($inspection['users'] as $arkasUser) {
                $rawPass = (string) $arkasUser['password'];
                $isMd5 = strlen($rawPass) === 32 && ctype_xdigit($rawPass);

                $createdUsers[] = User::query()->create([
                    'institution_id' => $institution->id,
                    'arkas_pengguna_id' => $arkasUser['pengguna_id'],
                    'name' => $arkasUser['nama'],
                    'email' => $arkasUser['email'],
                    'nip' => $arkasUser['nip'],
                    'phone' => $arkasUser['telepon'],
                    'arkas_password_md5' => $isMd5 ? strtolower($rawPass) : null,
                    'password' => $isMd5 ? Hash::make(Str::random(40)) : $rawPass,
                    'email_verified_at' => now(),
                ]);
            }

            return [
                'institution' => $institution,
                'batch' => $batch,
                'users' => $createdUsers,
                'primary_user' => $createdUsers[0],
            ];
        });
    }

    /**
     * Autentikasi akun berdasarkan email dan password sesuai tabel pengguna ARKAS.
     */
    public function attemptLogin(string $email, string $password, bool $remember = false): User
    {
        $normalizedEmail = mb_strtolower(trim($email));

        /** @var User|null $user */
        $user = User::query()
            ->with('institution')
            ->whereRaw('LOWER(TRIM(email)) = ?', [$normalizedEmail])
            ->first();

        if ($user === null) {
            throw ValidationException::withMessages([
                'email' => 'Akun email belum terdaftar di aplikasi. Silakan registrasi terlebih dahulu melalui upload arkas.db.',
            ]);
        }

        if (! $user->verifyPassword($password)) {
            throw ValidationException::withMessages([
                'password' => 'Password akun ARKAS tidak sesuai.',
            ]);
        }

        Auth::login($user, $remember);

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        if ($user->institution !== null) {
            $this->institutionContext->setActive($user->institution);
        }

        return $user;
    }

    private function mapEducationLevel(?int $bentukPendidikanId): ?string
    {
        return match ($bentukPendidikanId) {
            1, 2, 3, 4 => 'PAUD',
            5, 9 => 'SD',
            6, 10 => 'SMP',
            13, 14 => 'SMA',
            15 => 'SMK',
            27 => 'PKBM',
            default => null,
        };
    }
}
