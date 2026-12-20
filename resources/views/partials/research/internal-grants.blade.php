{{-- Hibah internal dari aplikasi ini yang didanai. Variabel: $grants (Collection<Proposal>), $owner (User) --}}
<div class="card animate-fadeUp d2">
    <div class="card-header">
        <div class="card-title"><i class="fa-solid fa-award a-text"></i>Hibah Internal {{ config('app.name') }}</div>
        <span class="badge badge-green"><i class="fa-solid fa-circle-check"></i>Otomatis & terverifikasi</span>
    </div>
    @if ($grants->isEmpty())
        <div class="card-body" style="font-size:13px;color:var(--muted)">Belum ada hibah internal yang didanai.</div>
    @else
        <div style="overflow-x:auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Judul</th>
                        <th>Skema</th>
                        <th>Tahun</th>
                        <th>Peran</th>
                        <th style="text-align:right">Dana</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($grants as $grant)
                        <tr wire:key="grant-{{ $grant->id }}">
                            <td class="td-main" style="min-width:240px">
                                @can('view', $grant)
                                    <a href="{{ route('proposals.show', $grant) }}" wire:navigate class="link" style="font-weight:600">{{ $grant->title }}</a>
                                @else
                                    {{ $grant->title }}
                                @endcan
                                <div style="font-size:11.5px;color:var(--muted);font-weight:400">{{ $grant->code }}</div>
                                @if ($grant->outputs->isNotEmpty())
                                    <div style="font-size:11.5px;color:var(--sub);font-weight:400;margin-top:3px">
                                        <i class="fa-solid fa-box-open" style="font-size:10px"></i>
                                        Luaran tervalidasi: {{ $grant->outputs->map(fn ($output) => $output->type->label())->implode(', ') }}
                                    </div>
                                @endif
                            </td>
                            <td><span class="badge {{ $grant->scheme->activity_type->badge() }}">{{ $grant->scheme->code }}</span></td>
                            <td>{{ $grant->call?->period?->year }}</td>
                            <td>{{ $grant->leader_id === $owner->id ? 'Ketua' : 'Anggota' }}</td>
                            <td style="text-align:right;white-space:nowrap">Rp {{ number_format((float) $grant->approved_amount, 0, ',', '.') }}</td>
                            <td><span class="badge {{ $grant->status->badge() }}">{{ $grant->status->label() }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
