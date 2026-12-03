<?php

namespace App\Livewire\Components;

use App\Models\Institution;
use App\Services\InstitutionContext;
use DomainException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

class InstitutionSwitcher extends Component
{
    public ?int $activeInstitutionId = null;

    public function mount(InstitutionContext $context): void
    {
        $this->activeInstitutionId = $context->id();
    }

    #[On('institutions-updated')]
    #[On('institution-switched')]
    public function syncActiveInstitution(InstitutionContext $context): void
    {
        $this->activeInstitutionId = $context->id();
    }

    public function switchInstitution(int $institutionId, InstitutionContext $context): void
    {
        try {
            $institution = $context->setActive($institutionId);
            $this->activeInstitutionId = $institution->id;

            $this->dispatch('institution-switched', institutionId: $institution->id);
            $this->dispatch('toast', message: 'Lembaga aktif diubah ke '.$institution->name, type: 'success');
        } catch (DomainException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function render(InstitutionContext $context): View
    {
        $restrictedId = $context->restrictedInstitutionId();

        $institutions = Institution::query()
            ->when($restrictedId !== null, fn ($q) => $q->where('id', $restrictedId))
            ->orderBy('name')
            ->get(['id', 'name', 'npsn', 'education_level']);

        $activeInstitution = $institutions->firstWhere('id', $this->activeInstitutionId);

        return view('livewire.components.institution-switcher', [
            'institutions' => $institutions,
            'activeInstitution' => $activeInstitution,
            'isInstitutionLocked' => $restrictedId !== null,
        ]);
    }
}
