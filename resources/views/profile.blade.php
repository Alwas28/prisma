<x-app-layout>
    <x-slot name="header">Profil Saya</x-slot>
    <x-slot name="subtitle">Pengaturan akun</x-slot>

    <div class="grid gap-5 animate-fadeUp" style="max-width:760px">
        <div class="card card-body" style="padding:24px">
            <livewire:profile.photo />
        </div>

        <div class="card card-body" style="padding:24px">
            <livewire:profile.update-profile-information-form />
        </div>

        <div class="card card-body" style="padding:24px">
            <livewire:profile.notification-preferences />
        </div>

        <div class="card card-body" style="padding:24px">
            <livewire:profile.update-password-form />
        </div>

        <div class="card card-body" style="padding:24px">
            <livewire:profile.delete-user-form />
        </div>
    </div>
</x-app-layout>
