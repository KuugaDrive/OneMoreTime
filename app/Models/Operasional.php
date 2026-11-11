<?php

namespace App\Models;

use App\Traits\FilterTanggal;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Operasional extends Model
{
    use FilterTanggal;

    protected $table = 'operasionals';
    protected $primaryKey = 'kode_trx_ops';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $dateColumn = 'tanggal_trx_ops';

    protected $fillable = [
        'kode_trx_ops',
        'id_cab',
        'tanggal_trx_ops',
        'beban_ops_id',
        'nominal',
        'ket_trx_ops',
        'created_by',
    ];

    protected $casts = [
        'tanggal_trx_ops' => 'date',
        'nominal' => 'decimal:2',
    ];

    public function setTanggalTrxOpsAttribute($value)
    {
        $this->attributes['tanggal_trx_ops'] = $value ? Carbon::parse($value)->format('Y-m-d') : null;
    }

    public function cabang(): BelongsTo
    {
        return $this->belongsTo(Cabang::class, 'id_cab', 'id_cab')->withTrashed();
    }

    public function getNamaCabangAttribute(): string
    {
        return $this->cabang ? $this->cabang->nama_cabang : '-';
    }

    public function bebanOps(): BelongsTo
    {
        return $this->belongsTo(BebanOps::class, 'beban_ops_id', 'id_ops');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id_user');
    }
}
