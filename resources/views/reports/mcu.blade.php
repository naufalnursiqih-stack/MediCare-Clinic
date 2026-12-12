<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    {{-- Tata letak sederhana (tabel, tanpa flex/grid) agar sama hasilnya di cetak browser maupun pembuat PDF server. --}}
    <style>
        @page { size: A4; margin: 14mm 14mm 16mm; }
        * { box-sizing: border-box; }
        body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 10.5px; color: #1e293b; margin: 0; background: #e2e8f0; }
        .page { background: #fff; width: 210mm; min-height: 297mm; margin: 12px auto; padding: 14mm; page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .kop { width: 100%; border-bottom: 3px double #1e293b; padding-bottom: 6px; margin-bottom: 10px; }
        .kop img { height: 44px; }
        .kop .name { font-size: 15px; font-weight: bold; color: #0f2a4a; }
        .kop .sub { font-size: 9.5px; color: #64748b; }
        h1 { font-size: 14px; text-align: center; margin: 6px 0 2px; letter-spacing: .5px; color: #0f2a4a; }
        .company { text-align: center; font-weight: bold; margin-bottom: 8px; }
        h2 { font-size: 11.5px; background: #dbeafe; color: #0f2a4a; padding: 4px 6px; margin: 12px 0 4px; }
        h3 { font-size: 11px; margin: 10px 0 4px; color: #0f2a4a; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 2.5px 4px; vertical-align: top; text-align: left; }
        .ident td.l { width: 130px; color: #64748b; }
        .grid td { border-bottom: 1px solid #e2e8f0; }
        .grid th { border-bottom: 1px solid #94a3b8; font-size: 10px; color: #475569; }
        .cols td.l { width: 34%; color: #475569; }
        .abn { color: #b45309; font-weight: bold; }
        .badge { display: inline-block; border: 2px solid #0f2a4a; padding: 3px 12px; font-weight: bold; font-size: 13px; letter-spacing: 1px; }
        .muted { color: #64748b; }
        .sign { width: 100%; margin-top: 24px; }
        .sign td { text-align: center; width: 33%; }
        .sign .space { height: 54px; }
        .attachment { text-align: center; margin: 8px 0; page-break-inside: avoid; }
        .attachment img { max-width: 100%; max-height: 190mm; }
        .draft { color: #b91c1c; font-weight: bold; text-align: center; border: 1px solid #fca5a5; padding: 4px; margin: 6px 0; }
        .toolbar { text-align: center; padding: 10px; }
        .toolbar button { font-size: 13px; padding: 8px 16px; cursor: pointer; }
        @media print {
            body { background: #fff; }
            .page { width: auto; min-height: 0; margin: 0; padding: 0; }
            .toolbar { display: none; }
        }
    </style>
</head>
<body>
@php
    $p = $report['patient'];
    $r = $report['resume'];
    $e = $report['examination'];
@endphp

<div class="toolbar">
    <button type="button" onclick="window.print()">Cetak / Simpan sebagai PDF</button>
</div>

{{-- 1. RESUME MEDIS --}}
<div class="page">
    @include('reports.partials.mcu-header', ['heading' => 'RESUME MEDIS'])
    @if (! $r['decision'])
        <p class="draft">DRAF · Fit to Work belum ditetapkan dokter</p>
    @endif

    @foreach ($r['groups'] as $group)
        @continue($group['title'] === 'Ringkasan')
        <h2>{{ $group['title'] }}</h2>
        <table class="cols grid">
            @foreach ($group['rows'] as [$label, $value])
                <tr><td class="l">{{ $label }}</td><td>{{ $value !== '' ? $value : '-' }}</td></tr>
            @endforeach
        </table>
    @endforeach

    <h2>Saran dan Kesimpulan</h2>
    <table class="cols">
        <tr><td class="l">Saran dan motivasi</td><td>{{ ($r['summary']['advice'] ?? '') !== '' ? $r['summary']['advice'] : '-' }}</td></tr>
        <tr><td class="l">Kesimpulan</td><td>@if ($r['decision'])<span class="badge">{{ mb_strtoupper($r['decision']) }}</span>@else - @endif</td></tr>
        @if ($r['restrictions'])
            <tr><td class="l">Restriksi kerja</td><td>{{ implode('; ', $r['restrictions']) }}</td></tr>
        @endif
        <tr><td class="l">Keterangan tambahan</td><td style="white-space: pre-line">{{ $r['notes'] ?: '-' }}</td></tr>
        @if ($r['certificateNumber'])
            <tr><td class="l">No. sertifikat</td><td>{{ $r['certificateNumber'] }}</td></tr>
        @endif
    </table>

    @include('reports.partials.mcu-signature', ['place' => $r['decidedAt'] ?? $p['visitDate'], 'role' => 'Dokter Pemeriksa', 'name' => $r['decidedBy']])
</div>

{{-- 2. PEMERIKSAAN MCU --}}
@if ($e)
<div class="page">
    @include('reports.partials.mcu-header', ['heading' => 'PEMERIKSAAN MCU'])

    <h2>Tanda Vital & Antropometri</h2>
    <table class="cols grid">
        @foreach (array_chunk($e['vitals'], 2, true) as $pair)
            <tr>
                @foreach ($pair as $label => $value)
                    <td class="l" style="width: 18%">{{ $label }}</td><td style="width: 32%">{{ $value }}</td>
                @endforeach
            </tr>
        @endforeach
    </table>

    <h2>Anamnesa Okupasi</h2>
    <table class="cols grid">
        @foreach ($e['occupational'] as $label => $value)
            <tr><td class="l">{{ $label }}</td><td>{{ $value }}</td></tr>
        @endforeach
        @foreach ($e['accident'] as $label => $value)
            <tr><td class="l">&nbsp;&nbsp;{{ $label }}</td><td>{{ $value }}</td></tr>
        @endforeach
    </table>

    @foreach (array_merge($e['anamnesis'], $e['physical']) as $section)
        <h2>{{ $section['title'] }}</h2>
        <table class="grid">
            @foreach (array_chunk($section['items'], 2) as $pair)
                <tr>
                    @foreach ($pair as $item)
                        <td class="muted" style="width: 22%">{{ $item['label'] }}</td>
                        <td style="width: 28%" class="{{ $item['abnormal'] ? 'abn' : '' }}">{{ $item['value'] }}</td>
                    @endforeach
                    @if (count($pair) === 1)<td></td><td></td>@endif
                </tr>
            @endforeach
        </table>
        @if ($section['title'] === 'Keluhan Saat Ini' && $e['complaint'])
            <p>Keluhan lain: {{ $e['complaint'] }}</p>
        @endif
        @if ($section['title'] === 'Gigi' && $e['odontogram'])
            <p>Odontogram: {{ collect($e['odontogram'])->map(fn ($code, $tooth) => "$tooth: $code")->implode(', ') }}
                <span class="muted">(C karies, M hilang, F tambalan, R sisa akar)</span></p>
        @endif
    @endforeach

    <h2>Lainnya</h2>
    <p style="white-space: pre-line">{{ $e['otherNotes'] ?: '-' }}</p>

    @include('reports.partials.mcu-signature', ['place' => $p['visitDate'], 'role' => 'Dokter Pemeriksa', 'name' => $e['examinedBy']])
</div>
@endif

{{-- 3. RINGKASAN DAN KESIMPULAN --}}
<div class="page">
    @include('reports.partials.mcu-header', ['heading' => 'RINGKASAN DAN KESIMPULAN'])
    @php
        $sum = $r['summary'];
        $text = fn (string $key) => ($sum[$key] ?? '') !== '' ? $sum[$key] : '-';
        $checks = fn (array $group) => collect($group['items'])->map(fn ($item) => ($item[1] ? '&#9745; ' : '&#9744; ').e($item[0]))->implode('&nbsp;&nbsp;&nbsp;');
    @endphp
    {{-- Urutan sama dengan tab "Ringkasan dan Kesimpulan" aplikasi lama. --}}
    <table class="cols grid">
        <tr><td class="l">1. Keluhan utama</td><td>{{ $text('main_complaint') }}</td></tr>
        <tr><td class="l">2. Penyakit terdahulu</td><td>{{ $text('past_illness') }}</td></tr>
        <tr><td class="l">3. Penyakit saat ini</td><td>{{ $text('current_illness') }}</td></tr>
        @foreach ($r['attachments'] as $index => $group)
            <tr><td class="l">{{ $index + 4 }}. {{ $group['title'] }}</td><td>{!! $checks($group) !!}</td></tr>
        @endforeach
        <tr><td class="l">6. Pengobatan yang diberikan</td><td>{{ $text('treatment') }}</td></tr>
        <tr><td class="l">7. Saran dan motivasi</td><td>{{ $text('advice') }}</td></tr>
    </table>

    @include('reports.partials.mcu-signature', ['place' => $r['decidedAt'] ?? $p['visitDate'], 'role' => 'Dokter Pemeriksa', 'name' => $r['decidedBy']])
</div>

{{-- 4. HASIL TIAP UNIT PENUNJANG --}}
@foreach ($report['units'] as $unit)
<div class="page">
    @include('reports.partials.mcu-header', ['heading' => 'PEMERIKSAAN '.mb_strtoupper($unit['label'])])

    @if ($unit['documentNumber'])
        <p>No. {{ $unit['unit'] }}: <b>{{ $unit['documentNumber'] }}</b></p>
    @endif

    @if ($unit['notPerformed'])
        <p><b>Tidak dilakukan pemeriksaan.</b> {{ $unit['notPerformed'] }}</p>
    @elseif (! $unit['isDone'])
        <p class="draft">Hasil belum tersedia.</p>
    @else
        @if ($unit['labItems'])
            <table class="grid">
                <tr><th>Pemeriksaan</th><th>Hasil</th><th>Nilai rujukan</th><th>Satuan</th></tr>
                @foreach (collect($unit['labItems'])->groupBy(fn ($item) => $item['category'] ?? 'Lainnya') as $category => $categoryItems)
                    <tr><td colspan="4" style="background: #f1f5f9; font-weight: bold; color: #0f2a4a">{{ $category }}</td></tr>
                @foreach ($categoryItems as $item)
                    <tr>
                        <td>{{ $item['name'] ?? '' }}</td>
                        <td class="{{ ($item['flag'] ?? 'NORMAL') !== 'NORMAL' ? 'abn' : '' }}">{{ $item['value'] ?? '' }}</td>
                        <td>{{ $item['reference'] ?? '-' }}</td>
                        <td>{{ $item['unit'] ?? '' }}</td>
                    </tr>
                @endforeach
                @endforeach
            </table>
        @endif

        @foreach ($unit['attachments'] as $attachment)
            @if ($attachment['dataUrl'])
                <div class="attachment"><img src="{{ $attachment['dataUrl'] }}" alt="{{ $attachment['fileName'] }}"></div>
            @else
                <p class="muted">Lampiran PDF: {{ $attachment['fileName'] }} (dicetak terpisah)</p>
            @endif
        @endforeach

        <h3>Hasil Pemeriksaan</h3>
        <table class="cols grid">
            @if ($unit['measurementSummary'])
                <tr><td class="l">Pengukuran</td><td>{{ $unit['measurementSummary'] }}</td></tr>
            @endif
            @if ($unit['reading'])
                <tr><td class="l">Kesimpulan</td><td>{{ $unit['reading'] }}</td></tr>
            @elseif ($unit['result'])
                <tr><td class="l">Hasil</td><td>{{ $unit['result'] }}</td></tr>
            @endif
            @if ($unit['readingNotes'])
                <tr><td class="l">Keterangan</td><td style="white-space: pre-line">{{ $unit['readingNotes'] }}</td></tr>
            @endif
        </table>
    @endif

    @include('reports.partials.mcu-signature', ['place' => $p['visitDate'], 'role' => 'Pemeriksa', 'name' => $unit['readBy'] ?? $unit['performedBy']])
</div>
@endforeach

{{-- 5. PERSETUJUAN PASIEN: informed consent MCU, HIV, narkoba, pelepasan informasi medis, ... (versi yang disetujui). --}}
@forelse ($report['consents'] as $consent)
<div class="page">
    @include('reports.partials.mcu-header', ['heading' => $consent['title']])
    <p>Saya yang bertanda tangan di bawah ini:</p>
    <table class="ident">
        <tr><td class="l">Nama</td><td>: {{ $p['name'] }}</td></tr>
        <tr><td class="l">No. KTP</td><td>: {{ $p['nik'] ?? '-' }}</td></tr>
        <tr><td class="l">Jenis kelamin</td><td>: {{ $p['gender'] }}</td></tr>
        <tr><td class="l">Tanggal lahir (umur)</td><td>: {{ $p['birthDate'] ?? '-' }} ({{ $p['age'] ?? '-' }} th)</td></tr>
        <tr><td class="l">Perusahaan / jabatan</td><td>: {{ $p['company'] }} / {{ $p['jobPosition'] ?? '-' }}</td></tr>
    </table>

    @if ($consent['preamble'])
        <p style="margin-top: 10px">{{ $consent['preamble'] }}</p>
    @endif
    @if ($consent['clauses'])
        <table style="margin: 4px 0 8px">
            @foreach ($consent['clauses'] as $index => $clause)
                <tr>
                    <td style="width: 18px">{{ $consent['numbered'] ? ($index + 1).'.' : '•' }}</td>
                    <td style="text-align: justify">{{ $clause }}</td>
                </tr>
            @endforeach
        </table>
    @endif
    @if ($consent['closing'])
        <p>{{ $consent['closing'] }}</p>
    @endif

    <table class="sign">
        <tr>
            <td>{{ $consent['decidedAt'] ?? $p['visitDate'] }}<br>Pasien / Karyawan MCU</td>
            <td><br>Saksi</td>
            <td><br>Penanggung Jawab Klinik</td>
        </tr>
        <tr>
            <td class="space">@if ($consent['signature'])<img src="{{ $consent['signature'] }}" alt="Tanda tangan" style="height: 50px">@endif</td>
            <td class="space"></td>
            <td class="space"></td>
        </tr>
        <tr>
            <td><b>{{ $p['name'] }}</b></td>
            <td>(..............................)</td>
            <td>(..............................)</td>
        </tr>
    </table>
    <p class="muted" style="margin-top: 10px">{{ $consent['signedVia'] }}@if ($consent['version']) · dokumen versi {{ $consent['version'] }}@endif</p>
</div>
@empty
<div class="page">
    @include('reports.partials.mcu-header', ['heading' => 'PERSETUJUAN PASIEN'])
    <p class="draft">Belum ada persetujuan (informed consent) yang ditandatangani pasien untuk kunjungan ini.</p>
</div>
@endforelse

@if ($autoPrint)
    <script>window.addEventListener('load', () => window.print());</script>
@endif
</body>
</html>
