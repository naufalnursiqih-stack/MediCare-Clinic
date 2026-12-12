{{-- Blok tanda tangan pemeriksa di akhir bagian laporan. --}}
<table class="sign">
    <tr>
        <td></td><td></td>
        <td>{{ $place }}<br>{{ $role }}</td>
    </tr>
    <tr><td></td><td></td><td class="space"></td></tr>
    <tr><td></td><td></td><td><b>{{ $name ?: '(..............................)' }}</b></td></tr>
</table>
