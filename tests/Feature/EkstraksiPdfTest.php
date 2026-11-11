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

        $this->cabang1 = Cabang::firstOrCreate(
            ['id_cab' => 'CB-001'],
            ['nama_cabang' => 'Cabang Cilegon', 'alamat' => 'Cilegon', 'nama_pic' => 'PIC 1', 'no_hp' => '08123456789', 'user_name_jne' => 'BASECLG']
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
        User::where('id_user', 'USR-NO-CAB-EXT')->delete();
        $orphanAdmin = User::create([
            'id_user' => 'USR-NO-CAB-EXT',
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
            ['id_user' => 'USR-ADM-SRG'],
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

        // Bersihkan data tes jika ada
        PackingList::where('no_pl_jne', $data['no_pl_jne'])->delete();

        // 2. Simpan Transaksi PL menggunakan data hasil ekstraksi
        $resSave = $this->actingAs($this->owner)->postJson('/transaksi/packing-list', [
            'no_pl_jne' => $data['no_pl_jne'],
            'id_cab' => $data['id_cab'],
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
            'id_cab' => $data['id_cab'],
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

        // Bersihkan connote jika ada di database
        $cnotes = array_column($data['items'], 'cnote_no');
        CashlessItem::whereIn('cnote_no', $cnotes)->delete();

        // 2. Simpan Transaksi Cashless
        $resSave = $this->actingAs($this->owner)->postJson('/transaksi/cashless', [
            'tanggal_cashless' => $data['tanggal_cashless'],
            'id_cab' => $data['id_cab'],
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
}
