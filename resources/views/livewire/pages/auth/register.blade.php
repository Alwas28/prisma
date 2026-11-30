<?php

use App\Models\Role;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.guest', ['width' => '520px'])] #[Title('Buat Akun')] class extends Component
{
    public string $name = '';
    public string $nidn = '';
    public string $email = '';
    public string $phone = '';
    public string $study_program_id = '';
    public string $password = '';
    public string $password_confirmation = '';
    public bool $agreement = false;

    /**
     * Handle an incoming registration request.
     *
     * Pendaftaran mandiri hanya untuk dosen; role lain diberikan oleh admin.
     */
    public function register(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'nidn' => ['required', 'string', 'regex:/^\d{8,18}$/', 'unique:'.User::class],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'phone' => ['nullable', 'string', 'regex:/^(\+62|62|0)8\d{7,12}$/'],
            'study_program_id' => [Rule::requiredIf(fn () => StudyProgram::exists()), 'nullable', 'integer', Rule::exists(StudyProgram::class, 'id')],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
            'agreement' => ['accepted'],
        ], [
            'nidn.regex' => 'NIDN/NIDK harus berupa 8–18 digit angka.',
            'phone.regex' => 'Nomor HP tidak valid (contoh: 081234567890).',
            'agreement.accepted' => 'Anda harus menyetujui pernyataan kebenaran data.',
            'study_program_id.required' => 'Pilih program studi Anda.',
        ]);

        $user = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'nidn' => $validated['nidn'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?: null,
                'study_program_id' => $validated['study_program_id'] ?: null,
                'password' => $validated['password'],
            ]);

            $user->assignRole(Role::DOSEN);

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);

        $this->redirect(route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<div>
    <div style="margin-bottom:22px">
        <span class="badge badge-accent" style="margin-bottom:10px">
            <i class="fa-solid fa-chalkboard-user" style="font-size:10px"></i> Pendaftaran Dosen
        </span>
        <h2 class="font-display" style="font-size:24px;font-weight:700">Buat akun baru</h2>
        <p style="font-size:13px;color:var(--sub);margin-top:4px">
            Akun digunakan untuk mengajukan hibah penelitian dan PkM internal.
        </p>
    </div>

    <form wire:submit="register" class="flex flex-col gap-4">
        <div>
            <x-input-label for="name" value="Nama Lengkap (beserta gelar)" />
            <div class="f-input-icon">
                <i class="fa-solid fa-id-card"></i>
                <x-text-input wire:model="name" id="name" type="text" name="name"
                    placeholder="Dr. Nama Dosen, S.T., M.T." required autofocus autocomplete="name" />
            </div>
            <x-input-error :messages="$errors->get('name')" />
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <x-input-label for="nidn" value="NIDN / NIDK" />
                <div class="f-input-icon">
                    <i class="fa-solid fa-hashtag"></i>
                    <x-text-input wire:model="nidn" id="nidn" type="text" inputmode="numeric" name="nidn"
                        placeholder="09xxxxxxxx" required />
                </div>
                <x-input-error :messages="$errors->get('nidn')" />
            </div>

            <div>
                <x-input-label for="phone" value="No. HP / WhatsApp" />
                <div class="f-input-icon">
                    <i class="fa-brands fa-whatsapp"></i>
                    <x-text-input wire:model="phone" id="phone" type="tel" name="phone"
                        placeholder="08xxxxxxxxxx" autocomplete="tel" />
                </div>
                <x-input-error :messages="$errors->get('phone')" />
            </div>
        </div>

        <div>
            <x-input-label for="study_program_id" value="Program Studi (Homebase)" />
            <x-study-program-select id="study_program_id" wire:model="study_program_id" />
            <x-input-error :messages="$errors->get('study_program_id')" />
        </div>

        <div>
            <x-input-label for="email" value="Email" />
            <div class="f-input-icon">
                <i class="fa-solid fa-envelope"></i>
                <x-text-input wire:model="email" id="email" type="email" name="email"
                    placeholder="nama@umkendari.ac.id" required autocomplete="username" />
            </div>
            <x-input-error :messages="$errors->get('email')" />
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" x-data="{ show: false }">
            <div>
                <x-input-label for="password" value="Kata Sandi" />
                <div class="f-input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <x-text-input wire:model="password" id="password" x-bind:type="show ? 'text' : 'password'" type="password"
                        name="password" placeholder="Min. 8 karakter" required autocomplete="new-password" style="padding-right:42px" />
                    <button type="button" class="f-addon" @click="show = !show" :title="show ? 'Sembunyikan' : 'Tampilkan'">
                        <i class="fa-solid" :class="show ? 'fa-eye-slash' : 'fa-eye'"></i>
                    </button>
                </div>
                <x-input-error :messages="$errors->get('password')" />
            </div>

            <div>
                <x-input-label for="password_confirmation" value="Ulangi Kata Sandi" />
                <div class="f-input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <x-text-input wire:model="password_confirmation" id="password_confirmation" x-bind:type="show ? 'text' : 'password'"
                        type="password" name="password_confirmation" placeholder="Ketik ulang" required autocomplete="new-password" />
                </div>
                <x-input-error :messages="$errors->get('password_confirmation')" />
            </div>
        </div>

        <div>
            <label for="agreement" class="flex items-start gap-2 cursor-pointer" style="font-size:12.5px;color:var(--sub);line-height:1.55">
                <input wire:model="agreement" id="agreement" type="checkbox" class="f-check" style="margin-top:2px;flex-shrink:0">
                Saya menyatakan data yang diisi benar dan saya adalah dosen Universitas Muhammadiyah Kendari.
            </label>
            <x-input-error :messages="$errors->get('agreement')" />
        </div>

        <x-primary-button class="w-full" style="padding:11px 18px;margin-top:4px" wire:loading.attr="disabled" wire:target="register">
            <span wire:loading.remove wire:target="register"><i class="fa-solid fa-user-plus"></i></span>
            <span wire:loading wire:target="register"><i class="fa-solid fa-spinner fa-spin"></i></span>
            Buat Akun
        </x-primary-button>
    </form>

    <p class="text-center" style="font-size:13px;color:var(--sub);margin-top:20px">
        Sudah memiliki akun?
        <a class="link" href="{{ route('login') }}" wire:navigate>Masuk di sini</a>
    </p>
</div>
