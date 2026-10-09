<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TagihanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'nomor_tagihan' => $this->nomor_tagihan,
            'nim' => $this->nim,
            'semester' => $this->semester,
            'nominal' => $this->nominal,
            'status' => $this->status->value,
            'kedaluwarsa_at' => $this->kedaluwarsa_at->toIso8601String(),
            'dibayar_at' => $this->dibayar_at?->toIso8601String(),
            'transaksi' => TransaksiResource::collection($this->whenLoaded('transaksi')),
        ];
    }
}
