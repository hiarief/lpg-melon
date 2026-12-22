@extends('layouts.app')
@section('title', 'Analisis Antar Periode')

@section('content')
<style>
    .rk-card { background:#fff; border:0.5px solid var(--border); border-radius:10px; margin-bottom:14px; overflow:hidden; }
    .rk-head { padding:12px 14px; font-weight:600; font-size:13px; border-bottom:0.5px solid var(--border); }
    .rk-note { padding:8px 14px; font-size:11px; color:var(--text3); }
    .rk-scroll { overflow-x:auto; }
    .rk-table { width:100%; border-collapse:collapse; font-size:12px; white-space:nowrap; }
    .rk-table th, .rk-table td { padding:8px 12px; text-align:right; border-bottom:0.5px solid var(--border); }
    .rk-table th:first-child, .rk-table td:first-child { text-align:left; position:sticky; left:0; background:#fff; }
    .rk-table .total td { font-weight:700; background:#f8fafc; }
    .rk-sum { display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:10px; margin-bottom:14px; }
    .rk-box { background:#fff; border:0.5px solid var(--border); border-radius:10px; padding:12px 14px; }
    .rk-box small { display:block; font-size:11px; color:var(--text3); }
    .rk-box b { font-size:18px; }
    .rk-red { color:#dc2626; } .rk-green { color:#059669; }
</style>

@php
    $rp = fn ($n) => ($n < 0 ? '− ' : '').'Rp '.number_format(abs($n), 0, ',', '.');
    $adaPribadi = $rows->sum('pribadi') > 0; // Rumah/Tabungan di Cashflow + tabung dipakai rumah
    $adaPemakaian = $rows->sum('pemakaian') > 0; // pemakaian penampung di luar DO (menu Transfer)
@endphp

<div class="rk-sum">
    <div class="rk-box"><small>Saldo tabungan sekarang</small><b class="rk-green">{{ $rp($saldoTabungan) }}</b></div>
    <div class="rk-box"><small>DO yang harus dibayar sekarang</small><b class="{{ $totalHarusBayar > 0 ? 'rk-red' : 'rk-green' }}">{{ $rp($totalHarusBayar) }}</b></div>
    <div class="rk-box"><small>Total keuntungan (bulan untung)</small><b class="rk-green">{{ $rp($totalUntung) }}</b></div>
    <div class="rk-box"><small>Total kerugian (bulan rugi)</small><b class="{{ $totalRugi > 0 ? 'rk-red' : '' }}">{{ $rp($totalRugi) }}</b></div>
    <div class="rk-box"><small>Hasil bersih semua bulan</small><b class="{{ $totalUntung - $totalRugi >= 0 ? 'rk-green' : 'rk-red' }}">{{ $rp($totalUntung - $totalRugi) }}</b></div>
</div>

<div class="rk-card">
    <div class="rk-head">1. DO yang harus dibayar ke agen</div>
    <div class="rk-scroll">
        <table class="rk-table">
            <thead><tr><th>Bulan</th><th>Pangkalan</th><th>Tanggal DO</th><th>Tabung</th><th>Sisa bayar</th></tr></thead>
            <tbody>
                @forelse ($harusBayar as $do)
                    <tr>
                        <td>{{ $do->period->label }}</td>
                        <td>{{ $do->outlet->name ?? '-' }}</td>
                        <td>{{ $do->do_date->format('d/m/Y') }}</td>
                        <td>{{ number_format($do->qty) }}</td>
                        <td class="rk-red">{{ $rp($do->remainingAmount()) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="rk-green">Semua DO sudah lunas.</td></tr>
                @endforelse
                @if ($harusBayar->isNotEmpty())
                    <tr class="total"><td colspan="3">TOTAL</td><td>{{ number_format($harusBayar->sum('qty')) }}</td><td class="rk-red">{{ $rp($totalHarusBayar) }}</td></tr>
                @endif
            </tbody>
        </table>
    </div>
</div>

<div class="rk-card">
    <div class="rk-head">2. Untung / rugi per bulan</div>
    <div class="rk-scroll">
        <table class="rk-table">
            <thead>
                <tr>
                    <th>Bulan</th><th>Tabung terjual</th><th>Penjualan</th><th>Modal</th><th>Biaya usaha lain</th><th>Kontrak pangkalan</th><th>Tabung bocor</th>
                    <th>Untung / Rugi</th><th>Masuk tabungan</th><th>Saldo tabungan</th>@if ($adaPribadi)<th>Diambil pribadi</th>@endif @if ($adaPemakaian)<th>Dipakai dari penampung</th>@endif <th>Sisa</th><th>Belum dibayar pelanggan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td>{{ $r['label'] }}@if ($r['belumGaji']) <small class="rk-red">(belum final: gaji belum dicatat)</small>@endif</td>
                        <td>{{ number_format($r['qty']) }}</td>
                        <td>{{ $rp($r['penjualan']) }}</td>
                        <td>{{ $rp($r['modal']) }}</td>
                        <td>{{ $rp($r['biayaLain']) }}</td>
                        <td>{{ $rp($r['kontrak']) }}</td>
                        <td>{{ $rp($r['bocor']) }}</td>
                        <td class="{{ $r['untung'] >= 0 ? 'rk-green' : 'rk-red' }}"><b>{{ $r['untung'] >= 0 ? 'Untung' : 'Rugi' }} {{ $rp(abs($r['untung'])) }}</b></td>
                        <td>{{ $rp($r['tabungan']) }}</td>
                        <td>{{ $rp($r['saldoTabungan']) }}</td>
                        @if ($adaPribadi)<td>{{ $rp($r['pribadi']) }}</td>@endif
                        @if ($adaPemakaian)<td>{{ $rp($r['pemakaian']) }}</td>@endif
                        <td class="{{ $r['sisa'] >= 0 ? '' : 'rk-red' }}">{{ $rp($r['sisa']) }}</td>
                        <td>{{ $rp($r['piutang']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="14">Belum ada periode.</td></tr>
                @endforelse
                @if ($rows->isNotEmpty())
                    <tr class="total">
                        <td>TOTAL</td>
                        <td>{{ number_format($rows->sum('qty')) }}</td>
                        @foreach (array_filter(['penjualan', 'modal', 'biayaLain', 'kontrak', 'bocor', 'untung', 'tabungan', $adaPribadi ? 'pribadi' : null, $adaPemakaian ? 'pemakaian' : null, 'sisa', 'piutang']) as $k)
                            <td>{{ $rp($rows->sum($k)) }}</td>
                            @if ($k === 'tabungan')<td>{{ $rp($saldoTabungan) }}</td>@endif
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    </div>
    <div class="rk-note">
        Untung / Rugi = Penjualan − Modal (Rp {{ number_format($hpp, 0, ',', '.') }} per tabung) − Biaya usaha lain − Kontrak pangkalan − Tabung bocor.
        Sisa = Untung − uang yang masuk tabungan (menu Tabungan){{ $adaPribadi ? ' − diambil pribadi' : '' }}{{ $adaPemakaian ? ' − dipakai dari penampung' : '' }}.
        Penjualan sudah termasuk yang belum dibayar pelanggan.
        Tabung dipakai rumah dianggap lunas dan masuk "diambil pribadi". Piutang Sukmedi s/d Agustus 2026 dipotong dari kontraknya, jadi masuk biaya kontrak pangkalan.
    </div>
</div>

<div class="rk-card">
    <div class="rk-head">3. Carry-over DO per bulan</div>
    <div class="rk-scroll">
        <table class="rk-table">
            <thead><tr><th>Bulan</th><th>Bayar DO bulan lalu</th><th>DO bulan ini, dibayar bulan berikutnya</th><th>DO bulan ini, belum dibayar</th><th>Selisih</th></tr></thead>
            <tbody>
                @forelse ($carryOver as $c)
                    <tr>
                        <td>{{ $c['label'] }}</td>
                        <td>{{ $rp($c['bayarLalu']) }}</td>
                        <td>{{ $rp($c['dibayarNanti']) }}</td>
                        <td class="{{ $c['belum'] > 0 ? 'rk-red' : '' }}">{{ $rp($c['belum']) }}</td>
                        <td>
                            @if ($c['selisih'] === null)
                                <small>bulan berjalan</small>
                            @elseif ($c['selisih'] > 0)
                                <span class="rk-red">Hutang DO bertambah {{ $rp($c['selisih']) }}</span>
                            @elseif ($c['selisih'] < 0)
                                <span class="rk-green">Hutang DO berkurang {{ $rp(abs($c['selisih'])) }}</span>
                            @else
                                Tetap
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">Belum ada periode.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="rk-note">
        Carry-over adalah DO yang diambil di satu bulan tetapi dibayar di bulan berikutnya. Pembayarannya tidak mengurangi Untung / Rugi,
        karena modal tabung sudah dihitung saat tabungnya terjual.
    </div>
</div>

<div class="rk-card">
    <div class="rk-head">4. Rincian pengeluaran per bulan</div>
    <div class="rk-scroll">
        <table class="rk-table">
            <thead>
                <tr>
                    <th>Jenis pengeluaran</th>
                    @foreach ($rows as $r)<th>{{ $r['label'] }}</th>@endforeach
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>
                <tr class="total">
                    <td>MARGIN KOTOR (Penjualan − Modal)</td>
                    @foreach ($rows as $r)<td>{{ $rp($r['penjualan'] - $r['modal']) }}</td>@endforeach
                    <td>{{ $rp($rows->sum('penjualan') - $rows->sum('modal')) }}</td>
                </tr>
                @foreach (['Biaya usaha' => $kategoriUsaha, 'Diambil pribadi' => $kategoriPribadi] as $judul => $daftar)
                    <tr class="total"><td>{{ $judul }}</td><td colspan="{{ $rows->count() + 1 }}"></td></tr>
                    @foreach ($daftar as $key => $nama)
                        <tr>
                            <td>{{ $nama }}</td>
                            @foreach ($rows as $r)<td>{{ ($r['kategori'][$key] ?? 0) ? $rp($r['kategori'][$key]) : '-' }}</td>@endforeach
                            <td><b>{{ $rp($rows->sum(fn ($r) => $r['kategori'][$key] ?? 0)) }}</b></td>
                        </tr>
                    @endforeach
                @endforeach
                <tr class="total">
                    <td>TOTAL PENGELUARAN</td>
                    @foreach ($rows as $r)<td>{{ $rp($r['biayaUsaha'] + $r['pribadi']) }}</td>@endforeach
                    <td>{{ $rp($rows->sum('biayaUsaha') + $rows->sum('pribadi')) }}</td>
                </tr>
                @php $hasil = fn ($r) => $r['penjualan'] - $r['modal'] - $r['biayaUsaha'] - $r['pribadi']; @endphp
                <tr class="total">
                    <td>HASIL (Margin − Total pengeluaran)</td>
                    @foreach ($rows as $r)<td class="{{ $hasil($r) >= 0 ? 'rk-green' : 'rk-red' }}">{{ $rp($hasil($r)) }}</td>@endforeach
                    <td class="{{ $rows->sum($hasil) >= 0 ? 'rk-green' : 'rk-red' }}">{{ $rp($rows->sum($hasil)) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
    <div class="rk-note">
        Gaji kurir, sewa ruko, dan kontrak pangkalan yang dibayar tanggal 1–10 dihitung ke bulan sebelumnya. Pengeluaran lain mengikuti periode saat dicatat.
        @if ($biayaSebelumnya > 0)
            {{ $rp($biayaSebelumnya) }} milik bulan sebelum pencatatan dimulai, jadi tidak ikut dihitung.
        @endif
    </div>
</div>
@endsection
