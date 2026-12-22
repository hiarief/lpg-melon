@extends('layouts.app')
@section('title', 'Beranda')
@section('content')

@php $rp = fn ($n) => ($n < 0 ? '− ' : '').'Rp '.number_format(abs($n), 0, ',', '.'); @endphp

<div class="page-header-row">
    <div>
        <h1 class="page-title">🏠 Beranda</h1>
        <div class="kpi-sub">{{ $period->label }}{{ $period->status === 'closed' ? ' (sudah ditutup)' : '' }}</div>
    </div>
    @if ($period->status === 'open')
        <a href="{{ route('distributions.create', ['period_id' => $period->id]) }}" class="btn-primary btn-sm">+ Distribusi</a>
    @endif
</div>

<div class="kpi-grid">
    <a class="kpi-card" href="{{ route('periods.show', $period) }}">
        <span class="kpi-label">📦 Stok tabung</span>
        <span class="kpi-value {{ $stock < 0 ? 'rk-red' : '' }}">{{ number_format($stock, 0, ',', '.') }}</span>
        <span class="kpi-sub">Terjual hari ini: {{ number_format($soldToday, 0, ',', '.') }}</span>
    </a>
    <a class="kpi-card" href="{{ route('distributions.compare') }}">
        <span class="kpi-label">📈 {{ $profit['untung'] >= 0 ? 'Untung' : 'Rugi' }} bulan ini</span>
        <span class="kpi-value {{ $profit['untung'] >= 0 ? 'rk-green' : 'rk-red' }}">{{ $rp(abs($profit['untung'])) }}</span>
        <span class="kpi-sub">{{ number_format($profit['qty'], 0, ',', '.') }} tabung terjual{{ $profit['belumGaji'] ? '. Belum final: gaji belum dicatat' : '' }}</span>
    </a>
    <a class="kpi-card" href="{{ route('cashflow.index', ['period_id' => $period->id]) }}">
        <span class="kpi-label">💵 Kas</span>
        <span class="kpi-value {{ $cash < 0 ? 'rk-red' : '' }}">{{ $rp($cash) }}</span>
    </a>
    <a class="kpi-card" href="{{ route('transfer.index', ['period_id' => $period->id]) }}">
        <span class="kpi-label">🏦 Penampung</span>
        <span class="kpi-value {{ $penampung < 0 ? 'rk-red' : '' }}">{{ $rp($penampung) }}</span>
    </a>
    <a class="kpi-card" href="{{ route('savings.index', ['period_id' => $period->id]) }}">
        <span class="kpi-label">💰 Tabungan</span>
        <span class="kpi-value">{{ $rp($savings) }}</span>
    </a>
    <a class="kpi-card" href="{{ route('customers.index') }}">
        <span class="kpi-label">👥 Utang pelanggan</span>
        <span class="kpi-value {{ $debts->sum() > 0 ? 'rk-red' : 'rk-green' }}">{{ $rp($debts->sum()) }}</span>
        <span class="kpi-sub">{{ $debts->count() }} pelanggan, semua bulan</span>
    </a>
</div>

<div class="rk-card">
    <div class="rk-head">DO yang harus dibayar ke agen</div>
    <div class="rk-scroll">
        <table class="rk-table">
            <thead><tr><th>Pangkalan</th><th>Tanggal DO</th><th>Tabung</th><th>Sisa bayar</th></tr></thead>
            <tbody>
                @forelse ($unpaidDos as $do)
                    <tr>
                        <td>{{ $do->outlet->name ?? '-' }}</td>
                        <td>{{ $do->do_date->format('d/m/Y') }}</td>
                        <td>{{ number_format($do->qty, 0, ',', '.') }}</td>
                        <td class="rk-red">{{ $rp($do->remainingAmount()) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="rk-green">Semua DO sudah lunas.</td></tr>
                @endforelse
                @if ($unpaidDos->isNotEmpty())
                    <tr class="total"><td colspan="2">TOTAL</td><td>{{ number_format($unpaidDos->sum('qty'), 0, ',', '.') }}</td><td class="rk-red">{{ $rp($unpaidDoValue) }}</td></tr>
                @endif
            </tbody>
        </table>
    </div>
</div>

<div class="rk-card">
    <div class="rk-head">Utang pelanggan terbesar</div>
    <div class="rk-scroll">
        <table class="rk-table">
            <thead><tr><th>Pelanggan</th><th>Utang</th></tr></thead>
            <tbody>
                @forelse ($topDebtors as $c)
                    <tr><td><a href="{{ route('customers.show', $c) }}" class="section-link">{{ $c->name }}</a></td><td class="rk-red">{{ $rp($debts[$c->id]) }}</td></tr>
                @empty
                    <tr><td colspan="2" class="rk-green">Tidak ada utang pelanggan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
