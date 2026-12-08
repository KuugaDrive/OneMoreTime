<?php

namespace Tests\Feature;

use App\Models\Cabang;
use App\Models\Cashless;
use App\Models\CashlessItem;
use App\Models\PackingList;
use App\Models\Status;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EkstraksiPdfTest extends TestCase
{
    protected User $owner;
    protected User $admin;
    protected Cabang $cabang1;
    protected Cabang $cabang2;

    protected function setUp(): void
    {
        parent::setUp();

        $status = Status::firstOrCreate(
            ['id_status' => 'ST-001'],
            ['nama_status' => 'Aktif', 'level' => 1]
        );

        $softCab = Cabang::withTrashed()->find('CB-001');
        if ($softCab && $softCab->trashed()) {
            $softCab->restore();
        }

        $this->cabang1 = Cabang::where('user_name_jne', 'BASECLG')->first() ?? Cabang::firstOrCreate(
            ['id_cab' => 'CB-001'],
            ['nama_cabang' => 'Cabang Cilegon', 'alamat' => 'Cilegon', 'nama_pic' => 'PIC 1', 'no_hp' => '08123456789', 'user_name_jne' => 'BASECLG']
        );

        Cabang::firstOrCreate(
            ['id_cab' => 'CB-001'],
            ['nama_cabang' => 'Cabang Cilegon', 'alamat' => 'Cilegon', 'nama_pic' => 'PIC 1', 'no_hp' => '08123456789', 'user_name_jne' => null]
        );

        $this->cabang2 = Cabang::firstOrCreate(
            ['id_cab' => 'CB-002'],
            ['nama_cabang' => 'Cabang Serang', 'alamat' => 'Serang', 'nama_pic' => 'PIC 2', 'no_hp' => '08129876543', 'user_name_jne' => 'BASESRG']
        );

        $this->owner = User::firstOrCreate(
            ['id_user' => 'USR-001'],
            ['username' => 'owner', 'password' => bcrypt('password'), 'role' => 'owner', 'status_id' => 'ST-001', 'no_hp' => '08121111111', 'alamat' => 'Kantor']
        );

        $this->admin = User::firstOrCreate(
            ['id_user' => 'USR-002'],
            ['username' => 'admin_cilegon', 'password' => bcrypt('password'), 'role' => 'admin', 'id_cab' => 'CB-001', 'status_id' => 'ST-001', 'no_hp' => '08122222222', 'alamat' => 'Cilegon']
        );
    }

    public function test_guest_cannot_access_extraction_endpoints(): void
    {
        $resPl = $this->postJson('/transaksi/packing-list/ekstrak-pdf');
        $resPl->assertStatus(401);

        $resCs = $this->postJson('/transaksi/cashless/ekstrak-pdf');
        $resCs->assertStatus(401);
    }

    public function test_admin_without_branch_is_rejected(): void
    {
        User::where('id_user', 'USR-NOCAB2')->delete();
        $orphanAdmin = User::create([
            'id_user' => 'USR-NOCAB2',
            'username' => 'admin_orphan_ext',
            'no_hp' => '081299991111',
            'alamat' => 'No Branch',
            'status_id' => 'ST-001',
            'role' => 'admin',
            'id_cab' => null,
            'password' => bcrypt('password'),
        ]);

        $res = $this->actingAs($orphanAdmin)->postJson('/transaksi/packing-list/ekstrak-pdf');
        $res->assertStatus(403);
    }

    public function test_non_pdf_file_is_rejected(): void
    {
        // 1. File tanpa upload
        $resEmpty = $this->actingAs($this->owner)->postJson('/transaksi/packing-list/ekstrak-pdf', []);
        $resEmpty->assertStatus(422);
        $resEmpty->assertJsonFragment(['File PDF wajib diunggah.']);

        // 2. File txt yang diberi ekstensi .pdf tapi bukan magic bytes PDF
        $fakePdf = UploadedFile::fake()->createWithContent('fake.pdf', 'THIS IS PLAIN TEXT NOT PDF');
        $resFake = $this->actingAs($this->owner)->postJson('/transaksi/packing-list/ekstrak-pdf', [
            'file' => $fakePdf,
        ]);
        $resFake->assertStatus(422);
        $resFake->assertJsonFragment(['File bukan PDF yang valid.']);
    }

    public function test_file_exceeding_max_kb_is_rejected(): void
    {
        config(['ekstraksi.max_kb' => 50]); // set kecil 50 KB

        // Buat file 60 KB
        $largeFile = UploadedFile::fake()->create('large.pdf', 60, 'application/pdf');

        $res = $this->actingAs($this->owner)->postJson('/transaksi/packing-list/ekstrak-pdf', [
            'file' => $largeFile,
        ]);

        $res->assertStatus(422);
        $res->assertJsonFragment(['Ukuran file melebihi 50 KB.']);
    }

    public function test_admin_branch_protection_and_warning(): void
    {
        $plPdfPath = base_path('tests/Fixtures/pdf/PL_4621.pdf');
        if (!file_exists($plPdfPath)) {
            $this->markTestSkipped('PL_4621.pdf tidak ada.');
        }

        // Admin terikat ke CB-002 (Serang), sedangkan dokumen PDF adalah BASECLG (CB-001 Cilegon)
        $adminSerang = User::firstOrCreate(
            ['id_user' => 'USR-ADSRG'],
            ['username' => 'admin_serang', 'password' => bcrypt('password'), 'role' => 'admin', 'id_cab' => 'CB-002', 'status_id' => 'ST-001', 'no_hp' => '08123333333', 'alamat' => 'Serang']
        );

        $file = new UploadedFile($plPdfPath, 'PL_4621.pdf', 'application/pdf', null, true);

        $res = $this->actingAs($adminSerang)->postJson('/transaksi/packing-list/ekstrak-pdf', [
            'file' => $file,
        ]);

        $res->assertStatus(200);
        $data = $res->json('data');
        $warnings = $res->json('peringatan');

        // Memastikan cabang yang dikembalikan TETAP cabang akun Admin (CB-002)
        $this->assertEquals('CB-002', $data['id_cab']);

        // Memastikan muncul peringatan perbedaan cabang
        $foundWarning = false;
        foreach ($warnings as $w) {
            if (str_contains($w, 'Cabang pada PDF berbeda dengan cabang akun Anda')) {
                $foundWarning = true;
                break;
            }
        }
        $this->assertTrue($foundWarning);
    }

    public function test_duplicate_no_pl_jne_generates_warning(): void
    {
        $plPdfPath = base_path('tests/Fixtures/pdf/PL_4621.pdf');
        if (!file_exists($plPdfPath)) {
            $this->markTestSkipped('PL_4621.pdf tidak ada.');
        }

        // Buat record PL_4621 di database terlebih dahulu
        PackingList::where('no_pl_jne', 'PL/17/2510004621')->delete();
        PackingList::create([
            'kode_trx_pl' => 'PL-TEST-DUP-01',
            'no_pl_jne' => 'PL/17/2510004621',
            'id_cab' => 'CB-001',
            'tanggal_pl' => '2026-10-31',
            'total' => 436000,
            'discount_charge' => 94876.35,
            'e_voucher' => 0,
            'grand_total' => 341123.65,
            'jumlah_paket' => 20,
            'created_by' => $this->owner->id_user,
        ]);

        $file = new UploadedFile($plPdfPath, 'PL_4621.pdf', 'application/pdf', null, true);

        $res = $this->actingAs($this->owner)->postJson('/transaksi/packing-list/ekstrak-pdf', [
            'file' => $file,
        ]);

        $res->assertStatus(200);
        $warnings = $res->json('peringatan');
        $this->assertContains("Nomor PL JNE ini sudah pernah diinput.", $warnings);

        // Bersihkan
        PackingList::where('kode_trx_pl', 'PL-TEST-DUP-01')->delete();
    }

    public function test_cashless_duplicate_cnote_marks_is_duplicate_and_warns(): void
    {
        $csPdfPath = base_path('tests/Fixtures/pdf/cl041126.pdf');
        if (!file_exists($csPdfPath)) {
            $this->markTestSkipped('cl041126.pdf tidak ada.');
        }

        // Buat connote 'TG3582542741' di database
        CashlessItem::where('cnote_no', 'TG3582542741')->delete();
        $dummyCs = Cashless::firstOrCreate(
            ['kode_trx_cs' => 'CS-DUMMY-DUP01'],
            ['tanggal_cashless' => '2026-11-04', 'id_cab' => 'CB-001', 'jumlah_connote' => 1, 'total_cnote_amount' => 11000, 'total_goods_val' => 299000, 'created_by' => $this->owner->id_user]
        );
        CashlessItem::create([
            'kode_trx_cs' => 'CS-DUMMY-DUP01',
            'merchant' => 'ARI',
            'user_id_jne' => 'BASECLG',
            'cnote_no' => 'TG3582542741',
            'approved' => 'Y',
            'cnote_amount' => 11000,
            'destination' => 'BKI10039',
            'services' => 'REG23',
            'goods_val' => 299000,
        ]);

        $file = new UploadedFile($csPdfPath, 'cl041126.pdf', 'application/pdf', null, true);

        $res = $this->actingAs($this->owner)->postJson('/transaksi/cashless/ekstrak-pdf', [
            'file' => $file,
        ]);

        $res->assertStatus(200);
        $items = $res->json('data.items');
        $warnings = $res->json('peringatan');

        // Row 1 harus berstatus is_duplicate = true
        $this->assertTrue($items[0]['is_duplicate']);
        $this->assertStringContainsString('Cnote No. TG3582542741 sudah pernah diinput sebelumnya', implode(' ', $warnings));

        // Bersihkan
        CashlessItem::where('kode_trx_cs', 'CS-DUMMY-DUP01')->delete();
        $dummyCs->delete();
    }

    public function test_no_files_left_in_storage_after_extraction(): void
    {
        $plPdfPath = base_path('tests/Fixtures/pdf/PL_4621.pdf');
        if (!file_exists($plPdfPath)) {
            $this->markTestSkipped('PL_4621.pdf tidak ada.');
        }

        $filesBefore = Storage::allFiles();

        $file = new UploadedFile($plPdfPath, 'PL_4621.pdf', 'application/pdf', null, true);
        $res = $this->actingAs($this->owner)->postJson('/transaksi/packing-list/ekstrak-pdf', [
            'file' => $file,
        ]);
        $res->assertStatus(200);

        $filesAfter = Storage::allFiles();
        $this->assertEquals($filesBefore, $filesAfter, "Tidak boleh ada file tersisa di storage aplikasi.");
    }

    public function test_end_to_end_extract_and_save_packing_list(): void
    {
        $plPdfPath = base_path('tests/Fixtures/pdf/PL_4621.pdf');
        if (!file_exists($plPdfPath)) {
            $this->markTestSkipped('PL_4621.pdf tidak ada.');
        }

        // 1. Ekstraksi PDF
        $file = new UploadedFile($plPdfPath, 'PL_4621.pdf', 'application/pdf', null, true);
        $resExtract = $this->actingAs($this->owner)->postJson('/transaksi/packing-list/ekstrak-pdf', [
            'file' => $file,
        ]);
        $resExtract->assertStatus(200);
        $data = $resExtract->json('data');

        $this->assertNull($data['id_cab']); // BAGIAN C.1: Form Owner tidak memilih cabang otomatis

        // Bersihkan data tes jika ada
        PackingList::where('no_pl_jne', $data['no_pl_jne'])->delete();

        // 2. Simpan Transaksi PL menggunakan data hasil ekstraksi (Owner memilih cabang CB-001 secara manual)
        $resSave = $this->actingAs($this->owner)->postJson('/transaksi/packing-list', [
            'no_pl_jne' => $data['no_pl_jne'],
            'id_cab' => 'CB-001',
            'tanggal_pl' => $data['tanggal_pl'],
            'jumlah_paket' => $data['jumlah_paket'],
            'total' => $data['total'],
            'discount_charge' => $data['discount_charge'],
            'e_voucher' => $data['e_voucher'],
            'ket_trx_pl' => 'Simpan dari hasil ekstraksi PDF',
        ]);
        $resSave->assertStatus(200);

        $savedPl = PackingList::where('no_pl_jne', $data['no_pl_jne'])->first();
        $this->assertNotNull($savedPl);
        $this->assertEquals(436000.00, (float) $savedPl->total);
        $this->assertEquals(94876.35, (float) $savedPl->discount_charge);
        $this->assertEquals(0.00, (float) $savedPl->e_voucher);
        $this->assertEquals(341123.65, (float) $savedPl->grand_total);
        $this->assertEquals(20, $savedPl->jumlah_paket);

        // 3. Ekstrak ulang dokumen yang sama memicu peringatan duplikat dan jika disimpan ulang ditolak
        $fileAgain = new UploadedFile($plPdfPath, 'PL_4621.pdf', 'application/pdf', null, true);
        $resExtractAgain = $this->actingAs($this->owner)->postJson('/transaksi/packing-list/ekstrak-pdf', [
            'file' => $fileAgain,
        ]);
        $this->assertContains("Nomor PL JNE ini sudah pernah diinput.", $resExtractAgain->json('peringatan'));

        $resSaveDup = $this->actingAs($this->owner)->postJson('/transaksi/packing-list', [
            'no_pl_jne' => $data['no_pl_jne'],
            'id_cab' => 'CB-001',
            'tanggal_pl' => $data['tanggal_pl'],
            'jumlah_paket' => $data['jumlah_paket'],
            'total' => $data['total'],
            'discount_charge' => $data['discount_charge'],
        ]);
        $resSaveDup->assertStatus(422);

        // Bersihkan
        $savedPl->delete();
    }

    public function test_end_to_end_extract_and_save_cashless(): void
    {
        $csPdfPath = base_path('tests/Fixtures/pdf/cl041126.pdf');
        if (!file_exists($csPdfPath)) {
            $this->markTestSkipped('cl041126.pdf tidak ada.');
        }

        // 1. Ekstraksi PDF
        $file = new UploadedFile($csPdfPath, 'cl041126.pdf', 'application/pdf', null, true);
        $resExtract = $this->actingAs($this->owner)->postJson('/transaksi/cashless/ekstrak-pdf', [
            'file' => $file,
        ]);
        $resExtract->assertStatus(200);
        $data = $resExtract->json('data');

        $this->assertNull($data['id_cab']); // BAGIAN C.1: Form Owner tidak memilih cabang otomatis

        // Bersihkan connote jika ada di database
        $cnotes = array_column($data['items'], 'cnote_no');
        CashlessItem::whereIn('cnote_no', $cnotes)->delete();

        // 2. Simpan Transaksi Cashless (Owner memilih cabang CB-001 secara manual)
        $resSave = $this->actingAs($this->owner)->postJson('/transaksi/cashless', [
            'tanggal_cashless' => $data['tanggal_cashless'],
            'id_cab' => 'CB-001',
            'ket_cashless' => 'Simpan Cashless dari Ekstraksi PDF',
            'items' => $data['items'],
        ]);
        $resSave->assertStatus(200);

        $savedCs = Cashless::where('ket_cashless', 'Simpan Cashless dari Ekstraksi PDF')->first();
        $this->assertNotNull($savedCs);
        $this->assertEquals(6, $savedCs->jumlah_connote);
        $this->assertEquals(106500.00, (float) $savedCs->total_cnote_amount);
        $this->assertEquals(725500.00, (float) $savedCs->total_goods_val);
        $this->assertCount(6, $savedCs->items);

        // Bersihkan
        $savedCs->items()->delete();
        $savedCs->delete();
    }

    // =========================================================================
    // FEATURE TESTS REVISI (BAGIAN B, C, D, F)
    // =========================================================================

    public function test_owner_workflow_pdf_extraction_and_manual_save(): void
    {
        $plPdfPath = base_path('tests/Fixtures/pdf/PL_4621.pdf');
        if (!file_exists($plPdfPath)) {
            $this->markTestSkipped('PL_4621.pdf tidak ada.');
        }

        // 1. Ekstrak PDF sebagai Owner
        $file = new UploadedFile($plPdfPath, 'PL_4621.pdf', 'application/pdf', null, true);
        $resExtract = $this->actingAs($this->owner)->postJson('/transaksi/packing-list/ekstrak-pdf', ['file' => $file]);
        $resExtract->assertStatus(200);
        $data = $resExtract->json('data');

        // Form Owner: id_cab DIBIARKAN NULL (BAGIAN C.1)
        $this->assertNull($data['id_cab']);
        $this->assertEquals('BASECLG', $data['user_name_jne']);
        $this->assertNotEmpty($data['agent_name']);
        $this->assertEquals('PL_4621.pdf', $data['nama_file_pdf']);

        // 2. Owner Simpan Manual
        PackingList::where('no_pl_jne', $data['no_pl_jne'])->delete();
        $resSave = $this->actingAs($this->owner)->postJson('/transaksi/packing-list', [
            'no_pl_jne' => $data['no_pl_jne'],
            'id_cab' => 'CB-001', // Owner memilih cabang manual
            'tanggal_pl' => $data['tanggal_pl'],
            'jumlah_paket' => $data['jumlah_paket'],
            'total' => $data['total'],
            'discount_charge' => $data['discount_charge'],
            'e_voucher' => $data['e_voucher'],
            'agent_name' => $data['agent_name'],
            'nama_file_pdf' => $data['nama_file_pdf'],
            'ket_trx_pl' => 'Simpan Owner',
        ]);
        $resSave->assertStatus(200);

        $saved = PackingList::where('no_pl_jne', $data['no_pl_jne'])->first();
        $this->assertNotNull($saved);
        $this->assertEquals('CB-001', $saved->id_cab);
        $this->assertEquals($data['agent_name'], $saved->agent_name);
        $this->assertEquals('PL_4621.pdf', $saved->nama_file_pdf);

        // 3. Owner Update
        $resUpdate = $this->actingAs($this->owner)->putJson("/transaksi/packing-list/{$saved->kode_trx_pl}", [
            'no_pl_jne' => $saved->no_pl_jne,
            'id_cab' => 'CB-001',
            'tanggal_pl' => '31-10-2026',
            'jumlah_paket' => 20,
            'total' => '436.000,00',
            'discount_charge' => '94.876,35',
            'e_voucher' => '0,00',
            'agent_name' => 'AGEN UPDATE OWNER',
            'nama_file_pdf' => 'PL_REVISED.pdf',
            'ket_trx_pl' => 'Updated by Owner',
        ]);
        $resUpdate->assertStatus(200);
        $saved->refresh();
        $this->assertEquals('AGEN UPDATE OWNER', $saved->agent_name);
        $this->assertEquals('PL_REVISED.pdf', $saved->nama_file_pdf);

        $saved->delete();
    }

    public function test_admin_pdf_token_and_simpan_dari_pdf_workflow(): void
    {
        $plPdfPath = base_path('tests/Fixtures/pdf/PL_4621.pdf');
        if (!file_exists($plPdfPath)) {
            $this->markTestSkipped('PL_4621.pdf tidak ada.');
        }

        // Hapus jika ada record PL_4621
        PackingList::where('no_pl_jne', 'PL/17/2510004621')->delete();

        // 1. Admin ekstrak PDF
        $file = new UploadedFile($plPdfPath, 'PL_4621.pdf', 'application/pdf', null, true);
        $resExtract = $this->actingAs($this->admin)->postJson('/transaksi/packing-list/ekstrak-pdf', ['file' => $file]);
        $resExtract->assertStatus(200);

        $token = $resExtract->json('token');
        $this->assertNotNull($token);

        // 2. Admin simpan via simpan-dari-pdf
        $resSave = $this->actingAs($this->admin)->postJson('/transaksi/packing-list/simpan-dari-pdf', [
            'token' => $token,
        ]);
        $resSave->assertStatus(200);

        $savedPl = PackingList::where('no_pl_jne', 'PL/17/2510004621')->first();
        $this->assertNotNull($savedPl);
        $this->assertEquals($this->admin->id_cab, $savedPl->id_cab); // Cabang akun Admin
        $this->assertEquals(20, $savedPl->jumlah_paket);
        $this->assertEquals('PL_4621.pdf', $savedPl->nama_file_pdf);
        $this->assertNotNull($savedPl->agent_name);

        // 3. Token sekali pakai: percobaan kedua ditolak 422
        $resReplay = $this->actingAs($this->admin)->postJson('/transaksi/packing-list/simpan-dari-pdf', [
            'token' => $token,
        ]);
        $resReplay->assertStatus(422);

        $savedPl->delete();
    }

    public function test_admin_simpan_dari_pdf_ignores_tampered_parameters(): void
    {
        $plPdfPath = base_path('tests/Fixtures/pdf/PL_4621.pdf');
        if (!file_exists($plPdfPath)) {
            $this->markTestSkipped('PL_4621.pdf tidak ada.');
        }

        PackingList::where('no_pl_jne', 'PL/17/2510004621')->delete();

        $file = new UploadedFile($plPdfPath, 'PL_4621.pdf', 'application/pdf', null, true);
        $resExtract = $this->actingAs($this->admin)->postJson('/transaksi/packing-list/ekstrak-pdf', ['file' => $file]);
        $token = $resExtract->json('token');

        // Admin mencoba memanipulasi parameter di request body
        $resSave = $this->actingAs($this->admin)->postJson('/transaksi/packing-list/simpan-dari-pdf', [
            'token' => $token,
            'id_cab' => 'CB-002', // Dicoba ganti ke CB-002
            'total' => '999999999', // Dicoba ganti total
            'grand_total' => '1',
            'jumlah_paket' => 999,
        ]);
        $resSave->assertStatus(200);

        $savedPl = PackingList::where('no_pl_jne', 'PL/17/2510004621')->first();
        $this->assertNotNull($savedPl);
        // Harus TETAP sesuai akun admin dan data PDF asli
        $this->assertEquals($this->admin->id_cab, $savedPl->id_cab);
        $this->assertEquals(436000.00, (float) $savedPl->total);
        $this->assertEquals(20, $savedPl->jumlah_paket);

        $savedPl->delete();
    }

    public function test_admin_simpan_dari_pdf_security_token_validation(): void
    {
        // Token tidak ada
        $this->actingAs($this->admin)->postJson('/transaksi/packing-list/simpan-dari-pdf', [])
            ->assertStatus(422);

        // Token palsu / expired
        $this->actingAs($this->admin)->postJson('/transaksi/packing-list/simpan-dari-pdf', ['token' => 'INVALID_TOKEN_RANDOM_12345'])
            ->assertStatus(422);

        // Token milik user lain
        $otherAdmin = User::firstOrCreate(
            ['id_user' => 'USR-ADSRG'],
            ['username' => 'admin_serang', 'password' => bcrypt('password'), 'role' => 'admin', 'id_cab' => 'CB-002', 'status_id' => 'ST-001', 'no_hp' => '08123333333', 'alamat' => 'Serang']
        );

        $dummyToken = 'SECRET_TOKEN_OWNED_BY_OTHER_ADMIN_1234567890';
        \Illuminate\Support\Facades\Cache::put("ekstraksi_token_{$dummyToken}", [
            'token' => $dummyToken,
            'user_id' => $otherAdmin->id_user,
            'doc_type' => 'packing_list',
            'data' => ['jumlah_paket' => 5],
        ], now()->addMinutes(10));

        // Admin 1 mencoba pakai token milik otherAdmin -> 403
        $this->actingAs($this->admin)->postJson('/transaksi/packing-list/simpan-dari-pdf', [
            'token' => $dummyToken,
        ])->assertStatus(403);
    }

    public function test_admin_blocking_conditions_on_simpan_dari_pdf(): void
    {
        $adminSerang = User::firstOrCreate(
            ['id_user' => 'USR-ADSRG'],
            ['username' => 'admin_serang', 'password' => bcrypt('password'), 'role' => 'admin', 'id_cab' => 'CB-002', 'status_id' => 'ST-001', 'no_hp' => '08123333333', 'alamat' => 'Serang']
        );

        // 1. Dokumen milik cabang lain (BASECLG CB-001 diekstrak oleh Admin CB-002)
        $tokenOtherBranch = 'TOKEN_TEST_OTHER_BRANCH_01';
        \Illuminate\Support\Facades\Cache::put("ekstraksi_token_{$tokenOtherBranch}", [
            'token' => $tokenOtherBranch,
            'user_id' => $adminSerang->id_user,
            'doc_type' => 'packing_list',
            'data' => [
                'no_pl_jne' => 'PL/17/9999999991',
                'jumlah_paket' => 5,
                'user_name_jne' => 'BASECLG', // Milik CB-001 Cilegon
            ],
        ], now()->addMinutes(10));

        $resBlockBranch = $this->actingAs($adminSerang)->postJson('/transaksi/packing-list/simpan-dari-pdf', [
            'token' => $tokenOtherBranch,
        ]);
        $resBlockBranch->assertStatus(422);
        $this->assertStringContainsString('terdaftar sebagai milik cabang lain', $resBlockBranch->json('message'));

        // 2. Nomor PL JNE duplikat sudah ada di database
        PackingList::where('no_pl_jne', 'PL/17/9999999992')->delete();
        PackingList::create([
            'kode_trx_pl' => 'PL-TEST-DUP-BLOCK',
            'no_pl_jne' => 'PL/17/9999999992',
            'id_cab' => 'CB-001',
            'tanggal_pl' => '2026-11-01',
            'total' => 100000,
            'discount_charge' => 20000,
            'e_voucher' => 0,
            'grand_total' => 80000,
            'jumlah_paket' => 1,
            'created_by' => $this->owner->id_user,
        ]);

        $tokenDupPl = 'TOKEN_TEST_DUP_PL_01';
        \Illuminate\Support\Facades\Cache::put("ekstraksi_token_{$tokenDupPl}", [
            'token' => $tokenDupPl,
            'user_id' => $this->admin->id_user,
            'doc_type' => 'packing_list',
            'data' => [
                'no_pl_jne' => 'PL/17/9999999992',
                'jumlah_paket' => 5,
                'user_name_jne' => 'BASECLG',
            ],
        ], now()->addMinutes(10));

        $resBlockDup = $this->actingAs($this->admin)->postJson('/transaksi/packing-list/simpan-dari-pdf', [
            'token' => $tokenDupPl,
        ]);
        $resBlockDup->assertStatus(422);
        $this->assertStringContainsString('nomor PL JNE duplikat sudah pernah diinput', $resBlockDup->json('message'));

        PackingList::where('kode_trx_pl', 'PL-TEST-DUP-BLOCK')->delete();
    }

    public function test_admin_rejected_403_on_manual_store_routes(): void
    {
        // Admin manual POST ke /transaksi/packing-list ditolak 403
        $this->actingAs($this->admin)->postJson('/transaksi/packing-list', [
            'no_pl_jne' => 'PL/17/2510008888',
            'id_cab' => 'CB-001',
            'tanggal_pl' => '10-11-2026',
            'jumlah_paket' => 2,
            'total' => '100.000,00',
            'discount_charge' => '20.000,00',
            'e_voucher' => '0,00',
        ])->assertStatus(403);

        // Admin manual POST ke /transaksi/cashless ditolak 403
        $this->actingAs($this->admin)->postJson('/transaksi/cashless', [
            'tanggal_cashless' => '10-11-2026',
            'id_cab' => 'CB-001',
            'items' => [
                [
                    'merchant' => 'Test',
                    'user_id_jne' => 'BASECLG',
                    'cnote_no' => 'CNOTE-TEST-001',
                    'approved' => 'Y',
                    'cnote_amount' => '10.000,00',
                    'destination' => 'CGK',
                    'services' => 'REG',
                    'goods_val' => '0,00',
                ]
            ],
        ])->assertStatus(403);
    }

    public function test_admin_html_views_do_not_contain_agent_name(): void
    {
        // Halaman Packing List Admin
        $resPl = $this->actingAs($this->admin)->get('/transaksi/packing-list');
        $resPl->assertStatus(200);
        $contentPl = $resPl->getContent();
        $this->assertStringNotContainsString('Agent Name', $contentPl);
        $this->assertStringNotContainsString('agent_name', $contentPl);

        // Halaman Cashless Admin
        $resCs = $this->actingAs($this->admin)->get('/transaksi/cashless');
        $resCs->assertStatus(200);
        $contentCs = $resCs->getContent();
        $this->assertStringNotContainsString('Agent Name', $contentCs);
        $this->assertStringNotContainsString('agent_name', $contentCs);
    }

    public function test_owner_html_views_contain_agent_name_and_file_name_columns(): void
    {
        // Halaman Packing List Owner
        $resPl = $this->actingAs($this->owner)->get('/transaksi/packing-list');
        $resPl->assertStatus(200);
        $contentPl = $resPl->getContent();
        $this->assertStringContainsString('Agent Name', $contentPl);
        $this->assertStringContainsString('Nama File PDF', $contentPl);
        $this->assertStringContainsString('Hanya yang ada catatan', $contentPl);

        // Halaman Cashless Owner
        $resCs = $this->actingAs($this->owner)->get('/transaksi/cashless');
        $resCs->assertStatus(200);
        $contentCs = $resCs->getContent();
        $this->assertStringContainsString('Agent Name', $contentCs);
        $this->assertStringContainsString('Nama File PDF', $contentCs);
        $this->assertStringContainsString('Hanya yang ada catatan', $contentCs);
    }
}
