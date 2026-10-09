<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Log audit seluruh notifikasi masuk. Sengaja TIDAK memakai scope tenant karena
 * notifikasi dengan kode institusi tak dikenal / signature salah juga harus tercatat.
 * Jangan diekspos lewat API tanpa filter institusi_id eksplisit.
 */
class WebhookLog extends Model
{
    protected $table = 'webhook_log';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['signature_valid' => 'boolean'];
    }
}
