<?php

namespace App\Tenancy;

use App\Models\Institusi;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToInstitusi
{
    protected static function bootBelongsToInstitusi(): void
    {
        static::addGlobalScope(new InstitusiScope);

        // institusi_id selalu berasal dari context, bukan dari input klien.
        static::creating(function ($model) {
            $model->institusi_id = app(TenantContext::class)->id();
        });
    }

    public function institusi(): BelongsTo
    {
        return $this->belongsTo(Institusi::class);
    }
}
