{{-- Ringkasan jumlah rekam riset. Variabel: $counts (ResearchSummary::counts), $grantCount (int) --}}
<div class="stat-grid animate-fadeUp d1">
    @foreach ([
        ['fa-file-lines', 'Publikasi', $counts['publications'], 'var(--ac)', 'var(--ac-lt)', $counts['reputable'].' jurnal bereputasi (Q1–Q4)'],
        ['fa-quote-right', 'Total Sitasi', $counts['citations'], '#818cf8', 'rgba(99,102,241,.14)', 'dari publikasi tercatat'],
        ['fa-certificate', 'HKI', $counts['ipr'], '#f59e0b', 'rgba(245,158,11,.14)', 'hak cipta, paten, merek, dll.'],
        ['fa-flask', 'Penelitian & PkM', $counts['research'] + $counts['community'] + $grantCount, '#34d399', 'rgba(16,185,129,.14)', $grantCount.' hibah internal '.config('app.name')],
    ] as [$icon, $label, $value, $color, $bg, $hint])
        <div class="stat-card">
            <div class="stat-icon" style="background:{{ $bg }};color:{{ $color }}"><i class="fa-solid {{ $icon }}"></i></div>
            <div>
                <div class="stat-num">{{ number_format($value, 0, ',', '.') }}</div>
                <div class="stat-label">{{ $label }}</div>
                <div style="font-size:11px;color:var(--muted);margin-top:2px">{{ $hint }}</div>
            </div>
        </div>
    @endforeach
</div>
