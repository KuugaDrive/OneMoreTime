<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Support\NumberParser;
use App\Models\CashlessItem;
use InvalidArgumentException;

class StoreCashlessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $user = auth()->user();
        if ($user && $user->isAdmin()) {
            if (empty($user->id_cab)) {
                abort(403, 'Akun Anda belum terikat ke cabang. Hubungi Owner.');
            }
            $this->merge([
                'id_cab' => $user->id_cab,
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'id_cab' => 'required|string|exists:cabangs,id_cab',
            'tanggal_cashless' => 'required',
            'ket_cashless' => 'nullable|string',
            'agent_name' => 'nullable|string|max:100',
            'nama_file_pdf' => 'nullable|string|max:255',
            'items' => 'required|array|min:1',
            'items.*.merchant' => 'required|string|max:100',
            'items.*.user_id_jne' => 'required|string|max:50',
            'items.*.cnote_no' => 'required|string|max:30',
            'items.*.approved' => 'required|string|max:10',
            'items.*.cnote_amount' => 'required',
            'items.*.destination' => 'required|string|max:20',
            'items.*.services' => 'required|string|max:20',
            'items.*.goods_val' => 'nullable',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $items = $this->input('items', []);
            if (!is_array($items) || count($items) === 0) {
                return;
            }

            $currentKodeTrx = $this->route('kode');
            $seenCnotes = [];

            foreach ($items as $index => $item) {
                $rowNum = $index + 1;
                $cnoteNo = isset($item['cnote_no']) ? trim($item['cnote_no']) : '';

                if ($cnoteNo !== '') {
                    // 1. Cek duplikasi antar baris dalam form yang sama
                    if (in_array(strtolower($cnoteNo), array_map('strtolower', $seenCnotes), true)) {
                        $validator->errors()->add("items.{$index}.cnote_no", "Cnote No. {$cnoteNo} sudah pernah diinput.");
                        $validator->errors()->add("cnote_no", "Cnote No. {$cnoteNo} sudah pernah diinput.");
                    } else {
                        $seenCnotes[] = $cnoteNo;
                    }

                    // 2. Cek duplikasi di database (kecualikan dokumen sendiri saat edit)
                    $existsQuery = CashlessItem::where('cnote_no', $cnoteNo);
                    if (!empty($currentKodeTrx)) {
                        $existsQuery->where('kode_trx_cs', '!=', $currentKodeTrx);
                    }
                    if ($existsQuery->exists()) {
                        $validator->errors()->add("items.{$index}.cnote_no", "Cnote No. {$cnoteNo} sudah pernah diinput.");
                        $validator->errors()->add("cnote_no", "Cnote No. {$cnoteNo} sudah pernah diinput.");
                    }
                }

                // 3. Validasi angka cnote_amount
                if (isset($item['cnote_amount'])) {
                    try {
                        $amount = NumberParser::parse($item['cnote_amount']);
                        if ($amount < 0) {
                            $validator->errors()->add("items.{$index}.cnote_amount", "Cnote Amount baris {$rowNum} tidak boleh bernilai negatif.");
                        }
                    } catch (InvalidArgumentException $e) {
                        $validator->errors()->add("items.{$index}.cnote_amount", "Format angka tidak dikenali pada Cnote Amount baris {$rowNum}.");
                    }
                }

                // 4. Validasi angka goods_val
                if (isset($item['goods_val']) && $item['goods_val'] !== '' && $item['goods_val'] !== null) {
                    try {
                        $goods = NumberParser::parse($item['goods_val']);
                        if ($goods < 0) {
                            $validator->errors()->add("items.{$index}.goods_val", "Goods Val baris {$rowNum} tidak boleh bernilai negatif.");
                        }
                    } catch (InvalidArgumentException $e) {
                        $validator->errors()->add("items.{$index}.goods_val", "Format angka tidak dikenali pada Goods Val baris {$rowNum}.");
                    }
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'id_cab.required' => 'Cabang wajib dipilih.',
            'id_cab.exists' => 'Cabang yang dipilih tidak valid di sistem.',
            'tanggal_cashless.required' => 'Tanggal laporan cashless wajib diisi.',
            'items.required' => 'Daftar connote tidak boleh kosong.',
            'items.min' => 'Minimal harus menginput satu connote.',
            'items.*.merchant.required' => 'Kolom Merchant wajib diisi.',
            'items.*.user_id_jne.required' => 'Kolom User Id wajib diisi.',
            'items.*.cnote_no.required' => 'Kolom Cnote No. wajib diisi.',
            'items.*.approved.required' => 'Kolom Approved wajib dipilih.',
            'items.*.cnote_amount.required' => 'Kolom Cnote Amount wajib diisi.',
            'items.*.destination.required' => 'Kolom Destination wajib diisi.',
            'items.*.services.required' => 'Kolom Services wajib diisi.',
            'agent_name.max' => 'Agent Name maksimal 100 karakter.',
            'nama_file_pdf.max' => 'Nama File PDF maksimal 255 karakter.',
        ];
    }
}
