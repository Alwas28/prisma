@extends('exports.layout')

@section('content')
    @php
        $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
        $date = $call->results_published_at ?? now();
    @endphp

    <h1>Berita Acara Penetapan Penerima Hibah</h1>
    <div class="doc-number">{{ $call->name }} — {{ $call->period->name }}</div>

    <p>
        Pada hari ini, {{ $date->translatedFormat('l') }} tanggal {{ $date->translatedFormat('d F Y') }}, telah dilaksanakan penetapan
        penerima hibah internal <strong>{{ $call->name }}</strong> berdasarkan hasil verifikasi administrasi dan penilaian substansi oleh reviewer,
        dengan memperhatikan pagu dan kuota setiap skema.
    </p>

    <h2>A. Ringkasan</h2>
    <table>
        <thead>
            <tr>
                <th>Skema</th>
                <th>Pagu per Judul</th>
                <th>Kuota</th>
                <th>Ditetapkan Didanai</th>
                <th>Tidak Didanai</th>
                <th>Total Dana Disetujui</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($call->schemes as $scheme)
                @php
                    $schemeFunded = $funded->where('grant_scheme_id', $scheme->id);
                @endphp
                <tr>
                    <td>{{ $scheme->code }} — {{ $scheme->name }}</td>
                    <td class="num">{{ $rupiah($scheme->pivot->budget_limit) }}</td>
                    <td class="center">{{ $scheme->pivot->quota ?? '—' }}</td>
                    <td class="center">{{ $schemeFunded->count() }}</td>
                    <td class="center">{{ $rejected->where('grant_scheme_id', $scheme->id)->count() }}</td>
                    <td class="num">{{ $rupiah($schemeFunded->sum(fn ($proposal) => (float) $proposal->approved_amount)) }}</td>
                </tr>
            @endforeach
            <tr>
                <th colspan="3" style="text-align:right">Jumlah</th>
                <th>{{ $funded->count() }}</th>
                <th>{{ $rejected->count() }}</th>
                <th class="num">{{ $rupiah($funded->sum(fn ($proposal) => (float) $proposal->approved_amount)) }}</th>
            </tr>
        </tbody>
    </table>

    <h2>B. Proposal yang Ditetapkan Didanai</h2>
    <table>
        <thead>
            <tr>
                <th style="width:28px">No</th>
                <th>Kode / Judul</th>
                <th>Ketua</th>
                <th>Skema</th>
                <th>Nilai</th>
                <th>Dana Disetujui</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($funded as $proposal)
                <tr>
                    <td class="center">{{ $loop->iteration }}</td>
                    <td><strong>{{ $proposal->code }}</strong><br>{{ $proposal->title }}</td>
                    <td>{{ $proposal->leader->name }}<br><span class="muted">NIDN {{ $proposal->leader->nidn ?? '—' }}</span></td>
                    <td class="center">{{ $proposal->scheme->code }}</td>
                    <td class="center">{{ $proposal->averageReviewScore() !== null ? number_format($proposal->averageReviewScore(), 2, ',', '.') : '—' }}</td>
                    <td class="num">{{ $rupiah($proposal->approved_amount) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="center">Tidak ada proposal yang ditetapkan didanai.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($rejected->isNotEmpty())
        <h2>C. Proposal yang Tidak Didanai</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:28px">No</th>
                    <th>Kode / Judul</th>
                    <th>Ketua</th>
                    <th>Skema</th>
                    <th>Nilai</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rejected as $proposal)
                    <tr>
                        <td class="center">{{ $loop->iteration }}</td>
                        <td><strong>{{ $proposal->code }}</strong><br>{{ $proposal->title }}</td>
                        <td>{{ $proposal->leader->name }}</td>
                        <td class="center">{{ $proposal->scheme->code }}</td>
                        <td class="center">{{ $proposal->averageReviewScore() !== null ? number_format($proposal->averageReviewScore(), 2, ',', '.') : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p>Demikian berita acara ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.</p>
@endsection
