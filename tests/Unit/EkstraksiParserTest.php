<?php

namespace Tests\Unit;

use App\Http\Controllers\EkstraksiPdfController;
use App\Models\Cabang;
use App\Models\CashlessItem;
use App\Models\PackingList;
use App\Models\User;
use App\Services\Ekstraksi\CashlessPdfParser;
use App\Services\Ekstraksi\HasilEkstraksi;
use App\Services\Ekstraksi\PackingListPdfParser;
use App\Services\Ekstraksi\PdfTextReader;
use Exception;
use Tests\TestCase;

class EkstraksiParserTest extends TestCase
{
    protected PackingListPdfParser $plParser;
    protected CashlessPdfParser $csParser;
    protected string $plFixtureText;
    protected string $csFixtureText;

    protected function setUp(): void
    {
        parent::setUp();

        $this->plParser = new PackingListPdfParser();
        $this->csParser = new CashlessPdfParser();

        $plPath = base_path('tests/Fixtures/teks/PL_4621.txt');
        $csPath = base_path('tests/Fixtures/teks/cl041126.txt');

        $this->plFixtureText = file_exists($plPath) ? file_get_contents($plPath) : '';
        $this->csFixtureText = file_exists($csPath) ? file_get_contents($csPath) : '';
    }

    // =========================================================================
    // 1. UNIT TEST PACKING LIST PARSER
    // =========================================================================

    public function test_packing_list_fixture_extraction_exact_values(): void
    {
        $this->assertNotEmpty($this->plFixtureText, "Fixture PL_4621.txt wajib ada.");

        // Pastikan cabang BASECLG terdaftar
        if (!Cabang::where('user_name_jne', 'BASECLG')->exists()) {
            Cabang::create([
                'id_cab' => 'CB-001',
                'nama_cabang' => 'Cabang Cilegon',
                'user_name_jne' => 'BASECLG',
            ]);
        }

        $hasil = $this->plParser->parse($this->plFixtureText);

        $this->assertTrue($hasil->isSuccess());
        $data = $hasil->data;

        // No PL JNE persis
        $this->assertEquals('PL/17/2510004621', $data['no_pl_jne']);
        $this->assertEquals('17', $data['kode_prefix']);
        $this->assertEquals('2510004621', $data['nomor_urut']);

        // Tanggal
        $this->assertEquals('31-10-2026', $data['tanggal_pl']);

        // Nilai finansial
        $this->assertEquals('436.000,00', $data['total']);
        $this->assertEquals('94.876,35', $data['discount_charge']);
        $this->assertEquals('0,00', $data['e_voucher']);
        $this->assertEquals('341.123,65', $data['grand_total']);

        // Jumlah paket: baris tabel utama = 20
        $this->assertEquals(20, $data['jumlah_paket']);

        // User Name & Cabang
        $this->assertEquals('BASECLG', $data['user_name_jne']);
        $expectedCab = Cabang::where('user_name_jne', 'BASECLG')->value('id_cab');
        $this->assertEquals($expectedCab, $data['id_cab']);

        // Connote cancel/COD tidak ikut terhitung di jumlah paket, tetapi memicu peringatan informatif
        $this->assertContains("Dokumen memuat connote Cancel/COD yang tidak dihitung.", $hasil->peringatan);

        // Data pembanding
        $this->assertEquals(436000.00, $data['pembanding']['sum_freight_charge']);
        $this->assertEquals(94876.35, $data['pembanding']['sum_commission_amount']);
        $this->assertEquals(20, $data['pembanding']['sum_qty']);
        $this->assertEquals(341123.65, $data['pembanding']['grand_total_pdf']);
    }

    public function test_packing_list_variation_e_voucher_and_prefix_18(): void
    {
        // Ubah no PL menjadi prefix 18 dan e-Voucher bernilai 25.000
        $customText = str_replace(
            ['PL/17/2510004621', "e-Voucher\t0.00", "Grand Total 341,123.65"],
            ['PL/18/2510009999', "e-Voucher\t25,000.00", "Grand Total 316,123.65"],
            $this->plFixtureText
        );

        $hasil = $this->plParser->parse($customText);

        $this->assertTrue($hasil->isSuccess());
        $this->assertEquals('PL/18/2510009999', $hasil->data['no_pl_jne']);
        $this->assertEquals('18', $hasil->data['kode_prefix']);
        $this->assertEquals('2510009999', $hasil->data['nomor_urut']);
        $this->assertEquals('25.000,00', $hasil->data['e_voucher']);
        $this->assertEquals('316.123,65', $hasil->data['grand_total']);
    }

    public function test_packing_list_variation_total_mismatch_triggers_warning(): void
    {
        // Ubah total ringkasan menjadi 500,000.00 sehingga berbeda dengan sum freight connote
        $mismatchText = str_replace('Total 436,000.00', 'Total 500,000.00', $this->plFixtureText);

        $hasil = $this->plParser->parse($mismatchText);

        $this->assertTrue($hasil->isSuccess());
        // Memicu peringatan selisih freight connote vs total ringkasan
        $hasWarning = false;
        foreach ($hasil->peringatan as $p) {
            if (str_contains($p, 'Total Freight Charge') || str_contains($p, 'Grand Total')) {
                $hasWarning = true;
                break;
            }
        }
        $this->assertTrue($hasWarning);
    }

    public function test_packing_list_wrong_document_type_returns_error(): void
    {
        // Mengirimkan teks cashless ke parser packing list
        $hasil = $this->plParser->parse($this->csFixtureText);

        $this->assertFalse($hasil->isSuccess());
        $this->assertContains("Dokumen tidak dikenali sebagai Packing List JNE.", $hasil->galat);
    }

    // =========================================================================
    // 2. UNIT TEST CASHLESS PARSER
    // =========================================================================

    public function test_cashless_fixture_extraction_exact_values(): void
    {
        $this->assertNotEmpty($this->csFixtureText, "Fixture cl041126.txt wajib ada.");

        if (!Cabang::where('user_name_jne', 'BASECLG')->exists()) {
            Cabang::create([
                'id_cab' => 'CB-001',
                'nama_cabang' => 'Cabang Cilegon',
                'user_name_jne' => 'BASECLG',
            ]);
        }

        $hasil = $this->csParser->parse($this->csFixtureText);

        $this->assertTrue($hasil->isSuccess());
        $data = $hasil->data;

        // Header
        $this->assertEquals('04-11-2026', $data['tanggal_cashless']);
        $expectedCab = Cabang::where('user_name_jne', 'BASECLG')->value('id_cab');
        $this->assertEquals($expectedCab, $data['id_cab']);
        $this->assertEquals('BASECLG', $data['user_id_jne']);

        // Items count: 6 baris
        $this->assertCount(6, $data['items']);

        // Baris 1: ARI / TG3582542741 / Y / 11000.00 / BKI10039 / REG23 / 299000.00
        $row1 = $data['items'][0];
        $this->assertEquals('ARI', $row1['merchant']);
        $this->assertEquals('TG3582542741', $row1['cnote_no']);
        $this->assertEquals('Y', $row1['approved']);
        $this->assertEquals('11.000,00', $row1['cnote_amount']);
        $this->assertEquals(11000.00, $row1['cnote_amount_raw']);
        $this->assertEquals('BKI10039', $row1['destination']);
        $this->assertEquals('REG23', $row1['services']);
        $this->assertEquals('299.000,00', $row1['goods_val']);
        $this->assertEquals(299000.00, $row1['goods_val_raw']);

        // Baris 2: SHOPEE SELLER (spasi di merchant)
        $row2 = $data['items'][1];
        $this->assertEquals('SHOPEE SELLER', $row2['merchant']);

        // Baris 6: AULIA ALGHIFARY / KAJ0308905412997 / Y / 9000.00 / CLG20513 / CTC23 / 5000.00
        $row6 = $data['items'][5];
        $this->assertEquals('AULIA ALGHIFARY', $row6['merchant']);
        $this->assertEquals('KAJ0308905412997', $row6['cnote_no']);
        $this->assertEquals('Y', $row6['approved']);
        $this->assertEquals('9.000,00', $row6['cnote_amount']);
        $this->assertEquals('CLG20513', $row6['destination']);
        $this->assertEquals('CTC23', $row6['services']);
        $this->assertEquals('5.000,00', $row6['goods_val']);

        // Pastikan kolom yang DILARANG diambil TIDAK ADA di hasil
        foreach ($data['items'] as $it) {
            $this->assertArrayNotHasKey('ho_no', $it);
            $this->assertArrayNotHasKey('HO No.', $it);
            $this->assertArrayNotHasKey('created_date', $it);
            $this->assertArrayNotHasKey('Created Date', $it);
            $this->assertArrayNotHasKey('qty', $it);
            $this->assertArrayNotHasKey('QTY', $it);
            $this->assertArrayNotHasKey('weight', $it);
            $this->assertArrayNotHasKey('Weight', $it);
            $this->assertArrayNotHasKey('no', $it);
            $this->assertArrayNotHasKey('No.', $it);
        }

        // Ringkasan
        $this->assertEquals(6, $data['ringkasan']['jumlah_connote']);
        $this->assertEquals(106500.00, $data['ringkasan']['total_cnote_amount_raw']);
        $this->assertEquals(725500.00, $data['ringkasan']['total_goods_val_raw']);
        $this->assertEquals('106.500,00', $data['ringkasan']['total_cnote_amount']);
        $this->assertEquals('725.500,00', $data['ringkasan']['total_goods_val']);
    }

    public function test_cashless_variation_approved_n_and_corrupted_line(): void
    {
        // Ubah baris 1 menjadi Approved N dan tambahkan baris HO- yang rusak
        $modifiedText = str_replace(
            "TG3582542741\tY",
            "TG3582542741\tN",
            $this->csFixtureText
        );

        $modifiedText .= "\n99 CORRUPTED ROW HO-251-9999999999 MALFORMED LINE WITHOUT COLUMNS";

        $hasil = $this->csParser->parse($modifiedText);

        $this->assertTrue($hasil->isSuccess());
        $this->assertEquals('N', $hasil->data['items'][0]['approved']);

        // Memastikan baris rusak memicu peringatan (bukan crash)
        $hasCorruptedWarning = false;
        foreach ($hasil->peringatan as $p) {
            if (str_contains($p, 'tidak cocok pola')) {
                $hasCorruptedWarning = true;
                break;
            }
        }
        $this->assertTrue($hasCorruptedWarning);
    }

    public function test_cashless_wrong_document_type_returns_error(): void
    {
        // Mengirimkan teks packing list ke parser cashless
        $hasil = $this->csParser->parse($this->plFixtureText);

        $this->assertFalse($hasil->isSuccess());
        $this->assertContains("Dokumen tidak dikenali sebagai Laporan Cashless JNE.", $hasil->galat);
    }

    public function test_cashless_tolerant_parsing_with_underscored_service_and_glued_fields(): void
    {
        $customText = <<<TXT
Laporan Cashless
Periode :02-NOV-2026 s/d 02-NOV-2026
Merchant :All
Marketplace:All
Services :All
Username :All Users
Cust ID :10996700 - GORDA RAYA
No. Merchant	HO No.	Created Date User Id Cnote No. Approved Cnote Amount DestinationServicesQTY Weight Goods Val.
4ISMA HO-251-261102133333 02-11-2026 13:33 BASECLG JT46651972569 Y 40,000.00CGK10404 JTR5_23 22 7 494,922.00
TXT;

        $hasil = $this->csParser->parse($customText);

        $this->assertTrue($hasil->isSuccess(), 'Ekstraksi harus berhasil tanpa error');
        $this->assertCount(1, $hasil->data['items']);

        $item = $hasil->data['items'][0];
        $this->assertEquals('ISMA', $item['merchant']);
        $this->assertEquals('JT46651972569', $item['cnote_no']);
        $this->assertEquals('Y', $item['approved']);
        $this->assertEquals('40.000,00', $item['cnote_amount']);
        $this->assertEquals(40000.00, $item['cnote_amount_raw']);
        $this->assertEquals('CGK10404', $item['destination']);
        $this->assertEquals('JTR5_23', $item['services']);
        $this->assertEquals('494.922,00', $item['goods_val']);
        $this->assertEquals(494922.00, $item['goods_val_raw']);

        // Pastikan tidak ada peringatan baris connote tidak cocok pola
        foreach ($hasil->peringatan as $p) {
            $this->assertStringNotContainsString('tidak cocok pola', $p);
        }
    }

    // =========================================================================
    // 3. UNIT TEST PDF TEXT READER
    // =========================================================================

    public function test_pdf_text_reader_magic_bytes_check(): void
    {
        $reader = new PdfTextReader();

        // Buat file sementara bukan PDF
        $tempNonPdf = tempnam(sys_get_temp_dir(), 'test_fake_');
        file_put_contents($tempNonPdf, "THIS IS NOT A PDF FILE");

        $this->assertFalse($reader->isValidPdfMagicBytes($tempNonPdf));

        // Buat file sementara dengan header %PDF-
        $tempValidPdf = tempnam(sys_get_temp_dir(), 'test_pdf_');
        file_put_contents($tempValidPdf, "%PDF-1.4 Fake PDF Content");

        $this->assertTrue($reader->isValidPdfMagicBytes($tempValidPdf));

        @unlink($tempNonPdf);
        @unlink($tempValidPdf);
    }

    // =========================================================================
    // 4. UNIT TEST FIXTURE BARU & SANITASI NAMA FILE (BAGIAN F)
    // =========================================================================

    public function test_packing_list_fixture_pl_4626_exact_values(): void
    {
        $path = base_path('tests/Fixtures/teks/PL_4626.txt');
        $this->assertFileExists($path);
        $text = file_get_contents($path);

        $hasil = $this->plParser->parse($text);
        $this->assertTrue($hasil->isSuccess());
        $data = $hasil->data;

        $this->assertEquals('PL/17/2510004626', $data['no_pl_jne']);
        $this->assertEquals('06-11-2026', $data['tanggal_pl']);
        $this->assertEquals(31, $data['jumlah_paket']);
        $this->assertEquals('1.431.000,00', $data['total']);
        $this->assertEquals('270.445,10', $data['discount_charge']);
        $this->assertEquals('0,00', $data['e_voucher']);
        $this->assertEquals('1.160.554,90', $data['grand_total']);
        $this->assertEquals('BASECLG', $data['user_name_jne']);
        $this->assertNotEmpty($data['agent_name']);

        // Pastikan cross-check baris connote (termasuk JTR23 komisi 10%) cocok persis
        $this->assertEquals(1431000.00, $data['pembanding']['sum_line_total']);
        $this->assertEquals(270445.10, $data['pembanding']['sum_commission_amount']);
    }

    public function test_packing_list_fixture_pl_4627_exact_values(): void
    {
        $path = base_path('tests/Fixtures/teks/PL_4627.txt');
        $this->assertFileExists($path);
        $text = file_get_contents($path);

        $hasil = $this->plParser->parse($text);
        $this->assertTrue($hasil->isSuccess());
        $data = $hasil->data;

        $this->assertEquals('PL/17/2510004627', $data['no_pl_jne']);
        $this->assertEquals('07-11-2026', $data['tanggal_pl']);
        $this->assertEquals(31, $data['jumlah_paket']);
        $this->assertEquals('486.300,00', $data['total']);
        $this->assertEquals('104.668,65', $data['discount_charge']);
        $this->assertEquals('0,00', $data['e_voucher']);
        $this->assertEquals('381.631,35', $data['grand_total']);
        $this->assertEquals('BASECLG', $data['user_name_jne']);

        // Komponen asuransi 5.300 pada baris 9 terhitung sehingga sum_line_total = 486.300,00
        $this->assertEquals(486300.00, $data['pembanding']['sum_line_total']);
    }

    public function test_cashless_fixture_cl_061126_exact_values(): void
    {
        $path = base_path('tests/Fixtures/teks/CL_061126.txt');
        $this->assertFileExists($path);
        $text = file_get_contents($path);

        $hasil = $this->csParser->parse($text);
        $this->assertTrue($hasil->isSuccess());
        $data = $hasil->data;

        $this->assertEquals('06-11-2026', $data['tanggal_cashless']);
        $this->assertCount(1, $data['items']);
        $this->assertEquals(1, $data['ringkasan']['jumlah_connote']);
        $this->assertEquals(13000.00, $data['ringkasan']['total_cnote_amount_raw']);
        $this->assertEquals(195000.00, $data['ringkasan']['total_goods_val_raw']);
        $this->assertEquals('13.000,00', $data['ringkasan']['total_cnote_amount']);
        $this->assertEquals('195.000,00', $data['ringkasan']['total_goods_val']);
        $this->assertNotEmpty($data['agent_name']);
    }

    public function test_cashless_fixture_cl_071126_multiline_unwrapping(): void
    {
        $path = base_path('tests/Fixtures/teks/CL_071126.txt');
        $this->assertFileExists($path);
        $text = file_get_contents($path);

        $hasil = $this->csParser->parse($text);
        $this->assertTrue($hasil->isSuccess());
        $data = $hasil->data;

        $this->assertEquals('07-11-2026', $data['tanggal_cashless']);
        // Baris 8 PELANGGAN SAMARAN yang terpotong 2 baris tetap terurai sebagai 8 connote
        $this->assertCount(8, $data['items']);
        $this->assertEquals(8, $data['ringkasan']['jumlah_connote']);
        $this->assertEquals(118000.00, $data['ringkasan']['total_cnote_amount_raw']);
        $this->assertEquals(83300.00, $data['ringkasan']['total_goods_val_raw']);

        // Verifikasi row 8 terurai dengan benar
        $row8 = $data['items'][7];
        $this->assertEquals('TG3588810964', $row8['cnote_no']);
        $this->assertStringContainsString('PELANGGAN', $row8['merchant']);
    }

    public function test_sanitize_file_name_security_and_length(): void
    {
        // Path traversal
        $this->assertEquals('laporan.pdf', EkstraksiPdfController::sanitizeFileName('../../laporan.pdf'));
        $this->assertEquals('laporan.pdf', EkstraksiPdfController::sanitizeFileName('..\\..\\laporan.pdf'));

        // Karakter terlarang diganti menjadi aman
        $sanitized = EkstraksiPdfController::sanitizeFileName('lap:oran*pl?"test"<>|.pdf');
        $this->assertStringNotContainsString(':', $sanitized);
        $this->assertStringNotContainsString('*', $sanitized);
        $this->assertStringNotContainsString('?', $sanitized);
        $this->assertStringNotContainsString('<', $sanitized);
        $this->assertStringNotContainsString('>', $sanitized);
        $this->assertStringNotContainsString('|', $sanitized);
        $this->assertStringEndsWith('.pdf', $sanitized);

        // Nama file sangat panjang (> 255 karakter)
        $veryLongName = str_repeat('a', 300) . '.pdf';
        $truncated = EkstraksiPdfController::sanitizeFileName($veryLongName);
        $this->assertLessThanOrEqual(255, strlen($truncated));
        $this->assertStringEndsWith('.pdf', $truncated);
    }

    public function test_agent_name_extracted_on_pl_and_cashless(): void
    {
        $plHasil = $this->plParser->parse($this->plFixtureText);
        $this->assertTrue($plHasil->isSuccess());
        $this->assertNotNull($plHasil->data['agent_name']);
        $this->assertEquals('GORDA RAYA', $plHasil->data['agent_name']);

        $csHasil = $this->csParser->parse($this->csFixtureText);
        $this->assertTrue($csHasil->isSuccess());
        $this->assertNotNull($csHasil->data['agent_name']);
        $this->assertEquals('GORDA RAYA', $csHasil->data['agent_name']);
    }

    public function test_cashless_fixture_cl_131126_anchor_split_multiline_and_glued_fields(): void
    {
        $path = base_path('tests/Fixtures/teks/CL_131126.txt');
        $this->assertFileExists($path);
        $text = file_get_contents($path);

        $hasil = $this->csParser->parse($text);

        $this->assertTrue($hasil->isSuccess(), 'Ekstraksi fixture CL_131126 harus berhasil');
        // Total 94.000,00 dan 131.810,00 cocok tanpa peringatan
        $this->assertEmpty($hasil->peringatan, 'Fixture CL_131126 harus cocok tanpa peringatan: ' . implode(', ', $hasil->peringatan));

        $data = $hasil->data;
        $this->assertCount(5, $data['items']);

        // Baris 1: 1ANA ... JNRC-2003992170 Y 26,000.00SRG22216 REG23 1 0 38,511.00
        $row1 = $data['items'][0];
        $this->assertEquals('ANA', $row1['merchant']);
        $this->assertEquals('JNRC-2003992170', $row1['cnote_no']);
        $this->assertEquals('Y', $row1['approved']);
        $this->assertEquals(26000.00, $row1['cnote_amount_raw']);
        $this->assertEquals('26.000,00', $row1['cnote_amount']);
        $this->assertEquals('SRG22216', $row1['destination']);
        $this->assertEquals('REG23', $row1['services']);
        $this->assertEquals(38511.00, $row1['goods_val_raw']);
        $this->assertEquals('38.511,00', $row1['goods_val']);

        // Baris 2: CM44708561333 Y 23,000.00 SRG21803 REG23 1 1 1,000.00
        $row2 = $data['items'][1];
        $this->assertEquals('SHOPEE SELLER', $row2['merchant']);
        $this->assertEquals('CM44708561333', $row2['cnote_no']);
        $this->assertEquals(23000.00, $row2['cnote_amount_raw']);
        $this->assertEquals('SRG21803', $row2['destination']);
        $this->assertEquals(1000.00, $row2['goods_val_raw']);

        // Baris 5: multi-line merchant "AYAH AISYAH DAN\nRAFFA" terhubung utuh dengan satu spasi
        $row5 = $data['items'][4];
        $this->assertEquals('AYAH AISYAH DAN RAFFA', $row5['merchant']);
        $this->assertEquals('TG3580852071', $row5['cnote_no']);
        $this->assertEquals('Y', $row5['approved']);
        $this->assertEquals(11000.00, $row5['cnote_amount_raw']);
        $this->assertEquals('CGK10106', $row5['destination']);
        $this->assertEquals('REG23', $row5['services']);
        $this->assertEquals(19499.00, $row5['goods_val_raw']);

        // Ringkasan finansial cocok dengan total PDF
        $this->assertEquals(5, $data['ringkasan']['jumlah_connote']);
        $this->assertEquals(94000.00, $data['ringkasan']['total_cnote_amount_raw']);
        $this->assertEquals(131810.00, $data['ringkasan']['total_goods_val_raw']);
        $this->assertEquals('94.000,00', $data['ringkasan']['total_cnote_amount']);
        $this->assertEquals('131.810,00', $data['ringkasan']['total_goods_val']);
        $this->assertEquals(94000.00, $data['ringkasan']['total_cnote_pdf']);
        $this->assertEquals(131810.00, $data['ringkasan']['total_goods_pdf']);
    }
}
