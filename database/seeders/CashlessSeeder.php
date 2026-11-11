<?php

namespace Database\Seeders;

use App\Models\Cashless;
use App\Models\CashlessItem;
use Illuminate\Database\Seeder;

class CashlessSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Data lama (ringkasan tanpa item connote) untuk backward compatibility
        Cashless::updateOrCreate(
            ['kode_trx_cs' => 'CS-20250105-001'],
            [
                'tanggal_cashless' => '2025-01-05',
                'id_cab' => 'CB-001',
                'jumlah_connote' => 10,
                'total_cnote_amount' => 250000.00,
                'total_goods_val' => 500000.00,
                'ket_cashless' => 'Arsip ringkasan dokumen cashless lama',
                'created_by' => 'USR-001',
            ]
        );

        // 2. Data baru: contoh dokumen 6 connote
        // Total Cnote Amount = 11.000 + 28.000 + 38.500 + 11.000 + 9.000 + 9.000 = 106.500,00
        // Total Goods Val = 0 + 200.000 + 350.500 + 100.000 + 50.000 + 25.000 = 725.500,00
        $doc = Cashless::updateOrCreate(
            ['kode_trx_cs' => 'CS-20250110-002'],
            [
                'tanggal_cashless' => '2025-01-10',
                'id_cab' => 'CB-001',
                'jumlah_connote' => 6,
                'total_cnote_amount' => 106500.00,
                'total_goods_val' => 725500.00,
                'ket_cashless' => 'Contoh Dokumen Fisik Cashless 6 Connote',
                'created_by' => 'USR-001',
            ]
        );

        $items = [
            [
                'merchant' => 'Shopee ID',
                'user_id_jne' => 'JNE_SP_01',
                'cnote_no' => 'CN-CS-001',
                'approved' => 'Y',
                'cnote_amount' => 11000.00,
                'destination' => 'CGK10000',
                'services' => 'REG',
                'goods_val' => 0.00,
            ],
            [
                'merchant' => 'Tokopedia',
                'user_id_jne' => 'JNE_TP_02',
                'cnote_no' => 'CN-CS-002',
                'approved' => 'Y',
                'cnote_amount' => 28000.00,
                'destination' => 'BDO10000',
                'services' => 'YES',
                'goods_val' => 200000.00,
            ],
            [
                'merchant' => 'TikTok Shop',
                'user_id_jne' => 'JNE_TT_03',
                'cnote_no' => 'CN-CS-003',
                'approved' => 'Y',
                'cnote_amount' => 38500.00,
                'destination' => 'SUB10000',
                'services' => 'REG',
                'goods_val' => 350500.00,
            ],
            [
                'merchant' => 'Lazada ID',
                'user_id_jne' => 'JNE_LZ_04',
                'cnote_no' => 'CN-CS-004',
                'approved' => 'Y',
                'cnote_amount' => 11000.00,
                'destination' => 'JOG10000',
                'services' => 'OKE',
                'goods_val' => 100000.00,
            ],
            [
                'merchant' => 'Blibli',
                'user_id_jne' => 'JNE_BB_05',
                'cnote_no' => 'CN-CS-005',
                'approved' => 'N',
                'cnote_amount' => 9000.00,
                'destination' => 'SOC10000',
                'services' => 'REG',
                'goods_val' => 50000.00,
            ],
            [
                'merchant' => 'Bukalapak',
                'user_id_jne' => 'JNE_BL_06',
                'cnote_no' => 'CN-CS-006',
                'approved' => 'Y',
                'cnote_amount' => 9000.00,
                'destination' => 'SRG10000',
                'services' => 'REG',
                'goods_val' => 25000.00,
            ],
        ];

        $doc->items()->delete();
        foreach ($items as $item) {
            $doc->items()->create($item);
        }
    }
}
