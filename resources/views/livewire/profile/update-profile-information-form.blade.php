<?php

use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;

new class extends Component
{
    public string $name = '';
    public string $nidn = '';
    public string $email = '';
    public string $phone = '';
    public string $study_program_id = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->nidn = Auth::user()->nidn ?? '';
        $this->email = Auth::user()->email;
        $this->phone = Auth::user()->phone ?? '';
        $this->study_program_id = (string) (Auth::user()->study_program_id ?? '');
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'nidn' => ['nullable', 'string', 'regex:/^\d{8,18}$/', Rule::unique(User::class)->ignore($user->id)],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            'phone' => ['nullable', 'string', 'regex:/^(\+62|62|0)8\d{7,12}$/'],
            'study_program_id' => ['nullable', 'integer', Rule::exists(StudyProgram::class, 'id')],
        ], [
            'nidn.regex' => 'NIDN/NIDK harus berupa 8–18 digit angka.',
            'phone.regex' => 'Nomor HP tidak valid (contoh: 081234567890).',
        ]);

        $user->fill([
            ...$validated,
            'nidn' => $validated['nidn'] ?: null,
            'phone' => $validated['phone'] ?: null,
            'study_program_id' => $validated['study_program_id'] ?: null,
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->dispatch('profile-updated', name: $user->name);
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function sendVerification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }
}; ?>

<section>
    <header>
        <h2 class="text-lg font-semibold text-[color:var(--text)]">
            {{ __('Profile Information') }}
        </h2>

        <p class="mt-1 text-sm text-[color:var(--sub)]">
            Perbarui nama, NIDN, email, dan nomor HP akun Anda.
        </p>
    </header>

    <form wire:submit="updateProfileInformation" class="mt-6 space-y-6">
        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input wire:model="name" id="name" name="name" type="text" class="mt-1 block w-full" required autofocus autocomplete="name" />
            <x-input-error class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <x-input-label for="nidn" value="NIDN / NIDK" />
                <x-text-input wire:model="nidn" id="nidn" name="nidn" type="text" inputmode="numeric" class="mt-1 block w-full" />
                <x-input-error class="mt-2" :messages="$errors->get('nidn')" />
            </div>

            <div>
                <x-input-label for="phone" value="No. HP / WhatsApp" />
                <x-text-input wire:model="phone" id="phone" name="phone" type="tel" class="mt-1 block w-full" autocomplete="tel" />
                <x-input-error class="mt-2" :messages="$errors->get('phone')" />
            </div>
        </div>

        <div>
            <x-input-label for="study_program_id" value="Program Studi (Homebase)" />
            <x-study-program-select id="study_program_id" wire:model="study_program_id" class="f-input mt-1" placeholder="— Belum diisi —" />
            <x-input-error class="mt-2" :messages="$errors->get('study_program_id')" />
        </div>

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input wire:model="email" id="email" name="email" type="email" class="mt-1 block w-full" required autocomplete="username" />
            <x-input-error class="mt-2" :messages="$errors->get('email')" />

            @if (auth()->user() instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! auth()->user()->hasVerifiedEmail())
                <div>
                    <p class="text-sm mt-2 text-[color:var(--text)]">
                        {{ __('Your email address is unverified.') }}

                        <button wire:click.prevent="sendVerification" class="underline text-sm text-[color:var(--sub)] hover:text-[color:var(--text)] rounded-md focus:outline-none focus:ring-2">
                            {{ __('Click here to re-send the verification email.') }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <p class="mt-2 font-medium text-sm text-green-600">
                            {{ __('A new verification link has been sent to your email address.') }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('Save') }}</x-primary-button>

            <x-action-message class="me-3" on="profile-updated">
                {{ __('Saved.') }}
            </x-action-message>
        </div>
    </form>
</section>
