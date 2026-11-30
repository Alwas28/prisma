<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} — {{ $call->name }}</title>
    <style>
        @page { size: A4; margin: 18mm 16mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e2e8f0; color: #0f172a; font: 11.5pt/1.5 "Times New Roman", Times, serif; }
        .sheet { max-width: 210mm; margin: 24px auto; padding: 18mm 16mm; background: #fff; box-shadow: 0 4px 24px rgba(15, 23, 42, .12); }
        .toolbar { position: sticky; top: 0; z-index: 1; display: flex; gap: 8px; justify-content: center; padding: 10px; background: #1e1b4b; font-family: system-ui, sans-serif; }
        .toolbar button, .toolbar a { padding: 7px 16px; border: 0; border-radius: 8px; background: #6366f1; color: #fff; font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer; }
        .toolbar a { background: rgba(255, 255, 255, .14); }
        .kop { display: flex; align-items: center; gap: 14px; padding-bottom: 10px; border-bottom: 3px double #0f172a; }
        .kop img { width: 64px; height: 64px; object-fit: contain; }
        .kop .inst { flex: 1; text-align: center; }
        .kop .inst strong { display: block; font-size: 14pt; letter-spacing: .5px; }
        .kop .inst span { display: block; font-size: 10.5pt; }
        h1 { margin: 18px 0 2px; font-size: 13pt; text-align: center; text-decoration: underline; text-transform: uppercase; }
        .doc-number { margin-bottom: 16px; text-align: center; font-size: 10.5pt; }
        p { margin: 0 0 10px; text-align: justify; }
        h2 { margin: 16px 0 6px; font-size: 11.5pt; }
        table { width: 100%; border-collapse: collapse; margin: 6px 0 12px; font-size: 10pt; }
        th, td { padding: 4px 6px; border: 1px solid #334155; vertical-align: top; }
        th { background: #eef2ff; text-align: center; }
        .num { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .muted { color: #475569; font-size: 9.5pt; }
        .signature { display: flex; justify-content: flex-end; margin-top: 28px; }
        .signature div { width: 260px; text-align: center; }
        .signature .space { height: 70px; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; padding: 0; max-width: none; box-shadow: none; }
            tr { page-break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
        <a href="{{ route('reports.index', ['pembukaan' => $call->id]) }}">Kembali ke Laporan</a>
    </div>

    <div class="sheet">
        <div class="kop">
            @if ($institution['logo'])
                <img src="{{ $institution['logo'] }}" alt="Logo">
            @else
                <div style="width:64px"></div>
            @endif
            <div class="inst">
                <strong>{{ mb_strtoupper($institution['name']) }}</strong>
                <span>{{ $institution['lppm'] }}</span>
                @if ($institution['address'])
                    <span style="font-size:9.5pt">{{ $institution['address'] }}</span>
                @endif
                @if ($institution['contact'])
                    <span style="font-size:9.5pt">{{ $institution['contact'] }}</span>
                @endif
            </div>
            <div style="width:64px"></div>
        </div>

        @unless ($call->hasPublishedResults())
            <div style="margin-top:12px;padding:6px 10px;border:1px dashed #b45309;color:#b45309;text-align:center;font-size:10pt;font-family:system-ui,sans-serif">
                DRAF — hasil seleksi belum diumumkan. Dokumen ini belum final.
            </div>
        @endunless

        @yield('content')

        <div class="signature">
            <div>
                <div>{{ $institution['city'] }}, {{ ($call->results_published_at ?? now())->translatedFormat('d F Y') }}</div>
                <div>{{ $signer['title'] }},</div>
                <div class="space"></div>
                <div><strong><u>{{ $signer['name'] ?: '..............................' }}</u></strong></div>
                <div>NIDN. {{ $signer['nidn'] ?: '..............' }}</div>
            </div>
        </div>
    </div>
</body>
</html>
