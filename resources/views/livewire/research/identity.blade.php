<?php

use App\Models\ResearcherProfile;
use App\Models\Setting;
use App\Support\Audit;
use App\Support\Research\Expertise;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;

/**
 * Kartu identitas peneliti milik dosen yang sedang masuk: ORCID, SINTA, Scopus, Google Scholar,
 * serta metrik SINTA/h-index yang diisi sendiri.
 */
new class extends Component
{
    public bool $showForm = false;

    public string $functional_position = '';

    public string $field_of_study = '';

    public string $expertise = '';

    public string $bio = '';

    public bool $show_in_portal = true;

    public string $orcid = '';

    public string $sinta_id = '';

    public string $scopus_id = '';

    public bool $has_no_scopus = false;

    public string $scholar = '';

    public string $sinta_score = '';

    public string $sinta_score_3yr = '';

    public string $h_index_scopus = '';

    public string $h_index_scholar = '';

    public function profile(): ResearcherProfile
    {
        return Auth::user()->researcherProfile()->firstOrCreate([]);
    }

    public function edit(): void
    {
        $profile = $this->profile();

        $this->functional_position = (string) $profile->functional_position;
        $this->field_of_study = (string) $profile->field_of_study;
        $this->expertise = implode(', ', $profile->expertise ?? []);
        $this->bio = (string) $profile->bio;
        $this->show_in_portal = ! $profile->hide_from_portal;
        $this->orcid = (string) $profile->orcid;
        $this->sinta_id = (string) $profile->sinta_id;
        $this->scopus_id = (string) $profile->scopus_id;
        $this->has_no_scopus = $profile->has_no_scopus;
        $this->scholar = (string) $profile->scholarUrl();
        foreach (['sinta_score', 'sinta_score_3yr', 'h_index_scopus', 'h_index_scholar'] as $metric) {
            $this->{$metric} = (string) $profile->{$metric};
        }

        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        $profile = $this->profile();

        $this->orcid = trim($this->orcid);
        $this->sinta_id = trim($this->sinta_id);
        $this->scopus_id = trim($this->scopus_id);
        $normalizedOrcid = $this->orcid === '' ? null : ResearcherProfile::normalizeOrcid($this->orcid);
        $scholarId = trim($this->scholar) === '' ? null : ResearcherProfile::parseScholarId($this->scholar);

        $unique = fn (string $column) => Rule::unique('researcher_profiles', $column)->ignore($profile->id);
        $metric = ['nullable', 'integer', 'min:0', 'max:1000000'];

        $this->validate([
            'orcid' => ['nullable', 'string', 'max:60', function ($attribute, $value, $fail) use ($normalizedOrcid) {
                if ($value !== '' && $normalizedOrcid === null) {
                    $fail('ORCID tidak valid. Gunakan format 0000-0000-0000-0000 atau tautan https://orcid.org/…');
                }
            }],
            'sinta_id' => ['nullable', 'regex:/^\d{1,12}$/', $unique('sinta_id')],
            'scopus_id' => ['nullable', 'regex:/^\d{6,15}$/', $unique('scopus_id')],
            'has_no_scopus' => ['boolean'],
            'scholar' => ['nullable', 'string', 'max:300', function ($attribute, $value, $fail) use ($scholarId) {
                if (trim($value) !== '' && $scholarId === null) {
                    $fail('Tautan Google Scholar tidak dikenali. Salin tautan profil, mis. https://scholar.google.com/citations?user=XXXXXXXXXXXX');
                }
            }],
            'functional_position' => ['nullable', Rule::in(array_keys(ResearcherProfile::FUNCTIONAL_POSITIONS))],
            'field_of_study' => ['nullable', 'string', 'max:150'],
            'expertise' => ['nullable', 'string', 'max:700'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'show_in_portal' => ['boolean'],
            'sinta_score' => $metric,
            'sinta_score_3yr' => $metric,
            'h_index_scopus' => $metric,
            'h_index_scholar' => $metric,
        ], [
            'sinta_id.regex' => 'ID SINTA berupa angka (lihat tautan profil SINTA Anda).',
            'scopus_id.regex' => 'Scopus Author ID berupa 6–15 digit angka.',
            'sinta_id.unique' => 'ID SINTA ini sudah dipakai dosen lain.',
            'scopus_id.unique' => 'Scopus Author ID ini sudah dipakai dosen lain.',
        ], [
            'functional_position' => 'jabatan fungsional',
            'field_of_study' => 'bidang ilmu',
            'expertise' => 'kepakaran',
            'bio' => 'ringkasan profil',
            'sinta_score' => 'skor SINTA',
            'sinta_score_3yr' => 'skor SINTA 3 tahun',
            'h_index_scopus' => 'h-index Scopus',
            'h_index_scholar' => 'h-index Google Scholar',
        ]);

        if ($normalizedOrcid && ResearcherProfile::query()->whereKeyNot($profile->id)->where('orcid', $normalizedOrcid)->exists()) {
            $this->addError('orcid', 'ORCID ini sudah dipakai dosen lain.');

            return;
        }

        $metrics = collect(['sinta_score', 'sinta_score_3yr', 'h_index_scopus', 'h_index_scholar'])
            ->mapWithKeys(fn (string $key) => [$key => $this->{$key} === '' ? null : (int) $this->{$key}])
            ->all();

        $expertise = Expertise::normalize($this->expertise);

        $profile->fill([
            'functional_position' => $this->functional_position ?: null,
            'field_of_study' => trim($this->field_of_study) ?: null,
            'expertise' => $expertise === [] ? null : $expertise,
            'bio' => trim($this->bio) ?: null,
            'hide_from_portal' => ! $this->show_in_portal,
            'orcid' => $normalizedOrcid,
            'sinta_id' => $this->sinta_id ?: null,
            'scopus_id' => $this->scopus_id ?: null,
            'has_no_scopus' => $this->has_no_scopus && $this->scopus_id === '',
            'scholar_id' => $scholarId,
            ...$metrics,
        ]);

        if (collect($metrics)->keys()->contains(fn (string $key) => $profile->isDirty($key))) {
            $profile->metrics_updated_on = today();
        }

        $changed = array_keys($profile->getDirty());
        $profile->save();

        if ($changed !== []) {
            Audit::log('research.identity_updated', $profile, 'Memperbarui identitas peneliti', ['kolom' => $changed]);
        }

        $this->showForm = false;
        $this->dispatch('research-updated');
        $this->dispatch('toast', type: 'success', message: $profile->isComplete() ? 'Identitas peneliti tersimpan.' : 'Tersimpan. Masih ada identitas wajib yang belum diisi.');
    }

    public function with(): array
    {
        return [
            'profile' => $this->profile(),
            'required' => Setting::enabled('research_ids_required'),
            'fieldOptions' => ResearcherProfile::query()->whereNotNull('field_of_study')->distinct()->orderBy('field_of_study')->limit(100)->pluck('field_of_study'),
        ];
    }
}; ?>

<div>
    @include('partials.research.identity-card', ['profile' => $profile, 'editable' => true, 'required' => $required])

    <x-form-modal model="showForm" title="Identitas Peneliti" subtitle="ID dipakai untuk menautkan profil dan menarik publikasi Anda" icon="fa-id-badge" maxWidth="720px">
        <form wire:submit="save">
            <div class="modal-body" style="display:flex;flex-direction:column;gap:14px">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">
                    <div>
                        <label class="f-label" for="research-position">Jabatan Fungsional</label>
                        <select id="research-position" class="f-input @error('functional_position') is-invalid @enderror" wire:model="functional_position" style="width:100%">
                            <option value="">— Pilih —</option>
                            @foreach (App\Models\ResearcherProfile::FUNCTIONAL_POSITIONS as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('functional_position') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="f-label" for="research-field">Bidang Ilmu</label>
                        <input id="research-field" type="text" list="research-field-options" class="f-input @error('field_of_study') is-invalid @enderror" wire:model="field_of_study" placeholder="mis. Teknik Informatika" style="width:100%">
                        <datalist id="research-field-options">
                            @foreach ($fieldOptions as $option)
                                <option value="{{ $option }}"></option>
                            @endforeach
                        </datalist>
                        @error('field_of_study') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                    <div style="grid-column:1/-1">
                        <label class="f-label" for="research-expertise">Kepakaran (kata kunci)</label>
                        <input id="research-expertise" type="text" class="f-input @error('expertise') is-invalid @enderror" wire:model="expertise" placeholder="mis. Internet of Things, Kualitas Air, Sistem Informasi" style="width:100%">
                        <div class="f-hint">Pisahkan dengan koma, maksimal {{ App\Support\Research\Expertise::MAX_KEYWORDS }} kata kunci. Dipakai untuk Direktori Riset dan pencocokan reviewer proposal.</div>
                        @error('expertise') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                    <div style="grid-column:1/-1">
                        <label class="f-label" for="research-bio">Ringkasan Profil (opsional)</label>
                        <textarea id="research-bio" rows="3" class="f-input @error('bio') is-invalid @enderror" wire:model="bio" maxlength="1000" style="width:100%;resize:vertical" placeholder="Fokus riset dan pengalaman singkat; tampil di Direktori Riset."></textarea>
                        @error('bio') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                    <label class="switch" style="grid-column:1/-1">
                        <span>
                            <span style="display:block;font-size:13px;font-weight:600">Tampilkan profil saya di Portal Riset</span>
                            <span style="display:block;font-size:11.5px;color:var(--muted)">Bila dimatikan, nama, foto, kepakaran, dan karya Anda tidak muncul di beranda, Direktori Riset, maupun profil publik. Data tetap tersimpan dan dipakai di {{ config('app.name') }} (proposal, rekap LPPM).</span>
                        </span>
                        <input type="checkbox" wire:model="show_in_portal">
                        <span class="switch-track"></span>
                    </label>
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;border-top:1px solid var(--border);padding-top:14px">
                    <div>
                        <label class="f-label" for="research-orcid">ORCID iD</label>
                        <input id="research-orcid" type="text" class="f-input @error('orcid') is-invalid @enderror" wire:model="orcid" placeholder="0000-0000-0000-0000" style="width:100%">
                        <div class="f-hint">Belum punya? Daftar gratis di <a href="https://orcid.org/register" target="_blank" rel="noopener" class="link">orcid.org</a>.</div>
                        @error('orcid') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="f-label" for="research-sinta">ID SINTA</label>
                        <input id="research-sinta" type="text" inputmode="numeric" class="f-input @error('sinta_id') is-invalid @enderror" wire:model="sinta_id" placeholder="mis. 6012345" style="width:100%">
                        <div class="f-hint">Angka di akhir tautan profil SINTA (…/authors/profile/<strong>ID</strong>).</div>
                        @error('sinta_id') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="f-label" for="research-scopus">Scopus Author ID</label>
                        <input id="research-scopus" type="text" inputmode="numeric" class="f-input @error('scopus_id') is-invalid @enderror" wire:model="scopus_id" placeholder="mis. 57212345678" style="width:100%" @disabled($has_no_scopus)>
                        <label style="display:flex;gap:8px;align-items:center;font-size:12.5px;margin-top:6px;cursor:pointer">
                            <input type="checkbox" class="f-check" wire:model.live="has_no_scopus"> Belum memiliki Scopus Author ID
                        </label>
                        @error('scopus_id') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                    <div>
                        <label class="f-label" for="research-scholar">Tautan Profil Google Scholar</label>
                        <input id="research-scholar" type="text" class="f-input @error('scholar') is-invalid @enderror" wire:model="scholar" placeholder="https://scholar.google.com/citations?user=…" style="width:100%">
                        @error('scholar') <div class="f-error">{{ $message }}</div> @enderror
                    </div>
                </div>

                <div style="border-top:1px solid var(--border);padding-top:14px">
                    <div style="font-size:13px;font-weight:600">Metrik dari SINTA</div>
                    <div class="f-hint" style="margin-bottom:10px">SINTA tidak menyediakan API publik; salin angka dari halaman profil SINTA Anda. Tanggal pembaruan dicatat otomatis.</div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px">
                        @foreach ([['sinta_score', 'Skor SINTA'], ['sinta_score_3yr', 'Skor SINTA 3 Th'], ['h_index_scopus', 'h-index Scopus'], ['h_index_scholar', 'h-index Scholar']] as [$key, $label])
                            <div>
                                <label class="f-label" for="research-{{ $key }}">{{ $label }}</label>
                                <input id="research-{{ $key }}" type="number" min="0" class="f-input @error($key) is-invalid @enderror" wire:model="{{ $key }}" style="width:100%">
                                @error($key) <div class="f-error">{{ $message }}</div> @enderror
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">
                    <i class="fa-solid fa-floppy-disk"></i>Simpan
                </button>
            </div>
        </form>
    </x-form-modal>
</div>
