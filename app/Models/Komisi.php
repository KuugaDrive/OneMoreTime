<?php

namespace App\Models;

use App\Traits\FilterTanggal;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Komisi extends Model
{
    use FilterTanggal;

    protected $table = 'komisis';
    protected $primaryKey = 'kode_trx_cl';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $dateColumn = 'tanggal_tf';

    protected $fillable = [
        'kode_trx_cl',
        'id_cab',
        'tanggal_tf',
        'nominal',
        'ket_trx_cl',
        'created_by',
    ];

    protected $casts = [
        'tanggal_tf' => 'date',
        'nominal' => 'decimal:2',
    ];

    public function setTanggalTfAttribute($value)
    {
        $this->attributes['tanggal_tf'] = $value ? Carbon::parse($value)->format('Y-m-d') : null;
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
}
