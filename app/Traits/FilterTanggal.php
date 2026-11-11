<?php

namespace App\Traits;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

trait FilterTanggal
{
    /**
     * Scope untuk filter rentang tanggal secara inklusif (>= tanggal awal dan <= tanggal akhir).
     *
     * Contoh penggunaan:
     * - $query->betweenTanggal('2025-01-01', '2025-01-10') // menggunakan default date column model
     * - $query->betweenTanggal('tanggal_pl', '2025-01-01', '2025-01-10') // kolom kustom
     */
    public function scopeBetweenTanggal(Builder $query, string $columnOrStart, ?string $startOrEnd = null, ?string $end = null): Builder
    {
        if ($end !== null) {
            $column = $columnOrStart;
            $startRaw = $startOrEnd;
            $endRaw = $end;
        } else {
            $column = property_exists($this, 'dateColumn') ? $this->dateColumn : 'created_at';
            $startRaw = $columnOrStart;
            $endRaw = $startOrEnd;
        }

        $startDate = $this->normalizeDateForQuery($startRaw);
        $endDate = $this->normalizeDateForQuery($endRaw);

        return $query->whereDate($column, '>=', $startDate)
                     ->whereDate($column, '<=', $endDate);
    }

    /**
     * Helper normalisasi input tanggal ke format murni Y-m-d
     */
    protected function normalizeDateForQuery($val): string
    {
        if ($val instanceof Carbon || $val instanceof \DateTimeInterface) {
            return $val->format('Y-m-d');
        }
        $str = trim((string) $val);
        try {
            if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $str)) {
                return Carbon::createFromFormat('d-m-Y', $str)->format('Y-m-d');
            }
            return Carbon::parse($str)->format('Y-m-d');
        } catch (\Throwable $e) {
            return $str;
        }
    }
}
