<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">

@php
    // Nama & deskripsi aplikasi diatur Super Admin di Pengaturan; dipakai juga untuk pratinjau saat tautan dibagikan.
    $appName = config('app.name', 'SIMHIT');
    $pageTitle = (isset($title) && $title !== '' ? $title.' — ' : '').$appName;
    $metaDescription = Str::limit(trim((string) ($description ?? \App\Models\Setting::get('app_description'))), 300);
    $shareImage = \App\Models\Setting::get('logo_path') !== '' ? route('settings.logo') : null;
@endphp
<title>{{ $pageTitle }}</title>
@if ($metaDescription !== '')
    <meta name="description" content="{{ $metaDescription }}">
@endif
<meta name="application-name" content="{{ $appName }}">
<meta name="theme-color" content="#4f6ef7">
<meta property="og:type" content="website">
<meta property="og:locale" content="id_ID">
<meta property="og:site_name" content="{{ $appName }}">
<meta property="og:title" content="{{ $pageTitle }}">
@if ($metaDescription !== '')
    <meta property="og:description" content="{{ $metaDescription }}">
@endif
<meta property="og:url" content="{{ url()->current() }}">
@if ($shareImage)
    <meta property="og:image" content="{{ $shareImage }}">
    <meta property="og:image:alt" content="Logo {{ $appName }}">
@endif
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="{{ $pageTitle }}">
@if ($metaDescription !== '')
    <meta name="twitter:description" content="{{ $metaDescription }}">
@endif
@if ($shareImage)
    <meta name="twitter:image" content="{{ $shareImage }}">
@endif

<!-- Fonts & Icons -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<!--
    Tema & warna aksen disimpan di localStorage dan diterapkan sebelum halaman
    dirender agar tidak berkedip. Default: mode terang, aksen Biru (biru-ungu).
    Palet sama dengan public/references/template.html.
-->
<script data-navigate-once>
    window.simhit = window.simhit || (function () {
        const accents = [
            {id: 'amber', label: 'Amber', ac: '#f59e0b', ac2: '#ef4444', rgb: '245,158,11'},
            {id: 'emerald', label: 'Hijau', ac: '#10b981', ac2: '#06b6d4', rgb: '16,185,129'},
            {id: 'blue', label: 'Biru', ac: '#4f6ef7', ac2: '#7c3aed', rgb: '79,110,247'},
            {id: 'violet', label: 'Ungu', ac: '#8b5cf6', ac2: '#ec4899', rgb: '139,92,246'},
            {id: 'rose', label: 'Merah', ac: '#f43f5e', ac2: '#f97316', rgb: '244,63,94'},
            {id: 'cyan', label: 'Cyan', ac: '#06b6d4', ac2: '#3b82f6', rgb: '6,182,212'},
            {id: 'lime', label: 'Lime', ac: '#84cc16', ac2: '#10b981', rgb: '132,204,22'},
            {id: 'pink', label: 'Pink', ac: '#ec4899', ac2: '#8b5cf6', rgb: '236,72,153'},
            {id: 'orange', label: 'Oranye', ac: '#f97316', ac2: '#f59e0b', rgb: '249,115,22'},
            {id: 'sky', label: 'Sky', ac: '#38bdf8', ac2: '#6366f1', rgb: '56,189,248'},
        ];

        const read = (key, fallback) => {
            try { return localStorage.getItem(key) || fallback; } catch (e) { return fallback; }
        };
        const write = (key, value) => {
            try { localStorage.setItem(key, value); } catch (e) {}
        };

        const state = {mode: read('simhit:mode', 'light'), accent: read('simhit:accent', 'blue')};

        // Halaman yang memaksa satu mode (mis. login/register selalu terang) memberi
        // atribut data-force-mode: di <html> untuk muat awal, di <body> setelah wire:navigate.
        function forcedMode() {
            return document.body ? document.body.dataset.forceMode : document.documentElement.dataset.forceMode;
        }

        function apply() {
            const root = document.documentElement;
            root.classList.toggle('dark', (forcedMode() || state.mode) === 'dark');
            const c = accents.find(a => a.id === state.accent) || accents.find(a => a.id === 'blue');
            root.style.setProperty('--ac', c.ac);
            root.style.setProperty('--ac2', c.ac2);
            root.style.setProperty('--ac-rgb', c.rgb);
            root.style.setProperty('--ac-lt', `rgba(${c.rgb},.14)`);
            root.style.setProperty('--ac-lt2', `rgba(${c.rgb},.08)`);
        }

        function toast(type, message) {
            const container = document.getElementById('toast-container');
            if (!container) return;
            const icons = {success: 'fa-circle-check', error: 'fa-circle-xmark', info: 'fa-circle-info'};
            const el = document.createElement('div');
            el.className = `toast ${type}`;
            el.innerHTML = `<i class="fa-solid ${icons[type] || icons.info} ti" style="font-size:16px;flex-shrink:0"></i><span></span>`;
            el.querySelector('span').textContent = message;
            container.appendChild(el);
            setTimeout(() => el.style.opacity = '0', 2700);
            setTimeout(() => el.remove(), 3000);
        }

        apply();
        document.addEventListener('livewire:navigated', apply);
        window.addEventListener('toast', e => toast(e.detail.type || 'info', e.detail.message || ''));

        return {
            accents,
            state,
            toast,
            setMode(mode) { state.mode = mode; write('simhit:mode', mode); apply(); },
            toggleMode() { this.setMode(state.mode === 'light' ? 'dark' : 'light'); },
            setAccent(id) { state.accent = id; write('simhit:accent', id); apply(); },
        };
    })();
</script>

@vite(['resources/css/app.css', 'resources/js/app.js'])
