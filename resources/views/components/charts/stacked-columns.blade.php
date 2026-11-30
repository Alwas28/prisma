@props([
    'categories',
    'series',
    'unit' => '',
    'label' => 'Grafik',
])

{{--
    Kolom bertumpuk (HTML/CSS, tanpa pustaka). $categories: label sumbu X; $series: list of
    ['label' => string, 'color' => warna CSS, 'values' => list<int> sejajar $categories].
    Legenda selalu tampil (≥ 2 seri), total di atas kolom, tooltip saat hover/fokus, dan tampilan tabel.
--}}
@php
    $categories = array_values($categories);
    $totals = array_map(fn (int $index) => array_sum(array_map(fn (array $item) => (int) ($item['values'][$index] ?? 0), $series)), array_keys($categories));
    $max = max(1, ...$totals);
    $rawStep = $max / 4;
    $magnitude = 10 ** floor(log10($rawStep));
    $step = 1;
    foreach ([1, 2, 5, 10] as $multiplier) {
        if ($multiplier * $magnitude >= $rawStep) {
            $step = max(1, (int) ($multiplier * $magnitude));
            break;
        }
    }
    $niceMax = (int) (ceil($max / $step) * $step);
    $ticks = range(0, $niceMax, $step);
    $last = count($categories) - 1;
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-col gap-3']) }}>
    @if (count($series) > 1)
        <div class="chart-legend">
            @foreach ($series as $item)
                <span><span class="chart-key" style="background:{{ $item['color'] }}"></span>{{ $item['label'] }}</span>
            @endforeach
        </div>
    @endif

    @if (array_sum($totals) === 0)
        <div style="height:120px;display:grid;place-items:center;font-size:12.5px;color:var(--muted)">Belum ada data pada rentang ini.</div>
    @else
        <div>
            <div class="chart-plot" role="group" aria-label="{{ $label }}">
                <div class="chart-area">
                    @foreach ($ticks as $tick)
                        <div @class(['chart-grid', 'is-base' => $tick === 0]) style="bottom:{{ $tick / $niceMax * 100 }}%"></div>
                        <div class="chart-tick" style="bottom:calc({{ $tick / $niceMax * 100 }}% - 7px);transform:none">{{ number_format($tick, 0, ',', '.') }}</div>
                    @endforeach

                    <div class="chart-cols">
                        @foreach ($categories as $index => $category)
                            <button type="button" class="chart-col" x-data="{ tip: false }"
                                @mouseenter="tip = true" @mouseleave="tip = false" @focus="tip = true" @blur="tip = false"
                                aria-label="{{ $category }}: {{ $totals[$index] }} {{ $unit }}; {{ collect($series)->map(fn ($item) => $item['label'].' '.($item['values'][$index] ?? 0))->implode('; ') }}">
                                @if ($totals[$index] > 0)
                                    <span class="chart-cap">{{ number_format($totals[$index], 0, ',', '.') }}</span>
                                    <span class="chart-stack" style="height:calc({{ $totals[$index] / $niceMax }} * (100% - 20px))">
                                        @foreach ($series as $item)
                                            @if (($item['values'][$index] ?? 0) > 0)
                                                <span class="chart-seg" style="flex:{{ (int) $item['values'][$index] }} 1 0px;background:{{ $item['color'] }}"></span>
                                            @endif
                                        @endforeach
                                    </span>
                                @endif

                                <span class="chart-tip" x-show="tip" x-cloak
                                    style="{{ $index === 0 ? 'left:4px' : ($index === $last ? 'right:4px' : 'left:50%;transform:translateX(-50%)') }}">
                                    <span style="display:block;font-weight:600;color:var(--text)">{{ $category }}</span>
                                    @foreach ($series as $item)
                                        <span class="chart-tip-row">
                                            <span class="chart-line-key" style="background:{{ $item['color'] }}"></span>
                                            <strong>{{ number_format((int) ($item['values'][$index] ?? 0), 0, ',', '.') }}</strong>
                                            <span>{{ $item['label'] }}</span>
                                        </span>
                                    @endforeach
                                    <span class="chart-tip-row" style="border-top:1px solid var(--border);padding-top:4px;margin-top:5px">
                                        <strong>{{ number_format($totals[$index], 0, ',', '.') }}</strong><span>Total {{ $unit }}</span>
                                    </span>
                                </span>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="chart-xlabels" aria-hidden="true">
                @foreach ($categories as $category)
                    <span>{{ $category }}</span>
                @endforeach
            </div>
        </div>
    @endif

    <details class="chart-table">
        <summary><i class="fa-solid fa-table" style="font-size:11px"></i> Lihat tabel</summary>
        <div style="overflow-x:auto;margin-top:8px">
            <table class="tbl">
                <thead>
                    <tr>
                        <th></th>
                        @foreach ($series as $item)
                            <th style="text-align:right">{{ $item['label'] }}</th>
                        @endforeach
                        <th style="text-align:right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($categories as $index => $category)
                        <tr>
                            <td>{{ $category }}</td>
                            @foreach ($series as $item)
                                <td style="text-align:right;font-variant-numeric:tabular-nums">{{ number_format((int) ($item['values'][$index] ?? 0), 0, ',', '.') }}</td>
                            @endforeach
                            <td style="text-align:right;font-weight:600;font-variant-numeric:tabular-nums">{{ number_format($totals[$index], 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</div>
