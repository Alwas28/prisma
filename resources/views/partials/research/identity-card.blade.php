{{-- Kartu identitas peneliti. Variabel: $profile (ResearcherProfile|null), $editable (bool), $required (bool) --}}
@php
    $identifiers = [
        ['ORCID', 'fa-brands fa-orcid', $profile?->orcid, $profile?->orcidUrl()],
        ['SINTA', 'fa-solid fa-ranking-star', $profile?->sinta_id, $profile?->sintaUrl()],
        ['Scopus', 'fa-solid fa-magnifying-glass-chart', $profile?->has_no_scopus ? 'Belum memiliki' : $profile?->scopus_id, $profile?->scopusUrl()],
        ['Google Scholar', 'fa-brands fa-google-scholar', $profile?->scholar_id, $profile?->scholarUrl()],
    ];
    $missing = $profile?->missingIdentifiers() ?? ['ORCID', 'ID SINTA', 'Scopus Author ID', 'Google Scholar'];
@endphp

<div class="card animate-fadeUp">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-id-badge a-text"></i>Identitas Peneliti</div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
            @if ($profile?->hide_from_portal)
                <span class="badge badge-gray" title="Tidak tampil di Portal Riset"><i class="fa-solid fa-eye-slash"></i>Disembunyikan dari portal</span>
            @elseif ($profile && $profile->user?->hasRole(\App\Models\Role::DOSEN))
                <a href="{{ route('directory.profile', $profile->user_id) }}" target="_blank" class="badge badge-green" style="text-decoration:none" title="Buka profil publik"><i class="fa-solid fa-globe"></i>Tampil di portal</a>
            @endif
            @if ($editable)
                <button type="button" class="btn btn-secondary" style="padding:7px 14px;font-size:12.5px" wire:click="edit">
                    <i class="fa-solid fa-pen"></i>Ubah
                </button>
            @endif
        </div>
    </div>
    <div class="card-body" style="display:flex;flex-direction:column;gap:14px">
        @if ($missing !== [])
            <div class="alert alert-warning">
                <i class="fa-solid fa-triangle-exclamation" style="margin-top:2px"></i>
                <span>
                    Belum diisi: <strong>{{ implode(', ', $missing) }}</strong>.
                    @if ($required)
                        Identitas ini wajib dilengkapi sebelum mengajukan proposal hibah.
                    @endif
                </span>
            </div>
        @endif

        <div style="display:flex;flex-direction:column;gap:8px">
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;font-size:12.5px;color:var(--sub)">
                <span><i class="fa-solid fa-user-tie" style="color:var(--muted)"></i> {{ $profile?->functionalPositionLabel() ?? 'Jabatan fungsional belum diisi' }}</span>
                <span style="color:var(--border)">|</span>
                <span><i class="fa-solid fa-book-open-reader" style="color:var(--muted)"></i> {{ $profile?->field_of_study ?? 'Bidang ilmu belum diisi' }}</span>
            </div>
            @if (! empty($profile?->expertise))
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    @foreach ($profile->expertise as $keyword)
                        <span class="badge badge-accent">{{ $keyword }}</span>
                    @endforeach
                </div>
            @else
                <div style="font-size:12px;color:var(--muted)"><i class="fa-solid fa-tags"></i> Kepakaran belum diisi. Isi kata kunci agar Anda mudah ditemukan di Direktori Riset dan dicocokkan sebagai reviewer.</div>
            @endif
            @if ($profile?->bio)
                <p style="font-size:12.5px;color:var(--sub);line-height:1.6">{{ $profile->bio }}</p>
            @endif
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px">
            @foreach ($identifiers as [$label, $icon, $value, $url])
                <div style="border:1px solid var(--border);border-radius:12px;padding:10px 12px;min-width:0">
                    <div style="font-size:11.5px;color:var(--muted)"><i class="{{ $icon }}" style="margin-right:4px"></i>{{ $label }}</div>
                    @if ($value)
                        <div style="font-size:13px;font-weight:600;overflow-wrap:anywhere;margin-top:2px">
                            @if ($url)
                                <a href="{{ $url }}" target="_blank" rel="noopener" class="link">{{ $value }} <i class="fa-solid fa-arrow-up-right-from-square" style="font-size:9px"></i></a>
                            @else
                                {{ $value }}
                            @endif
                        </div>
                    @else
                        <div style="font-size:13px;color:var(--muted);margin-top:2px">Belum diisi</div>
                    @endif
                </div>
            @endforeach
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px">
            @foreach ([['Skor SINTA', $profile?->sinta_score], ['Skor SINTA 3 Th', $profile?->sinta_score_3yr], ['h-index Scopus', $profile?->h_index_scopus], ['h-index Scholar', $profile?->h_index_scholar]] as [$label, $value])
                <div>
                    <div style="font-size:11.5px;color:var(--muted)">{{ $label }}</div>
                    <div class="font-display" style="font-size:18px;font-weight:700">{{ $value !== null ? number_format($value, 0, ',', '.') : '—' }}</div>
                </div>
            @endforeach
        </div>
        @if ($profile?->metrics_updated_on)
            <div style="font-size:11.5px;color:var(--muted);margin-top:-6px">Metrik SINTA per {{ $profile->metrics_updated_on->translatedFormat('d F Y') }} (diisi dosen).</div>
        @endif
    </div>
</div>
