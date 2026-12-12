{{-- Kop klinik & identitas peserta, di awal setiap bagian laporan MCU. --}}
<table class="kop">
    <tr>
        <td style="width: 60px"><img src="{{ $logo ?? asset('images/logo-klinika-medika-utama.png') }}" alt="Klinik Klinika Medika Utama"></td>
        <td>
            <div class="name">KLINIK KLINIKA MEDIKA UTAMA</div>
            <div class="sub">Layanan Medical Check Up &amp; Kesehatan Kerja</div>
        </td>
    </tr>
</table>
<h1>{{ $heading }}</h1>
<div class="company">{{ $p['company'] }}</div>
<table class="ident">
    <tr>
        <td class="l">No. RM / Nama</td><td>: {{ $p['medicalRecordNumber'] ?? '-' }} - {{ $p['name'] }}</td>
        <td class="l">Tanggal periksa</td><td>: {{ $p['visitDate'] }}</td>
    </tr>
    <tr>
        <td class="l">Pekerjaan</td><td>: {{ $p['jobPosition'] ?? '-' }}</td>
        <td class="l">Jenis MCU</td><td>: {{ $p['mcuType'] ?? '-' }}</td>
    </tr>
    <tr>
        <td class="l">Tanggal lahir (umur)</td><td>: {{ $p['birthDate'] ?? '-' }} ({{ $p['age'] ?? '-' }} th)</td>
        <td class="l">Jenis kelamin</td><td>: {{ $p['gender'] }}</td>
    </tr>
</table>
