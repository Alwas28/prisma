@props(['user'])

{{-- Foto profil pengguna, atau inisial nama bila belum ada foto. Ukuran & bentuk mengikuti class/style yang diberikan. --}}
@if ($user->photoUrl())
    <img src="{{ $user->photoUrl() }}" alt="" loading="lazy" {{ $attributes->merge(['style' => 'object-fit:cover;padding:0']) }}>
@else
    <div {{ $attributes }}>{{ $user->initials() }}</div>
@endif
