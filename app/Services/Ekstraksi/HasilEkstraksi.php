<?php

namespace App\Services\Ekstraksi;

class HasilEkstraksi
{
    public function __construct(
        public ?array $data = null,
        public array $peringatan = [],
        public array $galat = []
    ) {}

    public static function success(array $data, array $peringatan = []): self
    {
        return new self(data: $data, peringatan: $peringatan, galat: []);
    }

    public static function error(string|array $galat, array $peringatan = []): self
    {
        $galatList = is_array($galat) ? $galat : [$galat];
        return new self(data: null, peringatan: $peringatan, galat: $galatList);
    }

    public function isSuccess(): bool
    {
        return empty($this->galat) && !is_null($this->data);
    }

    public function hasPeringatan(): bool
    {
        return !empty($this->peringatan);
    }

    public function addPeringatan(string $pesan): self
    {
        $this->peringatan[] = $pesan;
        return $this;
    }

    public function addGalat(string $pesan): self
    {
        $this->galat[] = $pesan;
        return $this;
    }

    public function toArray(): array
    {
        return [
            'data' => $this->data,
            'peringatan' => $this->peringatan,
            'galat' => $this->galat,
        ];
    }
}
