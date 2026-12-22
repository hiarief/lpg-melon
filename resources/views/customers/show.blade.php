@extends('layouts.app')
@section('title', $customer->name)
@section('content')

@php $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.'); @endphp

<a href="{{ route('customers.index') }}" class="back-link-dox">← Daftar Pelanggan</a>
<div class="page-header-row u-mt-6px">
    <h1 class="page-title">👤 {{ $customer->name }}</h1>
</div>

<div class="rk-sum">
    <div class="rk-box"><small>Utang sekarang</small><b class="{{ $total > 0 ? 'rk-red' : 'rk-green' }}">{{ $rp($total) }}</b></div>
    <div class="rk-box"><small>Total tabung</small><b>{{ number_format($months->sum('qty'), 0, ',', '.') }}</b></div>
    <div class="rk-box"><small>Total belanja</small><b>{{ $rp($months->sum('value')) }}</b></div>
</div>

@if ($outstanding->isNotEmpty())
<div class="rk-card">
    <div class="rk-head">Belum lunas</div>
    <div class="rk-scroll">
        <table class="rk-table">
            <thead><tr><th>Tanggal</th><th>Tabung</th><th>Nilai</th><th>Sisa utang</th></tr></thead>
            <tbody>
                @foreach ($outstanding as $row)
                    <tr>
                        <td><a href="{{ route('distributions.index', ['period_id' => $row['dist']->period_id]) }}" class="section-link">{{ $row['dist']->dist_date->format('d/m/Y') }}</a></td>
                        <td>{{ number_format($row['dist']->qty, 0, ',', '.') }}</td>
                        <td>{{ $rp($row['dist']->totalValue()) }}</td>
                        <td class="rk-red">{{ $rp($row['sisa']) }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td colspan="3">TOTAL</td><td class="rk-red">{{ $rp($total) }}</td></tr>
            </tbody>
        </table>
    </div>
    <div class="rk-note">Kelebihan bayar di tanggal berikutnya sudah dipakai melunasi utang yang terlama.</div>
</div>
@endif

<div class="rk-card">
    <div class="rk-head">Per bulan</div>
    <div class="rk-scroll">
        <table class="rk-table">
            <thead><tr><th>Bulan</th><th>Tabung</th><th>Belanja</th><th>Dibayar</th></tr></thead>
            <tbody>
                @forelse ($months as $m)
                    <tr>
                        <td>{{ $m['period']->label }}</td>
                        <td>{{ number_format($m['qty'], 0, ',', '.') }}</td>
                        <td>{{ $rp($m['value']) }}</td>
                        <td>{{ $rp($m['paid']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">Belum pernah beli.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if ($history->isNotEmpty())
<div class="rk-card">
    <div class="rk-head">Riwayat ambil tabung</div>
    <div class="rk-scroll">
        <table class="rk-table">
            <thead><tr><th>Tanggal</th><th>Tabung</th><th>Harga</th><th>Nilai</th><th>Dibayar</th></tr></thead>
            <tbody>
                @foreach ($history as $d)
                    <tr>
                        <td>{{ $d->dist_date->format('d/m/Y') }}</td>
                        <td>{{ number_format($d->qty, 0, ',', '.') }}</td>
                        <td>{{ $rp($d->price_per_unit) }}</td>
                        <td>{{ $rp($d->totalValue()) }}</td>
                        <td class="{{ $d->remainingAmount() > 0 ? 'rk-red' : '' }}">{{ $rp($d->paid_amount) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if ($history->hasPages())
    <div class="rk-note u-d-flex u-jc-space-between">
        <span>@if ($history->previousPageUrl())<a href="{{ $history->previousPageUrl() }}" class="section-link">← Lebih baru</a>@endif</span>
        <span>@if ($history->nextPageUrl())<a href="{{ $history->nextPageUrl() }}" class="section-link">Lebih lama →</a>@endif</span>
    </div>
    @endif
</div>
@endif
@endsection
