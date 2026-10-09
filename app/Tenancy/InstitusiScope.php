<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Fail-closed: tanpa tenant context, query melempar LogicException
 * sehingga tidak pernah mengembalikan data lintas institusi.
 */
class InstitusiScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('institusi_id'), app(TenantContext::class)->id());
    }
}
