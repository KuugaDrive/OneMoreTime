<?php

namespace App\Models;

use App\Traits\FilterTanggal;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cashless extends Model
{
    use FilterTanggal;

    protected $table = 'cashlesses';
    protected $primaryKey = 'kode_trx_cs';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $dateColumn = 'tanggal_cashless';

    protected $fillable = [
        'kode_trx_cs',
        'tanggal_cashless',
        'id_cab',
        'jumlah_connote',
        'total_cnote_amount',
        'total_goods_val',
        'agent_name',
        'nama_file_pdf',
        'catatan_ekstraksi',
        'ket_cashless',
        'created_by',
    ];

    protected $casts = [
        'tanggal_cashless' => 'date',
        'jumlah_connote' => 'integer',
        'total_cnote_amount' => 'decimal:2',
        'total_goods_val' => 'decimal:2',
    ];

    public function setTanggalCashlessAttribute($value)
    {
        $this->attributes['tanggal_cashless'] = $value ? Carbon::parse($value)->format('Y-m-d') : null;
    }

    public function cabang(): BelongsTo
    {
        return $this->belongsTo(Cabang::class, 'id_cab', 'id_cab')->withTrashed();
    }

    public function getNamaCabangAttribute(): string
    {
        return $this->cabang ? $this->cabang->nama_cabang : '-';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id_user');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CashlessItem::class, 'kode_trx_cs', 'kode_trx_cs');
    }
}
