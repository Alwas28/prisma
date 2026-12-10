<?php

use App\Models\Setting;
use App\Support\Audit;
use App\Support\Research\ResearchSyncException;
use App\Support\Research\SisterClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * Pengaturan global (Super Admin): identitas institusi untuk kop dokumen & email,
 * penanda tangan bawaan, notifikasi email, dan hari pengingat tenggat.
 */
new #[Layout('layouts.app', ['header' => 'Pengaturan', 'subtitle' => 'Administrasi Sistem'])] #[Title('Pengaturan')] class extends Component
{
    use WithFileUploads;

    /**
     * @var array<string, string>
     */
    public array $values = [];

    public mixed $logo = null;

    public bool $mailEnabled = true;

    public bool $researchIdsRequired = true;

    public bool $publicPortalEnabled = true;

    /**
     * @var array<string, string>
     */
    public array $integration = [];

    public string $sisterPassword = '';

    private const INTEGRATION = ['openalex_mailto', 'openalex_api_key', 'sister_base_url', 'sister_username', 'sister_id_pengguna'];

    private const EDITABLE = [
        'institution_name', 'lppm_name', 'address', 'contact', 'city',
        'chairman_title', 'chairman_name', 'chairman_nidn', 'reminder_days',
    ];

    public function mount(): void
    {
        $this->authorize('manage-settings');

        foreach (self::EDITABLE as $key) {
            $this->values[$key] = Setting::get($key);
        }
        $this->appName = Setting::get('app_name') ?: (string) config('app.name');
        $this->appDescription = Setting::get('app_description');
        $this->mailEnabled = Setting::enabled('mail_enabled');
        $this->researchIdsRequired = Setting::enabled('research_ids_required');
        $this->publicPortalEnabled = Setting::enabled('public_portal_enabled');
        foreach (self::INTEGRATION as $key) {
            $this->integration[$key] = Setting::get($key);
        }
    }

    /**
     * Integrasi data riset: kewajiban identitas peneliti, OpenAlex, dan kredensial Web Service SISTER.
     */
    public function saveIntegration(): void
    {
        $this->authorize('manage-settings');

        $validated = $this->validate([
            'integration.openalex_mailto' => ['nullable', 'email', 'max:150'],
            'integration.openalex_api_key' => ['nullable', 'string', 'max:200'],
            'integration.sister_base_url' => ['nullable', 'url:https', 'max:255'],
            'integration.sister_username' => ['nullable', 'string', 'max:150'],
            'integration.sister_id_pengguna' => ['nullable', 'string', 'max:100'],
            'sisterPassword' => ['nullable', 'string', 'max:200'],
        ], [], [
            'integration.openalex_mailto' => 'email kontak OpenAlex',
            'integration.openalex_api_key' => 'API key OpenAlex',
            'integration.sister_base_url' => 'alamat API SISTER',
            'integration.sister_username' => 'username SISTER',
            'integration.sister_id_pengguna' => 'ID pengguna SISTER',
            'sisterPassword' => 'kata sandi SISTER',
        ]);

        $values = array_map(fn ($value) => trim((string) $value), $validated['integration']);
        $values['research_ids_required'] = $this->researchIdsRequired ? '1' : '0';
        $values['public_portal_enabled'] = $this->publicPortalEnabled ? '1' : '0';
        if ($this->sisterPassword !== '') {
            $values['sister_password'] = SisterClient::encryptPassword($this->sisterPassword);
        }

        $changed = collect($values)->filter(fn ($value, string $key) => $value !== Setting::get($key))->keys()->all();
        Setting::put($values);
        SisterClient::forgetToken();
        $this->sisterPassword = '';

        if ($changed !== []) {
            Audit::log('system.settings_updated', null, 'Mengubah pengaturan integrasi data riset', ['kunci' => $changed]);
        }

        $this->dispatch('toast', type: 'success', message: 'Pengaturan integrasi tersimpan.');
    }

    public function clearSisterPassword(): void
    {
        $this->authorize('manage-settings');

        Setting::put(['sister_password' => '']);
        SisterClient::forgetToken();
        Audit::log('system.settings_updated', null, 'Menghapus kata sandi SISTER', ['kunci' => ['sister_password']]);
        $this->dispatch('toast', type: 'success', message: 'Kata sandi SISTER dihapus.');
    }

    public function testSister(SisterClient $sister): void
    {
        $this->authorize('manage-settings');

        try {
            $sister->testConnection();
            $this->dispatch('toast', type: 'success', message: 'Koneksi SISTER berhasil.');
        } catch (ResearchSyncException $exception) {
            $this->dispatch('toast', type: 'error', message: $exception->getMessage());
        }
    }

    public string $appName = '';

    public string $appDescription = '';

    /**
     * Nama & deskripsi aplikasi: judul tab browser, pratinjau saat tautan dibagikan, dan nama pengirim email.
     */
    public function saveApplication(): void
    {
        $this->authorize('manage-settings');

        $validated = $this->validate([
            'appName' => ['required', 'string', 'min:3', 'max:60'],
            'appDescription' => ['required', 'string', 'min:20', 'max:300'],
        ], [], [
            'appName' => 'nama aplikasi',
            'appDescription' => 'deskripsi aplikasi',
        ]);

        $values = [
            'app_name' => trim(preg_replace('/\s+/u', ' ', $validated['appName'])),
            'app_description' => trim(preg_replace('/\s+/u', ' ', $validated['appDescription'])),
        ];
        $changed = collect($values)->filter(fn ($value, string $key) => $value !== Setting::get($key))->keys()->all();
        Setting::put($values);
        [$this->appName, $this->appDescription] = [$values['app_name'], $values['app_description']];

        if ($changed !== []) {
            Audit::log('system.settings_updated', null, 'Mengubah identitas aplikasi', ['kunci' => $changed, 'nama' => $values['app_name']]);
        }

        $this->dispatch('toast', type: 'success', message: 'Identitas aplikasi tersimpan. Muat ulang halaman untuk melihat nama baru.');
    }

    public function save(): void
    {
        $this->authorize('manage-settings');

        $validated = $this->validate([
            'values.institution_name' => ['required', 'string', 'max:150'],
            'values.lppm_name' => ['required', 'string', 'max:150'],
            'values.address' => ['nullable', 'string', 'max:255'],
            'values.contact' => ['nullable', 'string', 'max:150'],
            'values.city' => ['required', 'string', 'max:60'],
            'values.chairman_title' => ['required', 'string', 'max:80'],
            'values.chairman_name' => ['nullable', 'string', 'max:120'],
            'values.chairman_nidn' => ['nullable', 'string', 'max:20'],
            'values.reminder_days' => ['required', 'regex:/^\s*\d{1,2}(\s*,\s*\d{1,2})*\s*$/'],
        ], [
            'values.reminder_days.regex' => 'Isi angka hari dipisah koma, mis. 3,1.',
        ], [
            'values.institution_name' => 'nama institusi',
            'values.lppm_name' => 'nama lembaga',
            'values.address' => 'alamat',
            'values.contact' => 'kontak',
            'values.city' => 'kota',
            'values.chairman_title' => 'jabatan penanda tangan',
            'values.chairman_name' => 'nama penanda tangan',
            'values.chairman_nidn' => 'NIDN penanda tangan',
            'values.reminder_days' => 'hari pengingat',
        ])['values'];

        $validated['reminder_days'] = implode(',', array_map(
            fn (string $day) => (string) (int) trim($day),
            explode(',', $validated['reminder_days']),
        ));

        $validated['mail_enabled'] = $this->mailEnabled ? '1' : '0';

        $changed = collect($validated)->filter(fn ($value, string $key) => (string) $value !== Setting::get($key))->keys()->all();
        Setting::put($validated);
        $this->values = array_merge($this->values, array_diff_key(array_map('strval', $validated), ['mail_enabled' => true]));

        if ($changed !== []) {
            Audit::log('system.settings_updated', null, 'Mengubah pengaturan sistem', ['kunci' => $changed]);
        }

        $this->dispatch('toast', type: 'success', message: 'Pengaturan tersimpan.');
    }

    public function updatedLogo(): void
    {
        $this->authorize('manage-settings');
        $this->validate(['logo' => ['image', 'mimes:png,jpg,jpeg,webp', 'max:1024']], [], ['logo' => 'logo']);

        $old = Setting::get('logo_path');
        $path = $this->logo->storeAs('settings', 'logo-'.Str::random(10).'.'.strtolower($this->logo->getClientOriginalExtension() ?: 'png'), 'local');
        Setting::put(['logo_path' => $path]);

        if ($old !== '') {
            Storage::disk('local')->delete($old);
        }

        $this->logo = null;
        Audit::log('system.settings_updated', null, 'Mengganti logo institusi');
        $this->dispatch('toast', type: 'success', message: 'Logo diperbarui.');
    }

    public function removeLogo(): void
    {
        $this->authorize('manage-settings');

        $old = Setting::get('logo_path');
        if ($old !== '') {
            Storage::disk('local')->delete($old);
        }
        Setting::put(['logo_path' => '']);
        Audit::log('system.settings_updated', null, 'Menghapus logo institusi');
        $this->dispatch('toast', type: 'success', message: 'Logo dihapus.');
    }

    public function with(): array
    {
        $logoPath = Setting::get('logo_path');

        return [
            'hasSisterPassword' => Setting::get('sister_password') !== '',
            'sisterConfigured' => SisterClient::isConfigured(),
            'hasLogo' => $logoPath !== '' && Storage::disk('local')->exists($logoPath),
            'logoVersion' => md5($logoPath),
            'system' => [
                'Alamat aplikasi' => config('app.url'),
                'Pengirim email' => config('mail.from.address').' ('.config('mail.default').')',
                'Antrean' => config('queue.default'),
                'Email menunggu dikirim' => (string) rescue(fn () => DB::table('jobs')->count(), '—', false),
                'Job gagal' => (string) rescue(fn () => DB::table('failed_jobs')->count(), '—', false),
                'Versi Laravel / PHP' => app()->version().' / '.PHP_VERSION,
            ],
        ];
    }
}; ?>

<div class="flex flex-col gap-5" style="max-width:900px">
    <form wire:submit="saveApplication" class="card animate-fadeUp">
        <div class="card-header"><div class="card-title"><i class="fa-solid fa-window-maximize a-text"></i>Identitas Aplikasi</div></div>
        <div class="card-body" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:18px;align-items:start">
            <div style="display:flex;flex-direction:column;gap:14px">
                <div>
                    <label class="f-label" for="setting-app-name">Nama Aplikasi</label>
                    <input id="setting-app-name" type="text" class="f-input @error('appName') is-invalid @enderror" wire:model.live.debounce.300ms="appName" maxlength="60" style="width:100%" placeholder="mis. SIMHIT UM Kendari">
                    <div class="f-hint">Tampil di judul tab browser, saat tautan dibagikan (WhatsApp, Facebook, X, Telegram), dan sebagai nama pengirim email.</div>
                    @error('appName') <div class="f-error">{{ $message }}</div> @enderror
                </div>
                <div x-data="{ length: @js(mb_strlen($appDescription)) }">
                    <label class="f-label" for="setting-app-description">Deskripsi Aplikasi</label>
                    <textarea id="setting-app-description" rows="4" class="f-input @error('appDescription') is-invalid @enderror" wire:model.live.debounce.300ms="appDescription" maxlength="300" style="width:100%;resize:vertical"
                        x-on:input="length = $event.target.value.length"></textarea>
                    <div class="f-hint" style="display:flex;justify-content:space-between;gap:8px">
                        <span>Meta deskripsi untuk mesin pencari dan pratinjau tautan. Ideal 120–160 karakter.</span>
                        <span x-text="`${length}/300`" :style="length > 160 ? 'color:#d97706' : ''"></span>
                    </div>
                    @error('appDescription') <div class="f-error">{{ $message }}</div> @enderror
                </div>
            </div>

            <div>
                <div class="f-label">Pratinjau saat tautan dibagikan</div>
                <div style="border:1px solid var(--border);border-radius:14px;overflow:hidden;background:var(--surface2)">
                    <div style="display:flex;gap:12px;padding:12px;align-items:flex-start">
                        <div style="width:64px;height:64px;border-radius:10px;flex-shrink:0;display:grid;place-items:center;background:var(--surface);border:1px solid var(--border);overflow:hidden">
                            @if ($hasLogo)
                                <img src="{{ route('settings.logo', ['v' => $logoVersion]) }}" alt="" style="max-width:100%;max-height:100%;object-fit:contain">
                            @else
                                <x-application-logo :size="40" />
                            @endif
                        </div>
                        <div class="min-w-0">
                            <div style="font-size:11px;color:var(--muted);text-transform:uppercase;letter-spacing:.3px">{{ parse_url(config('app.url'), PHP_URL_HOST) ?: 'domain-anda' }}</div>
                            <div style="font-size:14px;font-weight:700;margin-top:2px;overflow-wrap:anywhere">{{ $appName !== '' ? $appName : 'Nama aplikasi' }}</div>
                            <div style="font-size:12.5px;color:var(--sub);margin-top:3px;line-height:1.5;overflow-wrap:anywhere">{{ Str::limit($appDescription !== '' ? $appDescription : 'Deskripsi aplikasi', 160) }}</div>
                        </div>
                    </div>
                </div>
                <div class="f-hint">
                    Gambar pratinjau memakai <strong>Logo Institusi</strong> di bawah. Aplikasi chat menyimpan pratinjau lama beberapa waktu, jadi perubahan bisa baru terlihat kemudian.
                </div>
            </div>
        </div>
        <div style="padding:12px 16px;border-top:1px solid var(--border);display:flex;justify-content:flex-end">
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveApplication">
                <i class="fa-solid fa-floppy-disk"></i>Simpan Identitas Aplikasi
            </button>
        </div>
    </form>

    <form wire:submit="save" class="flex flex-col gap-5">
        <div class="card animate-fadeUp">
            <div class="card-header"><div class="card-title"><i class="fa-solid fa-building-columns a-text"></i>Identitas Institusi</div></div>
            <div class="card-body" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px">
                @foreach ([
                    ['institution_name', 'Nama Institusi', 'Muncul di kop dokumen cetak dan email.'],
                    ['lppm_name', 'Nama Lembaga', 'Mis. Lembaga Penelitian dan Pengabdian kepada Masyarakat (LPPM).'],
                    ['address', 'Alamat', null],
                    ['contact', 'Kontak (telepon/email)', 'Ditampilkan di bawah alamat pada kop.'],
                    ['city', 'Kota Penandatanganan', 'Mis. "Kendari, 12 Desember 2026".'],
                ] as [$key, $label, $hint])
                    <div>
                        <label class="f-label" for="setting-{{ $key }}">{{ $label }}</label>
                        <input id="setting-{{ $key }}" type="text" class="f-input @error('values.'.$key) is-invalid @enderror" wire:model="values.{{ $key }}" style="width:100%">
                        @if ($hint) <div class="f-hint">{{ $hint }}</div> @endif
                        @error('values.'.$key) <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                @endforeach
            </div>
        </div>

        <div class="card animate-fadeUp d1">
            <div class="card-header"><div class="card-title"><i class="fa-solid fa-signature a-text"></i>Penanda Tangan Bawaan</div></div>
            <div class="card-body">
                <p style="font-size:12.5px;color:var(--sub);margin-bottom:12px">
                    Dipakai pada Berita Acara Penetapan & Lampiran SK bila proposal belum ditetapkan oleh akun pimpinan.
                </p>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px">
                    @foreach ([['chairman_title', 'Jabatan'], ['chairman_name', 'Nama Lengkap & Gelar'], ['chairman_nidn', 'NIDN']] as [$key, $label])
                        <div>
                            <label class="f-label" for="setting-{{ $key }}">{{ $label }}</label>
                            <input id="setting-{{ $key }}" type="text" class="f-input @error('values.'.$key) is-invalid @enderror" wire:model="values.{{ $key }}" style="width:100%">
                            @error('values.'.$key) <div class="f-error">{{ $message }}</div> @enderror
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="card animate-fadeUp d1">
            <div class="card-header"><div class="card-title"><i class="fa-solid fa-bell a-text"></i>Notifikasi</div></div>
            <div class="card-body" style="display:flex;flex-direction:column;gap:14px">
                <label class="switch">
                    <span>
                        <span style="display:block;font-size:13px;font-weight:600">Kirim notifikasi lewat email</span>
                        <span style="display:block;font-size:11.5px;color:var(--muted)">Bila dimatikan, notifikasi hanya tampil di lonceng aplikasi untuk semua pengguna.</span>
                    </span>
                    <input type="checkbox" wire:model="mailEnabled">
                    <span class="switch-track"></span>
                </label>
                <div style="max-width:320px">
                    <label class="f-label" for="setting-reminder_days">Hari Pengingat Tenggat</label>
                    <input id="setting-reminder_days" type="text" class="f-input @error('values.reminder_days') is-invalid @enderror" wire:model="values.reminder_days" style="width:100%" placeholder="3,1">
                    <div class="f-hint">Pengingat dikirim sekian hari sebelum tahap berakhir (0 = hari terakhir).</div>
                    @error('values.reminder_days') <div class="f-error">{{ $message }}</div> @enderror
                </div>
            </div>
        </div>

        <div class="animate-fadeUp d2" style="display:flex;justify-content:flex-end">
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">
                <i class="fa-solid fa-floppy-disk"></i>Simpan Pengaturan
            </button>
        </div>
    </form>

    <form wire:submit="saveIntegration" class="card animate-fadeUp d2">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-plug a-text"></i>Integrasi Data Riset</div>
            <span @class(['badge', 'badge-green' => $sisterConfigured, 'badge-gray' => ! $sisterConfigured])>SISTER {{ $sisterConfigured ? 'terkonfigurasi' : 'belum dikonfigurasi' }}</span>
        </div>
        <div class="card-body" style="display:flex;flex-direction:column;gap:16px">
            <label class="switch">
                <span>
                    <span style="display:block;font-size:13px;font-weight:600">Wajibkan identitas peneliti sebelum mengajukan proposal</span>
                    <span style="display:block;font-size:11.5px;color:var(--muted)">Ketua pengusul harus mengisi ORCID, ID SINTA, Scopus Author ID (atau "belum memiliki"), dan Google Scholar di Profil Riset.</span>
                </span>
                <input type="checkbox" wire:model="researchIdsRequired">
                <span class="switch-track"></span>
            </label>

            <label class="switch">
                <span>
                    <span style="display:block;font-size:13px;font-weight:600">Buka Portal Riset untuk publik</span>
                    <span style="display:block;font-size:11.5px;color:var(--muted)">Beranda, Direktori Riset, dan profil publik dosen dapat dilihat tanpa login. NIDN, email, nominal dana, dan berkas bukti tidak pernah ditampilkan. Bila dimatikan, portal hanya untuk pengguna yang login.</span>
                </span>
                <input type="checkbox" wire:model="publicPortalEnabled">
                <span class="switch-track"></span>
            </label>

            <div>
                <div style="font-size:13px;font-weight:600;margin-bottom:8px">OpenAlex (opsional)</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">
                    <div>
                        <label class="f-label" for="integration-mailto">Email Kontak Lembaga</label>
                        <input id="integration-mailto" type="email" class="f-input @error('integration.openalex_mailto') is-invalid @enderror" wire:model="integration.openalex_mailto" style="width:100%" placeholder="lppm@kampus.ac.id">
                        <div class="f-hint">Dikirim ke OpenAlex agar masuk antrean prioritas. Gunakan email lembaga, bukan email pribadi.</div>
                        @error('integration.openalex_mailto') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="f-label" for="integration-openalex-key">API Key OpenAlex</label>
                        <input id="integration-openalex-key" type="text" class="f-input @error('integration.openalex_api_key') is-invalid @enderror" wire:model="integration.openalex_api_key" style="width:100%" autocomplete="off">
                        <div class="f-hint">Kosongkan bila tidak punya; dipakai bila OpenAlex membatasi akses tanpa kunci.</div>
                        @error('integration.openalex_api_key') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>

            <div>
                <div style="font-size:13px;font-weight:600;margin-bottom:2px">Web Service SISTER</div>
                <div class="f-hint" style="margin-bottom:8px">Kredensial dari admin SISTER kampus. Kata sandi disimpan terenkripsi dan tidak pernah ditampilkan kembali.</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
                    <div style="grid-column:1/-1">
                        <label class="f-label" for="integration-sister-url">Alamat API</label>
                        <input id="integration-sister-url" type="url" class="f-input @error('integration.sister_base_url') is-invalid @enderror" wire:model="integration.sister_base_url" style="width:100%" placeholder="{{ \App\Support\Research\SisterClient::DEFAULT_BASE_URL }}">
                        <div class="f-hint">Kosongkan untuk memakai alamat bawaan.</div>
                        @error('integration.sister_base_url') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="f-label" for="integration-sister-user">Username</label>
                        <input id="integration-sister-user" type="text" class="f-input @error('integration.sister_username') is-invalid @enderror" wire:model="integration.sister_username" style="width:100%" autocomplete="off">
                        @error('integration.sister_username') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="f-label" for="integration-sister-password">Kata Sandi</label>
                        <input id="integration-sister-password" type="password" class="f-input @error('sisterPassword') is-invalid @enderror" wire:model="sisterPassword" style="width:100%" autocomplete="new-password" placeholder="{{ $hasSisterPassword ? 'Tersimpan, isi untuk mengganti' : '' }}">
                        @if ($hasSisterPassword)
                            <button type="button" class="link" style="background:none;border:0;padding:0;font-size:11.5px" wire:click="clearSisterPassword" wire:confirm="Hapus kata sandi SISTER yang tersimpan?">Hapus kata sandi tersimpan</button>
                        @endif
                        @error('sisterPassword') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="f-label" for="integration-sister-id">ID Pengguna</label>
                        <input id="integration-sister-id" type="text" class="f-input @error('integration.sister_id_pengguna') is-invalid @enderror" wire:model="integration.sister_id_pengguna" style="width:100%" autocomplete="off">
                        @error('integration.sister_id_pengguna') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>
        </div>
        <div style="padding:12px 16px;border-top:1px solid var(--border);display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap">
            <button type="button" class="btn btn-secondary" wire:click="testSister" wire:loading.attr="disabled" wire:target="testSister" @disabled(! $sisterConfigured)>
                <i class="fa-solid fa-plug-circle-check"></i>Uji Koneksi SISTER
            </button>
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveIntegration">
                <i class="fa-solid fa-floppy-disk"></i>Simpan Integrasi
            </button>
        </div>
    </form>

    <div class="card animate-fadeUp d2">
        <div class="card-header"><div class="card-title"><i class="fa-solid fa-image a-text"></i>Logo Institusi</div></div>
        <div class="card-body" style="display:flex;gap:18px;align-items:center;flex-wrap:wrap">
            <div style="width:88px;height:88px;border-radius:14px;border:1px dashed var(--border);display:grid;place-items:center;background:var(--surface2);overflow:hidden">
                @if ($hasLogo)
                    <img src="{{ route('settings.logo', ['v' => $logoVersion]) }}" alt="Logo institusi" style="max-width:100%;max-height:100%;object-fit:contain">
                @else
                    <i class="fa-regular fa-image" style="font-size:24px;color:var(--muted)"></i>
                @endif
            </div>
            <div style="display:flex;flex-direction:column;gap:8px">
                <div style="font-size:12.5px;color:var(--sub)">PNG/JPG/WEBP, maks. 1 MB. Dipakai pada kop Berita Acara & Lampiran SK.</div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <label class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px;cursor:pointer">
                        <i class="fa-solid fa-upload"></i>{{ $hasLogo ? 'Ganti Logo' : 'Unggah Logo' }}
                        <input type="file" accept="image/png,image/jpeg,image/webp" wire:model="logo" style="display:none">
                    </label>
                    @if ($hasLogo)
                        <button type="button" class="btn btn-danger" style="padding:7px 14px;font-size:12.5px" wire:click="removeLogo" wire:confirm="Hapus logo institusi?">
                            <i class="fa-solid fa-trash-can"></i>Hapus
                        </button>
                    @endif
                    <span wire:loading wire:target="logo" class="a-text" style="font-size:13px"><i class="fa-solid fa-spinner fa-spin"></i></span>
                </div>
                @error('logo') <div class="f-error">{{ $message }}</div> @enderror
            </div>
        </div>
    </div>

    <div class="card animate-fadeUp d3">
        <div class="card-header"><div class="card-title"><i class="fa-solid fa-server a-text"></i>Informasi Sistem</div></div>
        <div class="card-body" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px">
            @foreach ($system as $label => $value)
                <div>
                    <div style="font-size:11.5px;color:var(--muted)">{{ $label }}</div>
                    <div style="font-size:13px;font-weight:600;overflow-wrap:anywhere">{{ $value }}</div>
                </div>
            @endforeach
        </div>
        <div style="padding:10px 16px;font-size:11.5px;color:var(--muted);border-top:1px solid var(--border)">
            Server email, antrean, dan alamat aplikasi diatur di berkas <code>.env</code> server.
        </div>
    </div>
</div>
