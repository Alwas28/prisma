@props([
    'rows',
    'color' => 'var(--series-1)',
])

{{--
    Batang horizontal satu seri (judul kartu menamai serinya, jadi tanpa legenda).
    $rows: list of ['label' => string, 'value' => int, 'note' => ?string]. Nilai tertulis di ujung batang.
--}}
@php($max = max(1, ...array_map(fn (array $row) => (int) $row['value'], $rows ?: [['value' => 0]])))

<div {{ $attributes->merge(['class' => 'bar-list']) }}>
    @forelse ($rows as $row)
        <div title="{{ $row['label'] }}: {{ number_format((int) $row['value'], 0, ',', '.') }}{{ ! empty($row['note']) ? ' · '.$row['note'] : '' }}">
            <div class="bar-head">
                <span style="min-width:0;overflow-wrap:anywhere">{{ $row['label'] }}</span>
                @if (! empty($row['note']))
                    <span>{{ $row['note'] }}</span>
                @endif
            </div>
            <div class="bar-line">
                @if ((int) $row['value'] > 0)
                    <span class="bar-fill" style="width:{{ round((int) $row['value'] / $max * 85, 2) }}%;background:{{ $color }}"></span>
                @endif
                <span class="bar-value">{{ number_format((int) $row['value'], 0, ',', '.') }}</span>
            </div>
        </div>
    @empty
        <div style="font-size:12.5px;color:var(--muted)">Belum ada data.</div>
    @endforelse
</div>
