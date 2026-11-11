<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashlessItem extends Model
{
    protected $table = 'cashless_items';

    protected $fillable = [
        'kode_trx_cs',
        'merchant',
        'user_id_jne',
        'cnote_no',
        'approved',
        'cnote_amount',
        'destination',
        'services',
        'goods_val',
    ];

    protected $casts = [
        'cnote_amount' => 'decimal:2',
        'goods_val' => 'decimal:2',
    ];

    public function cashless(): BelongsTo
    {
        return $this->belongsTo(Cashless::class, 'kode_trx_cs', 'kode_trx_cs');
    }
}
