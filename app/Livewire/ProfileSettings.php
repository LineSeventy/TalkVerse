<?php

namespace App\Livewire;

use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Profile Settings')]
class ProfileSettings extends Component
{
    public string $name = '';

    public string $email = '';

    public string $username = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $user = Auth::user();
        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
        $this->username = (string) $user->username;
    }

    public function updateProfile(UpdateUserProfileInformation $updater): void
    {
        $this->resetErrorBag();

        $updater->update(Auth::user(), [
            'name' => $this->name,
            'email' => $this->email,
        ]);

        session()->flash('profile_status', 'Profile updated successfully.');
    }

    public function updatePassword(UpdateUserPassword $updater): void
    {
        $this->resetErrorBag();

        $updater->update(Auth::user(), [
            'current_password' => $this->current_password,
            'password' => $this->password,
            'password_confirmation' => $this->password_confirmation,
        ]);

        $this->reset(['current_password', 'password', 'password_confirmation']);
        session()->flash('password_status', 'Password updated successfully.');
    }

    public function render()
    {
        return view('livewire.profile-settings');
    }
}
