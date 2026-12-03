<?php

namespace App\Livewire\Auth;

use App\Services\Arkas\ArkasAuthService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.guest')]
#[Title('Masuk')]
class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public ?string $statusMessage = null;

    public function mount(): void
    {
        $prefillEmail = request()->query('email') ?: session('registered_email');
        if (is_string($prefillEmail) && trim($prefillEmail) !== '') {
            $this->email = trim($prefillEmail);
        }

        $flashStatus = session('registered_message');
        if (is_string($flashStatus) && trim($flashStatus) !== '') {
            $this->statusMessage = $flashStatus;
        }
    }

    public function login(ArkasAuthService $authService): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Email akun ARKAS wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Password akun ARKAS wajib diisi.',
        ]);

        $authService->attemptLogin($this->email, $this->password, $this->remember);

        $this->redirectIntended(route('dashboard'), navigate: false);
    }

    public function render(): View
    {
        return view('livewire.auth.login')->layoutData([
            'title' => 'Masuk',
        ]);
    }
}
