<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Components\InstitutionSwitcher;
use App\Livewire\Institutions\Index;
use App\Models\Institution;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Arkas\ArkasImportService;
use App\Services\InstitutionContext;
use App\Services\InstitutionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PDO;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }

        parent::tearDown();
    }

    private function createSyntheticArkasWithUser(string $email, string $plainPassword, string $npsn = '77889900', string $schoolName = 'SD NEGERI MERDEKA'): string
    {
        $path = sys_get_temp_dir().'/arkas-auth-'.Str::uuid().'.sqlite';
        $this->tempFiles[] = $path;

        $pdo = new PDO('sqlite:'.$path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $md5Upper = strtoupper(md5($plainPassword));

        $pdo->exec("
            CREATE TABLE mst_sekolah (
                sekolah_id TEXT PRIMARY KEY,
                nama TEXT,
                npsn TEXT,
                alamat TEXT,
                telepon TEXT,
                bentuk_pendidikan_id INTEGER,
                kepsek TEXT,
                nip_kepsek TEXT,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE sekolah_penjab (
                id_penjab TEXT PRIMARY KEY,
                sekolah_id TEXT,
                tahun INTEGER,
                ks TEXT,
                nip_ks TEXT,
                bendahara TEXT,
                nip_bendahara TEXT,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE pengguna (
                pengguna_id TEXT PRIMARY KEY,
                nama TEXT,
                email TEXT,
                password TEXT,
                nip TEXT,
                telepon TEXT,
                status_approval INTEGER DEFAULT 1,
                soft_delete INTEGER DEFAULT 0,
                create_date TEXT
            );
            CREATE TABLE instansi_pengguna (
                instansi_pengguna_id TEXT PRIMARY KEY,
                pengguna_id TEXT,
                instansi_id TEXT,
                jabatan_id INTEGER,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE ref_bku (
                id_ref_bku INTEGER PRIMARY KEY,
                kode_bku TEXT,
                bku TEXT
            );
            CREATE TABLE ref_sumber_dana (
                id_ref_sumber_dana INTEGER PRIMARY KEY,
                kode TEXT,
                nama_sumber_dana TEXT
            );
            CREATE TABLE ref_rekening (
                kode_rekening TEXT,
                rekening TEXT,
                tahun INTEGER
            );
            CREATE TABLE anggaran (
                id_anggaran TEXT PRIMARY KEY,
                id_ref_sumber_dana INTEGER,
                sekolah_id TEXT,
                tahun_anggaran INTEGER,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE rapbs (
                id_rapbs TEXT PRIMARY KEY,
                sekolah_id TEXT,
                id_anggaran TEXT,
                id_ref_kode TEXT,
                id_barang TEXT,
                kode_rekening TEXT,
                uraian TEXT,
                satuan TEXT,
                harga_satuan NUMERIC,
                jumlah NUMERIC,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE rapbs_periode (
                id_rapbs_periode TEXT PRIMARY KEY,
                id_rapbs TEXT,
                id_periode INTEGER,
                volume NUMERIC,
                satuan TEXT,
                harga_satuan NUMERIC,
                jumlah NUMERIC,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE kas_umum_nota (
                id_kas_nota TEXT PRIMARY KEY,
                no_bukti TEXT,
                tanggal_nota TEXT,
                no_nota TEXT,
                nama_toko TEXT,
                alamat_toko TEXT,
                no_telp TEXT,
                is_badan_usaha INTEGER,
                npwp TEXT,
                total NUMERIC,
                kode_rekening TEXT,
                id_ref_kode TEXT,
                has_ppn INTEGER DEFAULT 0,
                has_pph_22 INTEGER DEFAULT 0,
                alasan_pecah_nota TEXT,
                is_beli_di_siplah INTEGER DEFAULT 0,
                details TEXT,
                soft_delete INTEGER DEFAULT 0
            );
            CREATE TABLE kas_umum (
                id_kas_umum TEXT PRIMARY KEY,
                id_kas_nota TEXT,
                id_rapbs_periode TEXT,
                kode_rekening TEXT,
                id_ref_bku INTEGER,
                id_anggaran TEXT,
                parent_id_kas_umum TEXT,
                tanggal_transaksi TEXT,
                no_bukti TEXT,
                uraian TEXT,
                uraian_pajak TEXT,
                saldo NUMERIC,
                volume NUMERIC,
                is_ppn INTEGER DEFAULT 0,
                is_pph_21 INTEGER DEFAULT 0,
                is_pph_22 INTEGER DEFAULT 0,
                is_pph_23 INTEGER DEFAULT 0,
                is_pph_4 INTEGER DEFAULT 0,
                is_sspd INTEGER DEFAULT 0,
                status_bku TEXT,
                soft_delete INTEGER DEFAULT 0
            );

            INSERT INTO mst_sekolah VALUES ('SEK-AUTH-1', '{$schoolName}', '{$npsn}', 'Jl. Merdeka 99', '08129999000', 5, 'Kepsek Merdeka', '1970', 0);
            INSERT INTO sekolah_penjab VALUES ('PJ-1', 'SEK-AUTH-1', 2026, 'Kepsek Merdeka', '1970', 'Bendahara Merdeka', '1980', 0);
            INSERT INTO pengguna VALUES ('PG-ADMIN', 'Administrator', 'admin@dikpora.gk', '21232f297a57a5a743894a0e4a801fc3', '-', '0', 1, 0, '2017-01-01');
            INSERT INTO pengguna VALUES ('PG-SEK', 'Operator {$schoolName}', '{$email}', '{$md5Upper}', '19880101', '0812345', 1, 0, '2025-01-01');
            INSERT INTO instansi_pengguna VALUES ('IP-ADMIN', 'PG-ADMIN', 'DINAS-OTHER', 1, 0);
            INSERT INTO instansi_pengguna VALUES ('IP-SEK', 'PG-SEK', 'SEK-AUTH-1', 10, 0);
            INSERT INTO ref_bku VALUES (4, 'BPU', 'Kas Keluar');
            INSERT INTO ref_sumber_dana VALUES (1, '4.3.1.01.', 'BOS Reguler');
            INSERT INTO ref_rekening VALUES ('5.1.02.01.01.0024', 'Belanja ATK', 2026);
            INSERT INTO anggaran VALUES ('ANG-1', 1, 'SEK-AUTH-1', 2026, 0);
            INSERT INTO rapbs VALUES ('RAP-1', 'SEK-AUTH-1', 'ANG-1', 'K1', 'B1', '5.1.02.01.01.0024', 'Spidol', 'Pack', 50000, 100000, 0);
            INSERT INTO rapbs_periode VALUES ('RP-1', 'RAP-1', 1, 2, 'Pack', 50000, 100000, 0);
            INSERT INTO kas_umum_nota (id_kas_nota, no_bukti, tanggal_nota, no_nota, nama_toko, total, soft_delete)
                VALUES ('NOTA-1', 'BPU01', '2026-03-15', 'N-01', 'Toko ATK', 100000, 0);
            INSERT INTO kas_umum (id_kas_umum, id_kas_nota, id_rapbs_periode, kode_rekening, id_ref_bku, id_anggaran, tanggal_transaksi, no_bukti, uraian, saldo, volume, soft_delete)
                VALUES ('KU-1', 'NOTA-1', 'RP-1', '5.1.02.01.01.0024', 4, 'ANG-1', '2026-03-15', 'BPU01', 'Spidol', 100000, 2, 0);
        ");

        return $path;
    }

    public function test_unauthenticated_users_are_redirected_to_login_and_guest_pages_render(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('transaksi.index'))->assertRedirect(route('login'));
        $this->get(route('arkas.index'))->assertRedirect(route('login'));
        $this->get(route('backup.index'))->assertRedirect(route('login'));

        $this->get(route('login'))->assertOk()->assertSee('Masuk ke Aplikasi');
        $this->get(route('register'))->assertOk()->assertSee('Registrasi Lembaga via Database ARKAS');
    }

    public function test_register_with_real_sd_arkas_db_creates_institution_user_imports_data_and_detects_already_registered(): void
    {
        $realArkasPath = base_path('sd-arkas.db');
        if (! file_exists($realArkasPath)) {
            $this->markTestSkipped('sd-arkas.db not found');
        }

        $importService = app(ArkasImportService::class);
        $staged = $importService->stageDatabase($realArkasPath, 'sd-arkas.db');
        $token = pathinfo($staged['path'], PATHINFO_FILENAME);

        // 1. Registrasi pertama melalui Livewire Register
        Livewire::test(Register::class)
            ->call('prepareStagedUpload', $token, 'sd-arkas.db')
            ->assertSet('alreadyRegistered', false)
            ->assertSet('preview.school.nama', 'SD BINTANG SEMBILAN')
            ->assertSet('preview.school.npsn', '69985441')
            ->assertSet('arkasUsers.0.email', 'sdbintang9lamteng@gmail.com')
            ->call('confirmRegister')
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('institutions', [
            'npsn' => '69985441',
            'name' => 'SD BINTANG SEMBILAN',
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'sdbintang9lamteng@gmail.com',
            'arkas_pengguna_id' => 'LfyNsnPDtkavdnG5QIF9fQ',
            'arkas_password_md5' => '82824d7a850363546fae322721f89414',
        ]);
        // Seed admin Dinas tidak ikut dibuat sebagai akun sekolah
        $this->assertDatabaseMissing('users', ['email' => 'admin@dikpora.gk']);
        $this->assertSame(32, Transaction::query()->count());

        // 2. Upload ulang arkas.db yang sama -> memberi tahu SUDAH TERDAFTAR & mencegah duplikasi
        $stagedAgain = $importService->stageDatabase($realArkasPath, 'sd-arkas.db');
        $tokenAgain = pathinfo($stagedAgain['path'], PATHINFO_FILENAME);

        Livewire::test(Register::class)
            ->call('prepareStagedUpload', $tokenAgain, 'sd-arkas.db')
            ->assertSet('alreadyRegistered', true)
            ->assertSee('Sudah Terdaftar')
            ->assertSee('Login Sekarang')
            ->call('confirmRegister')
            ->assertNoRedirect();

        $this->assertSame(1, Institution::query()->count());
        $this->assertSame(1, User::query()->count());
    }

    public function test_login_authenticates_using_arkas_account_email_and_md5_password_and_logout_works(): void
    {
        $dbPath = $this->createSyntheticArkasWithUser('operator@merdeka.sch.id', 'RahasiaArkas123!');

        // Upload lewat chunk endpoint guest (/register/upload-chunk) seperti di browser
        $uploadId = Str::uuid()->toString();
        $chunkFile = new UploadedFile($dbPath, 'arkas.db.part', 'application/octet-stream', null, true);

        $chunkRes = $this->postJson(route('register.upload-chunk'), [
            'upload_id' => $uploadId,
            'chunk_index' => 0,
            'total_chunks' => 1,
            'original_name' => 'arkas.db',
            'chunk' => $chunkFile,
        ])->assertOk();

        Livewire::test(Register::class)
            ->call('prepareStagedUpload', $chunkRes->json('token'), 'arkas.db', (bool) $chunkRes->json('decrypted'))
            ->assertSet('alreadyRegistered', false)
            ->call('confirmRegister')
            ->assertRedirect(route('login'));

        // Password salah ditolak pada field password, email belum terdaftar pada field email
        Livewire::test(Login::class)
            ->set('email', 'belumterdaftar@merdeka.sch.id')
            ->set('password', 'PasswordSalah')
            ->call('login')
            ->assertHasErrors(['email']);

        Livewire::test(Login::class)
            ->set('email', 'operator@merdeka.sch.id')
            ->set('password', 'PasswordSalah')
            ->call('login')
            ->assertHasErrors(['password']);

        $this->assertGuest();

        // Login menggunakan email & password sesuai arkas.db
        Livewire::test(Login::class)
            ->set('email', 'operator@merdeka.sch.id')
            ->set('password', 'RahasiaArkas123!')
            ->call('login')
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
        $this->assertSame('operator@merdeka.sch.id', auth()->user()->email);
        $this->assertSame('SD NEGERI MERDEKA', app(InstitutionContext::class)->active()?->name);

        // Authenticated user dapat mengakses dashboard, guest routes redirect ke dashboard
        $this->get(route('dashboard'))->assertOk()->assertSee('operator@merdeka.sch.id');
        $this->get(route('login'))->assertRedirect(route('dashboard'));

        // Logout mengakhiri sesi
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_register_can_activate_account_when_institution_already_existed_without_users(): void
    {
        $realArkasPath = base_path('sd-arkas.db');
        if (! file_exists($realArkasPath)) {
            $this->markTestSkipped('sd-arkas.db not found');
        }

        // Simulasikan lembaga sudah terimpor sebelum fitur autentikasi diaktifkan (0 user)
        $existingInstitution = app(InstitutionService::class)->create([
            'name' => 'SD BINTANG SEMBILAN',
            'npsn' => '69985441',
        ]);

        $importService = app(ArkasImportService::class);
        $staged = $importService->stageDatabase($realArkasPath, 'sd-arkas.db');
        $token = pathinfo($staged['path'], PATHINFO_FILENAME);

        Livewire::test(Register::class)
            ->call('prepareStagedUpload', $token, 'sd-arkas.db')
            ->assertSet('alreadyRegistered', false)
            ->assertSet('claimingExistingInstitution', true)
            ->assertSee('Lembaga Sudah Ada, Akun Login Belum Diaktifkan')
            ->call('confirmRegister')
            ->assertRedirect(route('login'));

        $this->assertSame(1, Institution::query()->count());
        $this->assertDatabaseHas('users', [
            'institution_id' => $existingInstitution->id,
            'email' => 'sdbintang9lamteng@gmail.com',
        ]);

        // Setelah akun dibuat, upload ulang arkas.db yang sama wajib terdeteksi Sudah Terdaftar
        $stagedAgain = $importService->stageDatabase($realArkasPath, 'sd-arkas.db');
        $tokenAgain = pathinfo($stagedAgain['path'], PATHINFO_FILENAME);

        Livewire::test(Register::class)
            ->call('prepareStagedUpload', $tokenAgain, 'sd-arkas.db')
            ->assertSet('alreadyRegistered', true)
            ->assertSee('Sudah Terdaftar');
    }

    public function test_authenticated_school_user_cannot_access_or_switch_to_other_institutions(): void
    {
        $service = app(InstitutionService::class);
        $instA = $service->create(['name' => 'SD Milik Sendiri', 'npsn' => '11223344']);
        $instB = $service->create(['name' => 'TK Sekolah Lain', 'npsn' => '55667788']);

        $userA = User::factory()->create([
            'institution_id' => $instA->id,
            'email' => 'operator@sda.sch.id',
        ]);

        $this->actingAs($userA);

        // Kelola Lembaga (/lembaga) hanya menampilkan SD Milik Sendiri, tidak menampilkan TK Sekolah Lain
        $this->get(route('lembaga.index'))
            ->assertOk()
            ->assertSee('SD Milik Sendiri')
            ->assertDontSee('TK Sekolah Lain')
            ->assertDontSee('Tambah Lembaga');

        // Aksi terhadap lembaga lain ditolak (403)
        Livewire::test(Index::class)
            ->call('openEditModal', $instB->id)
            ->assertForbidden();

        Livewire::test(Index::class)
            ->call('openSettingModal', $instB->id)
            ->assertForbidden();

        Livewire::test(Index::class)
            ->call('confirmDelete', $instA->id)
            ->assertForbidden();

        // Topbar switcher & Dashboard juga terkunci ke lembaga milik userA
        Livewire::test(InstitutionSwitcher::class)
            ->assertSee('SD Milik Sendiri')
            ->assertDontSee('TK Sekolah Lain')
            ->call('switchInstitution', $instB->id);

        $this->assertSame($instA->id, app(InstitutionContext::class)->id());
    }
}
