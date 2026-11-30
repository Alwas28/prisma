{{-- Grafik Performa Publikasi seorang dosen. Variabel: $trend (ResearchSummary::publicationTrend) --}}
<div class="card animate-fadeUp d2">
    <div class="card-header">
        <div>
            <div class="card-title"><i class="fa-solid fa-chart-column a-text"></i>Performa Publikasi</div>
            <div style="font-size:11.5px;color:var(--muted);margin-top:2px">
                Publikasi per tahun terbit, {{ min($trend['years']) }}–{{ max($trend['years']) }}
                · {{ number_format(array_sum($trend['citations']), 0, ',', '.') }} sitasi dari publikasi pada rentang ini
            </div>
        </div>
    </div>
    <div class="card-body">
        <x-charts.stacked-columns :categories="$trend['years']" :series="$trend['series']" unit="publikasi" label="Performa publikasi per tahun" />
    </div>
</div>
