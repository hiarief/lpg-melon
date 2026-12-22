@extends('layouts.app')
@section('title','Detail Periode — ' . $period->label)
@section('content')

{{-- Header --}}
<div class="u-mt-4px u-mb-14px">
    <a href="{{ route('periods.index') }}" class="back-link-dox">← Daftar Periode</a>
    <div class="u-d-flex u-ai-center u-jc-space-between u-gap-8px u-mt-6px u-fxw-wrap">
        <div>
            <div class="page-title">📅 {{ $period->label }}</div>
            @if($period->status === 'open')
            <span class="badge badge-green u-mt-4px">🟢 Periode Buka</span>
            @else
            <span class="badge u-bg-subtle u-c-text2 u-mt-4px">🔒 Tutup</span>
            @endif
        </div>
        @if($period->status === 'open')
        <div class="u-d-flex u-gap-8px u-fxw-wrap">
            <a href="{{ route('periods.edit', $period) }}" class="btn-secondary btn-sm">✏️ Edit</a>
            <form method="POST" action="{{ route('periods.close', $period) }}" onsubmit="return confirm('Tutup periode {{ $period->label }}? Setelah ditutup tidak bisa dibuka kembali.')">
                @csrf
                <button type="submit" class="btn-danger btn-sm">🔒 Tutup</button>
            </form>
        </div>
        @endif
    </div>
    @php $latest = \App\Models\Period::orderByDesc('year')->orderByDesc('month')->first(); @endphp
    @if($latest && $latest->id === $period->id)
    <form method="POST" action="{{ route('periods.destroy', $period) }}" class="u-mt-8px"onsubmit="return confirm('⚠️ HAPUS periode {{ $period->label }}?\n\nSEMUA data (DO, distribusi, cashflow, transfer, dll) akan terhapus permanen.\n\nYakin lanjutkan?')">
        @csrf @method('DELETE')
        <button type="submit" class="btn-danger btn-sm u-bg-none u-c-danger u-bdc-danger-line">🗑 Hapus Periode</button>
    </form>
    @endif
</div>

{{-- Parameter Awal --}}
<div class="s-card">
    <div class="s-card-header">📋 Parameter Awal Periode</div>
    <div class="u-p-12px_14px u-d-grid u-gtc-1fr_1fr u-gap-10px">
        <div class="u-bg-melon-50 u-r-sm u-p-10px_12px">
            <div class="u-fs-10px u-c-text3">Stok Awal</div>
            <div class="u-fs-20px u-fw-600 u-c-melon-dark">{{ number_format($period->opening_stock, 0, ',', '.') }}</div>
            <div class="u-fs-10px u-c-text3">tabung</div>
        </div>
        <div class="u-bg-subtle u-r-sm u-p-10px_12px">
            <div class="u-fs-10px u-c-text3">Saldo Kas Awal</div>
            <div class="u-fs-14px u-fw-600 u-c-ok-ink">Rp {{ number_format($period->opening_cash, 0, ',', '.') }}</div>
        </div>
        <div class="u-bg-info-soft u-r-sm u-p-10px_12px">
            <div class="u-fs-10px u-c-text3">Saldo Penampung Awal</div>
            <div class="u-fs-14px u-fw-600 u-c-violet">Rp {{ number_format($period->opening_penampung, 0, ',', '.') }}</div>
        </div>
        <div class="u-bg-subtle u-r-sm u-p-10px_12px">
            <div class="u-fs-10px u-c-text3">Piutang External Awal</div>
            <div class="u-fs-14px u-fw-600 u-c-violet">Rp {{ number_format($period->opening_external_debt, 0, ',', '.') }}</div>
            <a href="{{ route('external-debt.index', ['period_id' => $period->id]) }}" class="u-fs-10px u-c-violet">Lihat piutang →</a>
        </div>
        <div class="u-bg-subtle u-r-sm u-p-10px_12px u-gc-1_-1">
            <div class="u-fs-10px u-c-text3">DO Belum Lunas (bawaan)</div>
            <div class="u-fs-20px u-fw-600 u-c-danger">{{ number_format($period->opening_do_unpaid_qty, 0, ',', '.') }} <span class="u-fs-12px u-fw-400">tabung</span></div>
        </div>
    </div>
</div>

{{-- Metrik Utama --}}
<div class="u-d-grid u-gtc-1fr_1fr u-gap-10px u-mb-10px">
    <div class="card u-p-12px_14px u-bdt-3px_solid_orange">
        <div class="u-fs-10px u-c-text3">Total DO Masuk</div>
        <div class="u-fs-20px u-fw-600 u-c-orange">{{ number_format($stockIn, 0, ',', '.') }}</div>
        <div class="u-fs-10px u-c-text3">tabung</div>
        <a href="{{ route('do.index', ['period_id' => $period->id]) }}" class="u-fs-10px u-c-orange u-d-block u-mt-4px">Lihat DO →</a>
    </div>
    <div class="card u-p-12px_14px u-bdt-3px_solid_info">
        <div class="u-fs-10px u-c-text3">Total Distribusi</div>
        <div class="u-fs-20px u-fw-600 u-c-info">{{ number_format($stockOut, 0, ',', '.') }}</div>
        <div class="u-fs-10px u-c-text3">tabung terjual</div>
        <a href="{{ route('distributions.index', ['period_id' => $period->id]) }}" class="u-fs-10px u-c-info u-d-block u-mt-4px">Lihat →</a>
    </div>
    <div class="card u-p-12px_14px u-bdt-3px_solid_melon">
        <div class="u-fs-10px u-c-text3">Stok Sisa</div>
        @php $stockSisaCalc = $period->opening_stock + $stockIn - $stockOut; @endphp
        <div class="u-fs-20px u-fw-600 {{ $stockSisaCalc >= 0 ? 'u-c-melon-dark' : 'u-c-danger' }}">{{ number_format($stockSisa, 0, ',', '.') }}</div>
        <div class="u-fs-10px u-c-text3">= {{ $period->opening_stock }} + {{ $stockIn }} − {{ $stockOut }}</div>
    </div>
    <div class="card u-p-12px_14px u-bdt-3px_solid_violet">
        <div class="u-fs-10px u-c-text3">Total Penjualan</div>
        <div class="u-fs-16px u-fw-600 u-c-violet">Rp {{ number_format($totalSales, 0, ',', '.') }}</div>
        <div class="u-fs-10px u-c-text3">Modal: Rp {{ number_format($totalModal, 0, ',', '.') }}</div>
        <div class="u-fs-10px u-c-text3">Margin kotor: Rp {{ number_format($grossMargin, 0, ',', '.') }}</div>
    </div>
</div>

{{-- Rekening Penampung --}}
<div class="s-card">
    <div class="s-card-header u-d-flex u-jc-space-between">
        <span>🏦 Rekening Penampung</span>
        <a href="{{ route('transfer.index', ['period_id' => $period->id]) }}" class="section-link">Detail →</a>
    </div>
    <div class="u-p-12px_14px">
        <table class="mob-table">
            <tr>
                <td>Saldo Awal</td>
                <td class="r bold">Rp {{ number_format($period->opening_penampung, 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td>Total Setoran Kurir</td>
                <td class="r bold u-c-melon-dark">+ Rp {{ number_format($totalDeposited, 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td>Total Transfer ke Rek Utama</td>
                <td class="r bold u-c-danger">− Rp {{ number_format($totalTransferred, 0, ',', '.') }}</td>
            </tr>
            @if($totalWithdrawn > 0)
            <tr>
                <td>Pemakaian Penampung (di luar DO)</td>
                <td class="r bold u-c-danger">− Rp {{ number_format($totalWithdrawn, 0, ',', '.') }}</td>
            </tr>
            @endif
            <tr class="u-bg-melon-50">
                <td class="bold">Saldo Penampung Sekarang</td>
                <td class="r bold {{ $penampungBalance >= 0 ? 'u-c-orange' : 'u-c-danger' }}">Rp {{ number_format($penampungBalance, 0, ',', '.') }}</td>
            </tr>
        </table>
    </div>
</div>

{{-- Status DO --}}
<div class="s-card">
    <div class="s-card-header u-d-flex u-jc-space-between">
        <span>📦 Status Pembayaran DO</span>
        <a href="{{ route('do.index', ['period_id' => $period->id]) }}" class="section-link">Kelola →</a>
    </div>
    <div class="u-p-12px_14px">
        <div class="u-d-grid u-gtc-1fr_1fr_1fr u-gap-8px u-mb-10px">
            <div class="u-bg-subtle u-r-sm u-p-10px u-ta-center">
                <div class="u-fs-20px u-fw-600 u-c-ok-ink">{{ $doPaid }}</div>
                <div class="u-fs-10px u-c-text3">DO Lunas</div>
            </div>
            <div class="u-bg-warn-soft u-r-sm u-p-10px u-ta-center">
                <div class="u-fs-20px u-fw-600 u-c-orange">{{ $doPartial }}</div>
                <div class="u-fs-10px u-c-text3">DO Sebagian</div>
            </div>
            <div class="u-bg-subtle u-r-sm u-p-10px u-ta-center">
                <div class="u-fs-20px u-fw-600 u-c-danger">{{ $doUnpaid }}</div>
                <div class="u-fs-10px u-c-text3">Blm Lunas (tab)</div>
            </div>
        </div>
        @if($doUnpaid > 0)
        <div class="u-bg-subtle u-bd-1px_solid_danger-line u-r-sm u-p-10px_12px u-fs-11px u-c-danger">
            ⚠️ Masih ada <strong>{{ number_format($doUnpaid, 0, ',', '.') }} tabung</strong> DO yang belum dilunasi.
            Lunasi via <a href="{{ route('transfer.index', ['period_id' => $period->id]) }}" class="u-c-danger u-td-underline">Transfer</a>.
        </div>
        @else
        <div class="u-bg-subtle u-bd-1px_solid_ok-line u-r-sm u-p-10px_12px u-fs-11px u-c-ok-ink">
            ✅ Semua DO periode ini sudah lunas.
        </div>
        @endif
    </div>
</div>

@endsection
