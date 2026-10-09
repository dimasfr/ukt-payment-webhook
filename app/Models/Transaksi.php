<?php

namespace App\Models;

use App\Enums\StatusTagihan;
use App\Tenancy\BelongsToInstitusi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaksi extends Model
{
    use BelongsToInstitusi;

    protected $table = 'transaksi';

    protected $fillable = [
        'tagihan_id', 'event_id', 'tipe', 'nominal',
        'status_sebelum', 'status_sesudah', 'catatan', 'terjadi_at',
    ];

    protected function casts(): array
    {
        return [
            'nominal' => 'integer',
            'terjadi_at' => 'datetime',
            'status_sebelum' => StatusTagihan::class,
            'status_sesudah' => StatusTagihan::class,
        ];
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(Tagihan::class);
    }
}
