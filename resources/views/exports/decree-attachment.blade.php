@extends('exports.layout')

@section('content')
    @php
        $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    @endphp

    <h1>Lampiran Surat Keputusan</h1>
    <div class="doc-number">Daftar Penerima Hibah {{ $call->name }} — {{ $call->period->name }}</div>

    @forelse ($funded->groupBy('grant_scheme_id') as $items)
        <h2>{{ $items->first()->scheme->code }} — {{ $items->first()->scheme->name }}</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:28px">No</th>
                    <th>Judul</th>
                    <th>Ketua</th>
                    <th>Anggota</th>
                    <th>Dana Disetujui</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($items as $proposal)
                    <tr>
                        <td class="center">{{ $loop->iteration }}</td>
                        <td><strong>{{ $proposal->code }}</strong><br>{{ $proposal->title }}</td>
                        <td>{{ $proposal->leader->name }}<br><span class="muted">NIDN {{ $proposal->leader->nidn ?? '—' }}</span></td>
                        <td>{!! $proposal->members->map(fn ($member) => e($member->user->name))->implode('<br>') ?: '—' !!}</td>
                        <td class="num">{{ $rupiah($proposal->approved_amount) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <th colspan="4" style="text-align:right">Jumlah</th>
                    <th class="num">{{ $rupiah($items->sum(fn ($proposal) => (float) $proposal->approved_amount)) }}</th>
                </tr>
            </tbody>
        </table>
    @empty
        <p style="text-align:center">Belum ada proposal yang ditetapkan didanai.</p>
    @endforelse

    @if ($funded->isNotEmpty())
        <p><strong>Total dana hibah: {{ $rupiah($funded->sum(fn ($proposal) => (float) $proposal->approved_amount)) }}</strong> untuk {{ $funded->count() }} judul.</p>
    @endif
@endsection
