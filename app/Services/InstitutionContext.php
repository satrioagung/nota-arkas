<?php

namespace App\Services;

use App\Models\Institution;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class InstitutionContext
{
    private const SESSION_KEY = 'active_institution_id';

    public function restrictedInstitutionId(): ?int
    {
        if (! Auth::check()) {
            return null;
        }

        $institutionId = Auth::user()?->institution_id;

        return $institutionId !== null ? (int) $institutionId : null;
    }

    public function id(): ?int
    {
        if (! Schema::hasTable('institutions')) {
            return null;
        }

        $restrictedId = $this->restrictedInstitutionId();
        if ($restrictedId !== null && Institution::query()->whereKey($restrictedId)->exists()) {
            session()->put(self::SESSION_KEY, $restrictedId);

            return $restrictedId;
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

        $restrictedId = $this->restrictedInstitutionId();
        if ($restrictedId !== null && $model->id !== $restrictedId) {
            throw new DomainException('Akun Anda hanya memiliki akses ke lembaga Anda sendiri.');
        }

        session()->put(self::SESSION_KEY, $model->id);

        return $model;
    }

    public function clear(): void
    {
        $restrictedId = $this->restrictedInstitutionId();
        if ($restrictedId !== null) {
            session()->put(self::SESSION_KEY, $restrictedId);

            return;
        }

        session()->forget(self::SESSION_KEY);
    }
}
