<?php

use App\Enums\ResearchRecordSource;
use App\Enums\ResearchRecordType;
use App\Models\ResearcherProfile;
use App\Models\User;
use App\Support\Audit;
use App\Support\Research\OpenAlexClient;
use App\Support\Research\OrcidClient;
use App\Support\Research\ResearchImporter;
use App\Support\Research\ResearchSyncException;
use App\Support\Research\ScholarFileParser;
use App\Support\Research\SisterClient;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/**
 * Sinkronisasi mandiri oleh dosen: ORCID/OpenAlex, berkas ekspor Google Scholar, dan SISTER.
 * Hasil tarikan ditampilkan sebagai pratinjau; dosen memilih item yang benar miliknya sebelum disimpan.
 */
new class extends Component
{
    use WithFileUploads;

    private const ATTEMPTS_PER_10_MINUTES = 5;

    /**
     * Kandidat hasil tarikan (dikunci agar tidak dapat diubah dari browser).
     *
     * @var list<array<string, mixed>>
     */
    #[Locked]
    public array $candidates = [];

    #[Locked]
    public string $previewSource = '';

    #[Locked]
    public ?string $previewNote = null;

    /**
     * Indeks kandidat yang dicentang.
     *
     * @var list<string>
     */
    public array $selected = [];

    public bool $showPreview = false;

    public mixed $scholarFile = null;

    private function user(): User
    {
        return Auth::user();
    }

    private function profile(): ResearcherProfile
    {
        return $this->user()->researcherProfile()->firstOrCreate([]);
    }

    #[On('research-updated')]
    public function refreshSources(): void {}

    private function throttled(string $source): bool
    {
        $key = "research-sync:{$source}:{$this->user()->id}";

        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS_PER_10_MINUTES)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            $this->dispatch('toast', type: 'error', message: "Sinkronisasi terlalu sering. Coba lagi dalam {$minutes} menit.");

            return true;
        }

        RateLimiter::hit($key, 600);

        return false;
    }

    public function syncOrcid(OpenAlexClient $openAlex, OrcidClient $orcidClient): void
    {
        abort_unless($this->user()->is_active, 403);
        $profile = $this->profile();

        if (! $profile->orcid) {
            $this->dispatch('toast', type: 'error', message: 'Isi ORCID di Identitas Peneliti terlebih dahulu.');

            return;
        }
        if ($this->throttled('orcid')) {
            return;
        }

        $lists = [];
        $errors = [];
        foreach ([[ResearchRecordSource::OpenAlex, fn () => $openAlex->worksByOrcid($profile->orcid)], [ResearchRecordSource::Orcid, fn () => $orcidClient->works($profile->orcid)]] as [$source, $fetch]) {
            try {
                $lists[] = $fetch();
                $profile->markSynced($source);
            } catch (ResearchSyncException $exception) {
                $errors[] = $exception->getMessage();
            }
        }

        if ($lists === []) {
            $this->dispatch('toast', type: 'error', message: implode(' ', $errors));

            return;
        }

        $candidates = ResearchImporter::merge(...$lists);
        $updatedCitations = ResearchImporter::refreshCitations($this->user(), $candidates);
        Audit::log('research.synced', $profile, 'Sinkronisasi ORCID & OpenAlex ('.count($candidates).' karya ditemukan)', ['sumber' => 'orcid,openalex', 'ditemukan' => count($candidates), 'sitasi_diperbarui' => $updatedCitations]);

        $this->openPreview('ORCID & OpenAlex', $candidates, implode(' ', array_filter([
            $errors !== [] ? 'Sebagian sumber gagal: '.implode(' ', $errors) : null,
            $updatedCitations > 0 ? "Jumlah sitasi {$updatedCitations} rekam yang sudah ada diperbarui." : null,
        ])) ?: null);
    }

    public function updatedScholarFile(ScholarFileParser $parser): void
    {
        $this->validate([
            'scholarFile' => ['required', 'file', 'extensions:html,htm,bib,csv,txt', 'max:5120'],
        ], [
            'scholarFile.extensions' => 'Unggah halaman profil Google Scholar (.html), BibTeX (.bib), atau CSV.',
        ], ['scholarFile' => 'berkas Google Scholar']);

        $candidates = $parser->parse((string) file_get_contents($this->scholarFile->getRealPath()));
        $this->scholarFile = null;

        if ($candidates === []) {
            $this->addError('scholarFile', 'Tidak ada publikasi yang terbaca dari berkas ini.');

            return;
        }

        $this->profile()->markSynced(ResearchRecordSource::Scholar);
        $citations = ResearchImporter::refreshUnverifiedCitations($this->user(), $candidates);
        Audit::log('research.synced', $this->profile(), 'Impor berkas Google Scholar ('.count($candidates).' karya terbaca)', ['sumber' => 'scholar', 'ditemukan' => count($candidates), 'sitasi_diperbarui' => $citations['updated']]);

        if ($citations['updated'] > 0) {
            $this->dispatch('research-updated');
        }

        $this->openPreview('Google Scholar', $candidates, implode(' ', array_filter([
            count($candidates) >= ScholarFileParser::MAX_ENTRIES ? 'Hanya '.ScholarFileParser::MAX_ENTRIES.' entri pertama yang dibaca.' : null,
            collect($candidates)->every(fn (array $candidate) => $candidate['citations'] === null)
                ? 'Berkas ini tidak memuat jumlah sitasi, karena ekspor BibTeX/CSV Google Scholar memang tidak menyertakannya. Agar sitasi terbaca, simpan halaman profil Scholar Anda (Ctrl+S) lalu unggah berkas .html-nya.'
                : null,
            $citations['updated'] > 0 ? "Jumlah sitasi {$citations['updated']} rekam yang sudah ada diperbarui." : null,
            $citations['locked'] > 0 ? "Sitasi {$citations['locked']} rekam terverifikasi berbeda dan tidak diubah; hubungi LPPM bila perlu diperbarui." : null,
        ])) ?: null);
    }

    public function syncSister(SisterClient $sister): void
    {
        abort_unless($this->user()->is_active, 403);

        if (! SisterClient::isConfigured()) {
            $this->dispatch('toast', type: 'error', message: 'Koneksi SISTER belum dikonfigurasi oleh LPPM.');

            return;
        }
        if (blank($this->user()->nidn)) {
            $this->dispatch('toast', type: 'error', message: 'Isi NIDN/NIDK di Profil Saya terlebih dahulu.');

            return;
        }
        if ($this->throttled('sister')) {
            return;
        }

        try {
            $candidates = $sister->records($this->user()->nidn);
        } catch (ResearchSyncException $exception) {
            $this->dispatch('toast', type: 'error', message: $exception->getMessage());

            return;
        }

        $this->profile()->markSynced(ResearchRecordSource::Sister);
        Audit::log('research.synced', $this->profile(), 'Sinkronisasi SISTER ('.count($candidates).' data ditemukan)', ['sumber' => 'sister', 'ditemukan' => count($candidates)]);

        $this->openPreview('SISTER', $candidates, 'Data SISTER sudah divalidasi PDDikti dan langsung berlabel terverifikasi.');
    }

    /**
     * @param  list<array<string, mixed>>  $candidates
     */
    private function openPreview(string $source, array $candidates, ?string $note): void
    {
        if ($candidates === []) {
            $this->dispatch('toast', type: 'info', message: "Tidak ada data yang ditemukan di {$source}.");

            return;
        }

        $this->candidates = array_values(ResearchImporter::annotate($this->user(), $candidates));
        $this->selected = collect($this->candidates)->reject(fn (array $candidate) => $candidate['duplicate'])->keys()->map(fn (int $index) => (string) $index)->values()->all();
        $this->previewSource = $source;
        $this->previewNote = $note;
        $this->showPreview = true;
    }

    public function selectAll(bool $all = true): void
    {
        $this->selected = $all
            ? collect($this->candidates)->reject(fn (array $candidate) => $candidate['duplicate'])->keys()->map(fn (int $index) => (string) $index)->values()->all()
            : [];
    }

    public function claim(): void
    {
        abort_unless($this->user()->is_active, 403);

        $chosen = collect($this->selected)
            ->map(fn ($index) => (int) $index)
            ->unique()
            ->map(fn (int $index) => $this->candidates[$index] ?? null)
            ->filter(fn ($candidate) => $candidate && ! $candidate['duplicate'])
            ->values()
            ->all();

        if ($chosen === []) {
            $this->dispatch('toast', type: 'error', message: 'Pilih minimal satu data untuk disimpan.');

            return;
        }

        $created = ResearchImporter::claim($this->user(), $chosen);
        Audit::log('research.imported', $this->profile(), "Menyimpan {$created} rekam riset dari {$this->previewSource}", ['sumber' => $this->previewSource, 'jumlah' => $created]);

        $this->closePreview();
        $this->dispatch('research-updated');
        $this->dispatch('toast', type: 'success', message: "{$created} rekam riset ditambahkan ke profil Anda.");
    }

    public function closePreview(): void
    {
        $this->reset('candidates', 'selected', 'previewSource', 'previewNote', 'showPreview');
    }

    public function with(): array
    {
        $profile = $this->profile();

        return [
            'profile' => $profile,
            'sisterConfigured' => SisterClient::isConfigured(),
            'hasNidn' => filled($this->user()->nidn),
            'newCount' => collect($this->candidates)->reject(fn (array $candidate) => $candidate['duplicate'])->count(),
        ];
    }
}; ?>

<div class="card animate-fadeUp d1">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-arrows-rotate a-text"></i>Sinkronisasi Data</div>
    </div>
    <div class="card-body" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">
        {{-- ORCID & OpenAlex --}}
        <div style="border:1px solid var(--border);border-radius:14px;padding:14px;display:flex;flex-direction:column;gap:8px">
            <div style="font-size:14px;font-weight:700"><i class="fa-brands fa-orcid" style="color:#a6ce39"></i> ORCID & OpenAlex</div>
            <div style="font-size:12px;color:var(--sub);flex:1">Publikasi ber-DOI, jurnal, dan jumlah sitasi berdasarkan ORCID Anda.</div>
            @if ($at = $profile->syncedAt(App\Enums\ResearchRecordSource::OpenAlex) ?? $profile->syncedAt(App\Enums\ResearchRecordSource::Orcid))
                <div style="font-size:11px;color:var(--muted)">Terakhir: {{ $at->diffForHumans() }}</div>
            @endif
            <button type="button" class="btn btn-primary" style="padding:7px 14px;font-size:12.5px" wire:click="syncOrcid" wire:loading.attr="disabled" wire:target="syncOrcid" @disabled(! $profile->orcid)>
                <i class="fa-solid fa-arrows-rotate" wire:loading.class="fa-spin" wire:target="syncOrcid"></i>{{ $profile->orcid ? 'Sinkronkan' : 'Isi ORCID dulu' }}
            </button>
        </div>

        {{-- Google Scholar --}}
        <div x-data="{ help: false }" style="border:1px solid var(--border);border-radius:14px;padding:14px;display:flex;flex-direction:column;gap:8px">
            <div style="font-size:14px;font-weight:700"><i class="fa-brands fa-google-scholar" style="color:#4285f4"></i> Google Scholar</div>
            <div style="font-size:12px;color:var(--sub);flex:1">
                Unggah halaman profil Scholar agar publikasi dan jumlah sitasinya terbaca.
                <button type="button" class="link" style="background:none;border:0;padding:0;font-size:12px" @click="help = ! help">Caranya?</button>
            </div>
            <ol x-show="help" x-cloak style="font-size:12px;color:var(--sub);padding-left:18px;list-style:decimal;margin:0">
                <li>Buka profil Google Scholar Anda{!! $profile->scholarUrl() ? ' (<a href="'.e($profile->scholarUrl()).'" target="_blank" rel="noopener" class="link">buka</a>)' : '' !!}.</li>
                <li>Di bawah daftar artikel, klik <strong>Tampilkan lainnya</strong> sampai semua artikel muncul.</li>
                <li>Tekan <strong>Ctrl+S</strong>, pilih jenis <strong>Halaman web, lengkap</strong>, lalu simpan.</li>
                <li>Unggah berkas <strong>.html</strong> tersebut di sini.</li>
            </ol>
            <div x-show="help" x-cloak style="font-size:11.5px;color:var(--muted)">Ekspor BibTeX/CSV juga diterima, tetapi Google Scholar tidak menyertakan sitasi di dalamnya.</div>
            @if ($at = $profile->syncedAt(App\Enums\ResearchRecordSource::Scholar))
                <div style="font-size:11px;color:var(--muted)">Terakhir: {{ $at->diffForHumans() }}</div>
            @endif
            <label class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px;cursor:pointer;justify-content:center">
                <i class="fa-solid fa-upload" wire:loading.remove wire:target="scholarFile"></i>
                <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="scholarFile"></i>Unggah Berkas Scholar
                <input type="file" accept=".html,.htm,.bib,.csv,.txt" wire:model="scholarFile" style="display:none">
            </label>
            @error('scholarFile') <div class="f-error">{{ $message }}</div> @enderror
        </div>

        {{-- SISTER --}}
        <div style="border:1px solid var(--border);border-radius:14px;padding:14px;display:flex;flex-direction:column;gap:8px">
            <div style="font-size:14px;font-weight:700"><i class="fa-solid fa-building-columns a-text"></i> SISTER</div>
            <div style="font-size:12px;color:var(--sub);flex:1">Penelitian, pengabdian, publikasi, dan HKI resmi dari PDDikti berdasarkan NIDN.</div>
            @if (! $sisterConfigured)
                <div style="font-size:11.5px;color:var(--muted)"><i class="fa-solid fa-clock"></i> Menunggu konfigurasi API SISTER oleh LPPM.</div>
            @elseif (! $hasNidn)
                <div style="font-size:11.5px;color:var(--muted)"><i class="fa-solid fa-circle-info"></i> Isi NIDN di <a href="{{ route('profile') }}" wire:navigate class="link">Profil Saya</a>.</div>
            @elseif ($at = $profile->syncedAt(App\Enums\ResearchRecordSource::Sister))
                <div style="font-size:11px;color:var(--muted)">Terakhir: {{ $at->diffForHumans() }}</div>
            @endif
            <button type="button" class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px" wire:click="syncSister" wire:loading.attr="disabled" wire:target="syncSister" @disabled(! $sisterConfigured || ! $hasNidn)>
                <i class="fa-solid fa-cloud-arrow-down" wire:loading.remove wire:target="syncSister"></i>
                <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="syncSister"></i>Tarik dari SISTER
            </button>
        </div>
    </div>
    <div style="padding:10px 16px;font-size:11.5px;color:var(--muted);border-top:1px solid var(--border)">
        <i class="fa-solid fa-shield-halved"></i> Hanya ID peneliti/NIDN yang dikirim ke layanan tersebut. Data yang ditarik selalu ditinjau dulu sebelum masuk profil.
    </div>

    <x-form-modal model="showPreview" :title="'Pratinjau dari '.$previewSource" :subtitle="count($candidates).' data ditemukan · '.$newCount.' baru'" icon="fa-list-check" maxWidth="880px">
        <div class="modal-body" style="display:flex;flex-direction:column;gap:10px">
            @if ($previewNote)
                <div class="alert alert-info"><i class="fa-solid fa-circle-info" style="margin-top:2px"></i><span>{{ $previewNote }}</span></div>
            @endif
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
                <div style="font-size:12.5px;color:var(--sub)">Centang hanya karya yang benar milik Anda. Data yang sudah ada di profil ditandai dan dilewati.</div>
                <div style="display:flex;gap:6px">
                    <button type="button" class="btn btn-secondary" style="padding:5px 10px;font-size:12px" wire:click="selectAll(true)">Pilih semua</button>
                    <button type="button" class="btn btn-secondary" style="padding:5px 10px;font-size:12px" wire:click="selectAll(false)">Kosongkan</button>
                </div>
            </div>
            <div style="display:flex;flex-direction:column;gap:6px">
                @foreach ($candidates as $index => $candidate)
                    <label wire:key="candidate-{{ $index }}" style="display:flex;gap:10px;align-items:flex-start;border:1px solid var(--border);border-radius:10px;padding:9px 11px;{{ $candidate['duplicate'] ? 'opacity:.55' : 'cursor:pointer' }}">
                        <input type="checkbox" class="f-check" value="{{ $index }}" wire:model="selected" style="margin-top:3px" @disabled($candidate['duplicate'])>
                        <span style="min-width:0;flex:1">
                            <span style="display:block;font-size:13px;font-weight:600;overflow-wrap:anywhere">{{ $candidate['title'] }}</span>
                            <span style="display:block;font-size:11.5px;color:var(--muted);overflow-wrap:anywhere">
                                {{ collect([
                                    App\Enums\ResearchRecordType::tryFrom($candidate['type'] ?? '')?->label(),
                                    $candidate['year'] ?? null,
                                    $candidate['venue'] ?? null,
                                    ! empty($candidate['doi']) ? 'DOI '.App\Models\ResearchRecord::normalizeDoi($candidate['doi']) : null,
                                    isset($candidate['citations']) ? $candidate['citations'].' sitasi' : null,
                                ])->filter(fn ($value) => filled($value))->implode(' · ') }}
                            </span>
                        </span>
                        @if ($candidate['duplicate'])
                            <span class="badge badge-gray" style="white-space:nowrap">Sudah ada</span>
                        @endif
                    </label>
                @endforeach
            </div>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn btn-secondary" wire:click="closePreview">Batal</button>
            <button type="button" class="btn btn-primary" wire:click="claim" wire:loading.attr="disabled" wire:target="claim">
                <i class="fa-solid fa-floppy-disk"></i>Simpan <span x-text="$wire.selected.length"></span> Terpilih
            </button>
        </div>
    </x-form-modal>
</div>
