<?php

namespace App\Models\Concerns;

use App\Models\Institution;
use App\Services\InstitutionContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToInstitution
{
    public static function bootBelongsToInstitution(): void
    {
        static::creating(function ($model): void {
            if (empty($model->institution_id)) {
                $activeId = app(InstitutionContext::class)->id();
                if ($activeId !== null) {
                    $model->institution_id = $activeId;
                }
            }
        });
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function scopeForInstitution(Builder $query, Institution|int $institution): Builder
    {
        $id = $institution instanceof Institution ? $institution->id : $institution;

        return $query->where($this->qualifyColumn('institution_id'), $id);
    }

    public function scopeForActiveInstitution(Builder $query): Builder
    {
        $activeId = app(InstitutionContext::class)->id();

        if ($activeId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where($this->qualifyColumn('institution_id'), $activeId);
    }
}
