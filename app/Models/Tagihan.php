<?php

namespace App\Models;

use App\Enums\StatusTagihan;
use App\Tenancy\BelongsToInstitusi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tagihan extends Model
{
    use BelongsToInstitusi;

    protected $table = 'tagihan';

    protected $attributes = ['status' => 'belum_bayar'];

    protected $fillable = ['nomor_tagihan', 'nim', 'semester', 'nominal', 'kedaluwarsa_at', 'status', 'dibayar_at'];

    protected function casts(): array
    {
        return [
            'nominal' => 'integer',
            'kedaluwarsa_at' => 'datetime',
            'dibayar_at' => 'datetime',
            'status' => StatusTagihan::class,
        ];
    }

    public function transaksi(): HasMany
    {
        return $this->hasMany(Transaksi::class)->orderBy('id');
    }
}
