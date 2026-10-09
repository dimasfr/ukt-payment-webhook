<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Institusi extends Model
{
    protected $table = 'institusi';

    protected $fillable = ['kode', 'nama', 'webhook_secret', 'api_key_hash'];

    protected $hidden = ['webhook_secret', 'api_key_hash'];

    protected function casts(): array
    {
        return ['webhook_secret' => 'encrypted'];
    }

    public static function hashApiKey(string $apiKey): string
    {
        return hash('sha256', $apiKey);
    }
}
