<?php

namespace App\Services;

use App\Models\Institution;
use Illuminate\Support\Facades\Schema;

class InstitutionContext
{
    private const SESSION_KEY = 'active_institution_id';

    public function id(): ?int
    {
        if (! Schema::hasTable('institutions')) {
            return null;
        }

        $sessionId = session()->get(self::SESSION_KEY);

        if ($sessionId !== null && Institution::query()->whereKey($sessionId)->exists()) {
            return (int) $sessionId;
        }

        $firstId = Institution::query()->orderBy('id')->value('id');

        if ($firstId !== null) {
            session()->put(self::SESSION_KEY, (int) $firstId);

            return (int) $firstId;
        }

        session()->forget(self::SESSION_KEY);

        return null;
    }

    public function active(): ?Institution
    {
        $id = $this->id();

        if ($id === null) {
            return null;
        }

        return Institution::query()->with('setting')->find($id);
    }

    public function setActive(Institution|int $institution): Institution
    {
        $model = $institution instanceof Institution
            ? Institution::query()->findOrFail($institution->id)
            : Institution::query()->findOrFail($institution);

        session()->put(self::SESSION_KEY, $model->id);

        return $model;
    }

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
    }
}
