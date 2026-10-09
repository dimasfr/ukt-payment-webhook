<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransaksiResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'event_id' => $this->event_id,
            'tipe' => $this->tipe,
            'nominal' => $this->nominal,
            'status_sebelum' => $this->status_sebelum->value,
            'status_sesudah' => $this->status_sesudah->value,
            'catatan' => $this->catatan,
            'terjadi_at' => $this->terjadi_at?->toIso8601String(),
            'dicatat_at' => $this->created_at->toIso8601String(),
        ];
    }
}
