@extends('layouts.app')
@section('title', 'Ringkasan')
@section('content')


@php
/* ════════════════════════════════════════════════════
   DATA AGGREGATION — kompilasi semua modul
════════════════════════════════════════════════════ */

/* ── Stok ── */
$totalDoQty       = $totalDoQty ?? 0;
$totalCarryoverQty= $totalCarryoverQty ?? 0;
$totalDistQty     = $totalDistQty ?? 0;
$stockSisa        = $period->opening_stock + $totalDoQty - $totalDistQty;

/* ── Penjualan & Margin ── */
$totalSales       = $totalSales ?? 0;
$totalModal       = $totalDistQty * 16000;
$grossMargin      = $totalSales - $totalModal;

/* ── Cashflow Harian ── */
$totalIncome      = $totalIncome ?? 0;
$totalExpense     = $totalExpense ?? 0;
$totalDepositsKas = $totalDeposits ?? 0;
$totalAdminFees   = $totalAdminFees ?? 0;
$openingCash      = $period->opening_cash ?? 0;
$netKas           = $openingCash + $totalIncome - $totalExpense - $totalDepositsKas - $totalAdminFees;
$rasioOperasional = $totalIncome > 0 ? round($totalExpense / $totalIncome * 100, 1) : 0;

/* ── Transfer & Setoran ── */
$totalDeposited   = $totalDeposited ?? 0;
$totalTransferred = $totalTransferred ?? 0;
$totalAdmin       = $totalAdminFees ?? 0;
$openingPenampung = $period->opening_penampung ?? 0;
$penampungNow     = $openingPenampung + $totalDeposited - $totalTransferred;
$utilisasi        = $totalDeposited > 0 ? round($totalTransferred / $totalDeposited * 100) : 0;

/* ── DO Agen ── */
$piutangDOTotal   = $piutangDOTotal ?? 0; // total piutang ke agen (baru + carry-over)
$rasioLunasDO     = $grandDoValue > 0 ? round($grandBayarDO / $grandDoValue * 100, 1) : 0;

/* ── Distribusi Harian ── */
$allQtyDist       = $allQtyDist ?? $totalDistQty;
$totalTagihanDist = $totalTagihanDist ?? $totalSales;
$totalKasDiterima = $totalKasDiterima ?? $totalIncome;
$piutangDist      = $piutangDist ?? ($totalTagihanDist - $totalKasDiterima);
$rasioLunasDist   = $totalTagihanDist > 0 ? round($totalKasDiterima / $totalTagihanDist * 100, 1) : 0;

/* ── Distribusi Kontrak ── */
$contractSaldoBersih = $contractSaldoBersih ?? 0; // total saldo ke customer kontrak
$contractPiutang     = $contractPiutang ?? 0;     // piutang dari customer kontrak

/* ── Total piutang semua ── */
$totalPiutangAll   = $piutangDOTotal + $piutangDist + ($contractPiutang ?? 0);
$totalSurplus      = $totalSurplus ?? 0;
$totalSurplusAll   = $totalSurplusAll ?? $totalSurplus;

/* ── Gaji Kurir ── */
$gajiKurirTotal    = array_sum(array_column($courierWages ?? [], 'wage'));

/* ── Indikator ── */
$rasioAdmin        = $totalDeposited > 0 ? round($totalAdmin / $totalDeposited * 100, 2) : 0;
$utilisasiBar      = $totalDeposited > 0 ? min(round($totalTransferred / ($openingPenampung + $totalDeposited) * 100), 100) : 0;
$piutangPct        = ($piutangDOTotal + $totalTransferred) > 0 ? round($piutangDOTotal / ($piutangDOTotal + $totalTransferred) * 100) : 0;

/* ── Proyeksi ── */
$pred              = $pred ?? [];
$predKas           = $pred['predKas'] ?? null;
$remainDays        = $pred['remainDays'] ?? 0;
@endphp

<div class="sum-page">

{{-- ══ PAGE HEADER ══ --}}
<div class="page-top">
    <div class="page-title">📊 Ringkasan Lengkap</div>
    <div class="u-d-flex u-ai-center u-gap-6px u-fxw-wrap">
        <form method="GET" action="{{ route('summary.index') }}">
            <select name="period_id" onchange="this.form.submit()" class="period-select">
                @foreach ($periods as $p)
                    <option value="{{ $p->id }}" {{ $p->id == $period->id ? 'selected' : '' }}>{{ $p->label }}</option>
                @endforeach
            </select>
        </form>
        @if($period->status === 'open')
            <span class="badge badge-green">🟢 Buka</span>
        @else
            <span class="badge u-bg-subtle u-c-text2">🔒 Tutup</span>
        @endif
        <a href="{{ route('export', ['period_id' => $period->id]) }}" class="export-btn">⬇ Export</a>
    </div>
</div>

{{-- ══ KPI UTAMA 4 KOLOM ══ --}}
<div class="metric-grid-4 u-mb-14px">
    <div class="metric-card c-orange">
        <div class="metric-label">DO Masuk</div>
        <div class="metric-value orange">{{ number_format($totalDoQty, 0, ',', '.') }}</div>
        <div class="metric-sub">tabung dari agen</div>
        @if($totalCarryoverQty > 0)
            <div class="metric-note">+{{ number_format($totalCarryoverQty, 0, ',', '.') }} carry-over</div>
        @endif
    </div>
    <div class="metric-card c-blue">
        <div class="metric-label">Distribusi</div>
        <div class="metric-value blue">{{ number_format($totalDistQty, 0, ',', '.') }}</div>
        <div class="metric-sub">tabung ke customer</div>
    </div>
    <div class="metric-card c-green">
        <div class="metric-label">Stok Sisa</div>
        <div class="metric-value {{ $stockSisa >= 0 ? 'green' : 'red' }}">{{ number_format($stockSisa, 0, ',', '.') }}</div>
        <div class="metric-sub">{{ number_format($period->opening_stock, 0, ',', '.') }}+{{ number_format($totalDoQty, 0, ',', '.') }}-{{ number_format($totalDistQty, 0, ',', '.') }}</div>
    </div>
    <div class="metric-card c-purple">
        <div class="metric-label">Gross Margin</div>
        <div class="metric-value {{ $grossMargin >= 0 ? 'purple' : 'red' }}">Rp {{ number_format($grossMargin, 0, ',', '.') }}</div>
        <div class="metric-sub">Penjualan - Modal</div>
    </div>
</div>

{{-- ══════════════════════════════════════════════════
     SEKSI 1 — CASHFLOW HARIAN (KOMPREHENSIF)
══════════════════════════════════════════════════ --}}
<div class="sec-divider">
    <span class="sec-divider-title">💸 Cashflow Harian</span>
    <span class="sec-divider-line"></span>
    <a href="{{ route('cashflow.index', ['period_id' => $period->id]) }}" class="u-fs-10px u-c-melon-dark u-td-none u-ws-nowrap">Detail →</a>
</div>

<div class="metric-grid u-mb-10px">
    <div class="metric-card c-green">
        <div class="metric-label">Kas Diterima</div>
        <div class="metric-value green u-fs-14px">Rp {{ number_format($totalIncome, 0, ',', '.') }}</div>
        <div class="metric-sub">penjualan gas riil</div>
    </div>
    <div class="metric-card c-red">
        <div class="metric-label">Pengeluaran Ops</div>
        <div class="metric-value red u-fs-14px">Rp {{ number_format($totalExpense, 0, ',', '.') }}</div>
        <div class="metric-sub">rasio {{ $rasioOperasional }}% dari kas masuk</div>
    </div>
    <div class="metric-card c-blue">
        <div class="metric-label">Saldo KAS (Fisik)</div>
        <div class="metric-value {{ $netKas >= 0 ? 'amber' : 'red' }} u-fs-14px">Rp {{ number_format($netKas, 0, ',', '.') }}</div>
        <div class="metric-sub">uang di tangan saat ini</div>

    </div>
    <div class="metric-card c-amber">
        <div class="metric-label">Prediksi Saldo Akhir</div>
        @if($predKas !== null)
        <div class="metric-value {{ $predKas >= 0 ? 'green' : 'red' }} u-fs-14px">Rp {{ number_format(round($predKas), 0, ',', '.') }}</div>
        <div class="metric-sub">{{ $remainDays }} hari lagi · keyakinan {{ $pred['confidence'] ?? 0 }}%</div>
        @else
        <div class="metric-value green u-fs-14px">✓ Akhir Bulan</div>
        <div class="metric-sub">realisasi sudah penuh</div>
        @endif
    </div>
</div>

<div class="s-card">
    <div class="s-card-header">Rekapitulasi Cashflow Periode Ini</div>
    <div class="cf-row bg-green">
        <div class="cf-label bold">Saldo Awal KAS</div>
        <div class="cf-amount green">Rp {{ number_format($openingCash, 0, ',', '.') }}</div>
    </div>
    <div class="cf-row bg-green">
        <div class="cf-label bold">Total Kas Diterima (Penjualan)</div>
        <div class="cf-amount green">+ Rp {{ number_format($totalIncome, 0, ',', '.') }}</div>
    </div>
    <div class="cf-row">
        <div class="cf-label bold">Total Pengeluaran Operasional</div>
        <div class="cf-amount red">− Rp {{ number_format($totalExpense, 0, ',', '.') }}</div>
    </div>
    @foreach(($expensesByCategory ?? []) as $cat => $val)
    @if($val > 0)
    <div class="cf-row u-bg-subtle">
        <div class="cf-label indent">{{ \App\Models\DailyExpense::$categoryLabels[$cat] ?? $cat }}</div>
        <div class="cf-amount gray">Rp {{ number_format($val, 0, ',', '.') }}</div>
    </div>
    @endif
    @endforeach
    <div class="cf-row bg-blue">
        <div class="cf-label bold">TF ke Rekening Penampung</div>
        <div class="cf-amount blue">− Rp {{ number_format($totalDepositsKas, 0, ',', '.') }}</div>
    </div>
    <div class="cf-row u-bg-subtle">
        <div class="cf-label indent">└ Termasuk Admin TF</div>
        <div class="cf-amount gray">Rp {{ number_format($totalAdminFees, 0, ',', '.') }}</div>
    </div>
    <div class="cf-row net">
        <div class="cf-label bold u-fs-13px">Saldo KAS Saat Ini</div>
        <div class="cf-net-amount {{ $netKas >= 0 ? 'green' : 'red' }} {{ $netKas >= 0 ? 'u-c-melon-dark' : 'u-c-danger' }}">
            Rp {{ number_format($netKas, 0, ',', '.') }}
        </div>
    </div>
    @if($gajiKurirTotal > 0)
    <div class="cf-row bg-yellow">
        <div>
            <div class="cf-label bold u-c-orange-ink">Kewajiban Gaji Kurir (belum dibayar)</div>
            <div class="u-fs-10px u-c-orange u-mt-2px">Dibayar tgl 1 bulan depan</div>
        </div>
        <div class="cf-amount u-c-orange-ink">Rp {{ number_format($gajiKurirTotal, 0, ',', '.') }}</div>
    </div>
    @endif
</div>

{{-- Gross Margin & Biaya --}}
<div class="s-card">
    <div class="s-card-header">Rekapitulasi Margin Bulan Ini</div>
    <div class="cf-row bg-green">
        <div class="cf-label bold">Total Penjualan Bruto</div>
        <div class="cf-amount green">Rp {{ number_format($totalSales, 0, ',', '.') }}</div>
    </div>
    <div class="cf-row">
        <div class="cf-label">Modal Gas ({{ number_format($totalDistQty, 0, ',', '.') }} tab × Rp 16.000)</div>
        <div class="cf-amount red">− Rp {{ number_format($totalModal, 0, ',', '.') }}</div>
    </div>
    <div class="cf-row bg-purple">
        <div class="cf-label bold">Gross Margin</div>
        <div class="cf-amount purple">Rp {{ number_format($grossMargin, 0, ',', '.') }}</div>
    </div>
    <div class="cf-row">
        <div class="cf-label bold">Pengeluaran Operasional</div>
        <div class="cf-amount red">− Rp {{ number_format($totalExpense, 0, ',', '.') }}</div>
    </div>
    @if($gajiKurirTotal > 0)
    <div class="cf-row">
        <div class="cf-label">Gaji Kurir (estimasi)</div>
        <div class="cf-amount red">− Rp {{ number_format($gajiKurirTotal, 0, ',', '.') }}</div>
    </div>
    @endif
    <div class="cf-row net">
        @php $netMargin = $grossMargin - $totalExpense - $gajiKurirTotal; @endphp
        <div class="cf-label bold u-fs-13px">Net Margin Operasional</div>
        <div class="cf-net-amount {{ $netMargin >= 0 ? 'green' : 'red' }} {{ $netMargin >= 0 ? 'u-c-melon-dark' : 'u-c-danger' }}">
            Rp {{ number_format($netMargin, 0, ',', '.') }}
        </div>
    </div>
</div>

{{-- ══════════════════════════════════════════════════
     SEKSI 2 — TRANSFER & SETORAN
══════════════════════════════════════════════════ --}}
<div class="sec-divider">
    <span class="sec-divider-title">🏦 Transfer &amp; Setoran</span>
    <span class="sec-divider-line"></span>
    <a href="{{ route('transfer.index', ['period_id' => $period->id]) }}" class="u-fs-10px u-c-melon-dark u-td-none u-ws-nowrap">Detail →</a>
</div>

{{-- Flow Strip --}}
<div class="tf-flow-strip">
    <div class="tf-flow-node u-bg-info-soft">
        <div class="tf-flow-label u-c-violet">Awal</div>
        <div class="tf-flow-val u-c-info">{{ number_format(round($openingPenampung/1000), 0, ',', '.') }}k</div>
    </div>
    <div class="tf-flow-sep">+</div>
    <div class="tf-flow-node u-bg-melon-50">
        <div class="tf-flow-label u-c-melon-deep">Setoran</div>
        <div class="tf-flow-val u-c-melon-dark">{{ number_format(round($totalDeposited/1000), 0, ',', '.') }}k</div>
    </div>
    <div class="tf-flow-sep">−</div>
    <div class="tf-flow-node u-bg-subtle">
        <div class="tf-flow-label u-c-danger">Transfer</div>
        <div class="tf-flow-val u-c-danger">{{ number_format(round($totalTransferred/1000), 0, ',', '.') }}k</div>
    </div>
    <div class="tf-flow-sep">=</div>
    <div class="tf-flow-node u-bg-info-soft u-bdl-2px_solid_info">
        <div class="tf-flow-label u-c-violet">Saldo</div>
        <div class="tf-flow-val {{ $penampungNow >= 0 ? 'u-c-info' : 'u-c-danger' }}">{{ number_format(round($penampungNow/1000), 0, ',', '.') }}k</div>
    </div>
</div>

<div class="metric-grid u-mb-10px">
    <div class="metric-card c-green">
        <div class="metric-label">Total Setoran Kurir</div>
        <div class="metric-value green u-fs-14px">Rp {{ number_format($totalDeposited, 0, ',', '.') }}</div>
        <div class="metric-sub">masuk ke rek penampung</div>
    </div>
    <div class="metric-card c-red">
        <div class="metric-label">TF ke Rek Utama</div>
        <div class="metric-value red u-fs-14px">Rp {{ number_format($totalTransferred, 0, ',', '.') }}</div>
        <div class="metric-sub">utilisasi {{ $utilisasi }}% dari setoran</div>
    </div>
    <div class="metric-card c-blue">
        <div class="metric-label">Saldo Penampung</div>
        <div class="metric-value {{ $penampungNow >= 0 ? 'orange' : 'red' }} u-fs-14px">Rp {{ number_format($penampungNow, 0, ',', '.') }}</div>
        <div class="metric-sub">saldo rekening saat ini</div>
    </div>
    <div class="metric-card c-amber">
        <div class="metric-label">Total Admin TF</div>
        <div class="metric-value amber u-fs-14px">{{ $totalAdmin > 0 ? 'Rp '.number_format($totalAdmin, 0, ',', '.') : '—' }}</div>
        <div class="metric-sub">rasio {{ $rasioAdmin }}% dari setoran</div>
    </div>
</div>

{{-- Indikator Transfer --}}
<div class="s-card">
    <div class="s-card-header">Indikator Kesehatan Rekening Penampung</div>
    <div class="u-p-12px_14px">
        @foreach([
            ['Utilisasi penampung', $utilisasi.'%', 'tersalurkan ke rek utama · ideal >80%', $utilisasi, $utilisasi>=80?'var(--melon)':'var(--c-warn)'],
            ['Rasio admin TF', $rasioAdmin.'%', 'dari total setoran · ideal <0.5%', min($rasioAdmin*20,100), $rasioAdmin<0.5?'var(--melon)':'var(--c-warn)'],
            ['Piutang DO tersisa', $piutangPct.'%', 'belum terlunasi dari DO', $piutangPct, $piutangPct<20?'var(--melon)':($piutangPct<50?'var(--c-warn)':'var(--c-danger)')],
        ] as [$lbl,$val,$note,$bar,$col])
        <div class="ind-row">
            <div class="ind-meta">
                <div class="ind-title">{{ $lbl }}</div>
                <div class="ind-track"><div class="ind-fill v-w v-bg" style="--v-w:{{ $bar }}%;--v-bg:{{ $col }}"></div></div>
            </div>
            <div class="ind-right">
                <div class="ind-val v-c" style="--v-c:{{ $col }}">{{ $val }}</div>
                <div class="ind-note">{{ $note }}</div>
            </div>
        </div>
        @endforeach
        @if($totalSurplusAll > 0)
        <div class="u-bg-info-soft u-r-sm u-p-8px_10px u-fs-11px u-c-violet u-mt-4px">
            💰 Surplus tabungan tercatat: <strong>Rp {{ number_format($totalSurplusAll, 0, ',', '.') }}</strong>
        </div>
        @endif
    </div>
</div>

{{-- ══════════════════════════════════════════════════
     SEKSI 3 — DO AGEN
══════════════════════════════════════════════════ --}}
<div class="sec-divider">
    <span class="sec-divider-title">📦 DO Agen</span>
    <span class="sec-divider-line"></span>
    <a href="{{ route('do.index', ['period_id' => $period->id]) }}" class="u-fs-10px u-c-melon-dark u-td-none u-ws-nowrap">Detail →</a>
</div>

<div class="metric-grid u-mb-10px">
    <div class="metric-card c-orange">
        <div class="metric-label">Total DO Diterima</div>
        <div class="metric-value orange u-fs-14px">{{ number_format($totalDoQty, 0, ',', '.') }} tab</div>
        <div class="metric-sub">Rp {{ number_format($nilaiDoBaru, 0, ',', '.') }}</div>
    </div>
    <div class="metric-card c-green">
        <div class="metric-label">Terbayar ke Agen</div>
        <div class="metric-value green u-fs-14px">Rp {{ number_format($grandBayarDO, 0, ',', '.') }}</div>
        <div class="metric-sub">{{ $rasioLunasDO }}% dari nilai DO</div>
    </div>
    <div class="metric-card c-red">
        <div class="metric-label">Piutang ke Agen</div>
        <div class="metric-value {{ $piutangDOTotal > 0 ? 'red' : 'green' }} u-fs-14px">
            {{ $piutangDOTotal > 0 ? 'Rp '.number_format($piutangDOTotal, 0, ',', '.') : '✓ Lunas' }}
        </div>
        <div class="metric-sub">termasuk carry-over</div>
    </div>
    <div class="metric-card c-blue">
        <div class="metric-label">Carry-Over Qty</div>
        <div class="metric-value blue u-fs-14px">{{ number_format($totalCarryoverQty, 0, ',', '.') }} tab</div>
        <div class="metric-sub">piutang bawaan bln lalu</div>
    </div>
</div>

{{-- DO per Pangkalan --}}
<div class="s-card">
    <div class="s-card-header">DO per Pangkalan (Baru &amp; Carry-Over)</div>
    <div class="scroll-x">
        <table class="mob-table">
            <thead>
                <tr>
                    <th>Pangkalan</th>
                    <th class="r">DO Baru</th>
                    <th class="r">Carry</th>
                    <th class="r">Nilai</th>
                    <th class="r">Terbayar</th>
                    <th class="r u-c-danger">Piutang</th>
                </tr>
            </thead>
            <tbody>
                @foreach($outlets as $o)
                @php
                    $qty      = $doByOutlet[$o->id] ?? 0;
                    $qtyCarry = $doCarryoverByOutlet[$o->id] ?? 0;
                    $nilai         = $doNilaiByOutlet[$o->id] ?? 0;
                    $bayarOutlet   = $doBayarByOutlet[$o->id] ?? 0;
                    $piutangOutlet = $doPiutangByOutlet[$o->id] ?? 0;
                @endphp
                <tr>
                    <td class="bold">{{ $o->name }}</td>
                    <td class="r bold {{ $qty > 0 ? 'u-c-orange' : 'u-c-line' }}">{{ $qty > 0 ? number_format($qty, 0, ',', '.') : '-' }}</td>
                    <td class="r {{ $qtyCarry > 0 ? 'u-c-orange u-fs-10px' : 'u-c-line u-fs-10px' }}">{{ $qtyCarry > 0 ? number_format($qtyCarry, 0, ',', '.') : '-' }}</td>
                    <td class="r u-c-text2">{{ $nilai > 0 ? 'Rp '.number_format($nilai, 0, ',', '.') : '-' }}</td>
                    <td class="r u-c-melon-dark">{{ $bayarOutlet > 0 ? 'Rp '.number_format($bayarOutlet, 0, ',', '.') : '-' }}</td>
                    <td class="r bold {{ $piutangOutlet > 0 ? 'u-c-danger' : ($nilai > 0 ? 'u-c-melon-dark' : 'u-c-text3') }}">
                        {{ $piutangOutlet > 0 ? 'Rp '.number_format($piutangOutlet, 0, ',', '.') : ($nilai > 0 ? '✓' : '-') }}
                    </td>
                </tr>
                @endforeach
                <tr class="total-row">
                    <td>TOTAL</td>
                    <td class="r">{{ number_format($totalDoQty, 0, ',', '.') }}</td>
                    <td class="r muted">{{ $totalCarryoverQty > 0 ? number_format($totalCarryoverQty, 0, ',', '.') : '-' }}</td>
                    <td class="r">Rp {{ number_format($grandDoValue, 0, ',', '.') }}</td>
                    <td class="r">Rp {{ number_format($grandBayarDO, 0, ',', '.') }}</td>
                    <td class="r">{{ $piutangDOTotal > 0 ? 'Rp '.number_format($piutangDOTotal, 0, ',', '.') : '✓ Lunas' }}</td>
                </tr>
            </tbody>
        </table>
    </div>
    @if($prevUnpaidValue > 0)
    <div class="u-p-8px_14px u-fs-10px u-c-danger u-bdt-1px_solid_border">
        Kolom piutang termasuk sisa periode sebelumnya Rp {{ number_format($prevUnpaidValue, 0, ',', '.') }}, jadi bisa lebih besar dari nilai − terbayar.
    </div>
    @endif
    @if($totalCarryoverQty > 0)
    <div class="u-p-8px_14px u-fs-10px u-c-orange u-bg-warn-soft u-bdt-1px_solid_orange-line">
        ↩ {{ number_format($totalCarryoverQty, 0, ',', '.') }} tab carry-over = piutang bawaan bln lalu, sudah termasuk stok awal ({{ number_format($period->opening_stock, 0, ',', '.') }} tab)
    </div>
    @endif
</div>

{{-- ══════════════════════════════════════════════════
     SEKSI 4 — DISTRIBUSI HARIAN
══════════════════════════════════════════════════ --}}
<div class="sec-divider">
    <span class="sec-divider-title">🚚 Distribusi Harian</span>
    <span class="sec-divider-line"></span>
    <a href="{{ route('distributions.index', ['period_id' => $period->id]) }}" class="u-fs-10px u-c-melon-dark u-td-none u-ws-nowrap">Detail →</a>
</div>

<div class="metric-grid u-mb-10px">
    <div class="metric-card c-orange">
        <div class="metric-label">Total Distribusi</div>
        <div class="metric-value orange u-fs-14px">{{ number_format($allQtyDist, 0, ',', '.') }} tab</div>
        <div class="metric-sub">ke semua customer</div>
    </div>
    <div class="metric-card c-blue">
        <div class="metric-label">Total Tagihan</div>
        <div class="metric-value blue u-fs-14px">Rp {{ number_format($totalTagihanDist, 0, ',', '.') }}</div>
        <div class="metric-sub">dari distribusi bulan ini</div>
    </div>
    <div class="metric-card c-green">
        <div class="metric-label">Kas Diterima</div>
        <div class="metric-value green u-fs-14px">Rp {{ number_format($totalKasDiterima, 0, ',', '.') }}</div>
        <div class="metric-sub">{{ $rasioLunasDist }}% dari tagihan</div>
    </div>
    <div class="metric-card c-red">
        <div class="metric-label">Piutang Customer</div>
        <div class="metric-value {{ $piutangDist > 0 ? 'red' : 'green' }} u-fs-14px">
            {{ $piutangDist > 0 ? 'Rp '.number_format($piutangDist, 0, ',', '.') : '✓ Lunas' }}
        </div>
        <div class="metric-sub">belum terbayar customer</div>
    </div>
</div>

{{-- Penjualan per Customer --}}
<div class="s-card">
    <div class="s-card-header">
        <span>Penjualan per Customer</span>
        <span class="u-fs-10px u-fw-400 u-c-text3">★ = Kontrak</span>
    </div>
    <div class="scroll-x scroll-y">
        <table class="mob-table">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th class="r">Tabung</th>
                    <th class="r">Nilai</th>
                    <th class="r">Terbayar</th>
                    <th class="r">Piutang</th>
                    <th>Progres</th>
                </tr>
            </thead>
            <tbody>
                @foreach($salesByCustomer->sortByDesc('total_qty') as $s)
                @php
                    $piutangC = $s->total_value - $s->total_paid;
                    $pctC = $s->total_value > 0 ? round($s->total_paid / $s->total_value * 100) : 100;
                    $barC = $pctC >= 80 ? 'var(--melon)' : ($pctC >= 50 ? 'var(--c-warn)' : 'var(--c-danger)');
                @endphp
                <tr class="{{ $s->customer?->type === 'contract' ? 'highlight' : '' }}">
                    <td class="bold">
                        {{ $s->customer?->name ?? '-' }}
                        @if($s->customer?->type === 'contract') <span class="u-c-orange u-fs-10px"> ★</span> @endif
                    </td>
                    <td class="r bold">{{ number_format($s->total_qty, 0, ',', '.') }}</td>
                    <td class="r u-c-text2">Rp {{ number_format($s->total_value, 0, ',', '.') }}</td>
                    <td class="r bold {{ $s->total_paid < $s->total_value ? 'u-c-danger' : 'u-c-melon-dark' }}">
                        Rp {{ number_format($s->total_paid, 0, ',', '.') }}
                    </td>
                    <td class="r {{ $piutangC > 0 ? 'u-c-danger' : 'u-c-melon-dark' }} u-fw-600">
                        {{ $piutangC > 0 ? 'Rp '.number_format($piutangC, 0, ',', '.') : '✓' }}
                    </td>
                    <td class="u-minw-80px">
                        <div class="u-fs-10px u-c-text3 u-mb-3px">{{ $pctC }}%</div>
                        <div class="prog-track"><div class="prog-fill v-w v-bg" style="--v-w:{{ $pctC }}%;--v-bg:{{ $barC }}"></div></div>
                    </td>
                </tr>
                @endforeach
                @php
                    $ttlQty = $salesByCustomer->sum('total_qty');
                    $ttlVal = $salesByCustomer->sum('total_value');
                    $ttlPaid= $salesByCustomer->sum('total_paid');
                @endphp
                <tr class="total-row">
                    <td>TOTAL</td>
                    <td class="r">{{ number_format($ttlQty, 0, ',', '.') }}</td>
                    <td class="r">Rp {{ number_format($ttlVal, 0, ',', '.') }}</td>
                    <td class="r">Rp {{ number_format($ttlPaid, 0, ',', '.') }}</td>
                    <td class="r">{{ ($ttlVal-$ttlPaid)>0 ? 'Rp '.number_format($ttlVal-$ttlPaid, 0, ',', '.') : '✓ Lunas' }}</td>
                    <td></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

{{-- ══════════════════════════════════════════════════
     SEKSI 5 — DISTRIBUSI KONTRAK
══════════════════════════════════════════════════ --}}
@if(isset($contractCustomers) && $contractCustomers->count() > 0)
<div class="sec-divider">
    <span class="sec-divider-title">⭐ Distribusi Kontrak</span>
    <span class="sec-divider-line"></span>
    <a href="{{ route('contract-dist.index', ['period_id' => $period->id]) }}" class="u-fs-10px u-c-melon-dark u-td-none u-ws-nowrap">Detail →</a>
</div>

<div class="s-card">
    <div class="s-card-header">Ringkasan Customer Kontrak</div>
    <div class="u-p-12px_14px u-d-flex u-fxd-column u-gap-8px">
        @foreach($contractCustomers as $customer)
        @php
            $cd = $contracts[$customer->id];
            $isFlat = $cd->isFlat();
            $saldoBersih = $cd->saldo_bersih ?? 0;
        @endphp
        <div class="u-bd-1px_solid_border u-r-sm u-overflow-hidden">
            <div class="{{ $isFlat ? 'u-bg-warn-soft' : 'u-bg-info-soft' }} u-p-8px_12px u-d-flex u-ai-center u-jc-space-between u-gap-8px u-fxw-wrap">
                <div>
                    <div class="u-fs-12px u-fw-600 {{ $isFlat ? 'u-c-orange-ink' : 'u-c-info-ink' }}">
                        ★ {{ $customer->name }}
                        <span class="u-fs-10px u-fw-400 {{ $isFlat ? 'u-c-orange' : 'u-c-info' }}">
                            — {{ $isFlat ? 'Flat Rp '.number_format($customer->outlet->contract_rate ?? 600000, 0, ',', '.').'/bln' : 'Per DO Rp '.number_format($customer->outlet->contract_rate ?? 1000, 0, ',', '.').'/tab' }}
                        </span>
                    </div>
                    <div class="u-fs-10px {{ $isFlat ? 'u-c-orange' : 'u-c-info' }} u-mt-2px">
                        {{ number_format($cd->total_qty, 0, ',', '.') }} tab · tagihan distribusi Rp {{ number_format($cd->tagihan_distribusi, 0, ',', '.') }} · setoran Rp {{ number_format($cd->total_setoran, 0, ',', '.') }}
                    </div>
                </div>
                <div class="u-ta-right">
                    @if($saldoBersih > 0)
                        <div class="u-fs-12px u-fw-600 u-c-danger">⚠ Kita bayar Rp {{ number_format($saldoBersih, 0, ',', '.') }}</div>
                        <div class="u-fs-10px u-c-danger-line">{{ $cd->sudah_diselesaikan ? '✓ Sudah diselesaikan' : 'Belum dibayarkan' }}</div>
                    @elseif($saldoBersih < 0)
                        <div class="u-fs-12px u-fw-600 u-c-orange">Masih kurang Rp {{ number_format(abs($saldoBersih), 0, ',', '.') }}</div>
                    @else
                        <div class="u-fs-12px u-fw-600 u-c-melon-dark">✓ Seimbang</div>
                    @endif
                </div>
            </div>
            <div class="u-p-8px_12px u-d-grid u-gtc-repeat_3_1fr u-gap-6px">
                @if($isFlat)
                <div>
                    <div class="u-fs-10px u-c-text3">Tabung ditinggalkan</div>
                    <div class="u-fs-11px u-fw-600 u-c-orange">{{ number_format($cd->qty_ditinggalkan, 0, ',', '.') }} tab → Rp {{ number_format($cd->nilai_ditinggalkan, 0, ',', '.') }}</div>
                </div>
                <div>
                    <div class="u-fs-10px u-c-text3">Kontrak flat</div>
                    <div class="u-fs-11px u-fw-600 u-c-orange-ink">Rp {{ number_format($cd->tagihan_kontrak, 0, ',', '.') }}</div>
                </div>
                <div>
                    <div class="u-fs-10px u-c-text3">Sisa kewajiban kontrak</div>
                    @php $sisaKon = $cd->sisaKontrakAngga(); @endphp
                    <div class="u-fs-11px u-fw-600 {{ $sisaKon > 0 ? 'u-c-orange' : 'u-c-melon-dark' }}">
                        {{ $sisaKon > 0 ? 'Rp '.number_format($sisaKon, 0, ',', '.') : '✓ Lunas' }}
                    </div>
                </div>
                @else
                <div>
                    <div class="u-fs-10px u-c-text3">Piutang distribusi</div>
                    @php $piutangDist2 = $cd->piutangDistribusiSukmedi(); @endphp
                    <div class="u-fs-11px u-fw-600 {{ $piutangDist2 > 0 ? 'u-c-orange' : 'u-c-melon-dark' }}">
                        {{ $piutangDist2 > 0 ? 'Rp '.number_format($piutangDist2, 0, ',', '.') : '✓ Lunas' }}
                    </div>
                </div>
                <div>
                    <div class="u-fs-10px u-c-text3">Hak kontrak DO</div>
                    <div class="u-fs-11px u-fw-600 u-c-info">Rp {{ number_format($cd->tagihan_kontrak, 0, ',', '.') }}</div>
                </div>
                <div>
                    <div class="u-fs-10px u-c-text3">Saldo bersih</div>
                    <div class="u-fs-11px u-fw-600 {{ $saldoBersih > 0 ? 'u-c-danger' : ($saldoBersih < 0 ? 'u-c-orange' : 'u-c-melon-dark') }}">
                        @if($saldoBersih > 0) +Rp {{ number_format($saldoBersih, 0, ',', '.') }} (bayar ke dia)
                        @elseif($saldoBersih < 0) Rp {{ number_format(abs($saldoBersih), 0, ',', '.') }} (dia masih kurang)
                        @else ✓ Rp 0 @endif
                    </div>
                </div>
                @endif
            </div>
            @if($cd->is_cutoff)
            <div class="u-bg-subtle u-p-6px_12px u-fs-10px u-c-melon-dark u-bdt-1px_solid_border">
                ✓ Cutoff {{ $cd->cutoff_date?->format('d/m/Y') }}
            </div>
            @endif
        </div>
        @endforeach
    </div>
</div>
@endif

{{-- ══════════════════════════════════════════════════
     SEKSI 6 — REKENING PENAMPUNG
══════════════════════════════════════════════════ --}}
<div class="sec-divider">
    <span class="sec-divider-title">🏦 Rekening Penampung</span>
    <span class="sec-divider-line"></span>
</div>

<div class="s-card">
    <div class="s-card-header">Posisi Rekening Penampung</div>
    <div class="penampung-grid">
        <div class="penampung-cell">
            <div class="penampung-label">Saldo Awal</div>
            <div class="penampung-value">Rp {{ number_format($openingPenampung, 0, ',', '.') }}</div>
        </div>
        <div class="penampung-cell">
            <div class="penampung-label">Total Masuk (Setoran)</div>
            <div class="penampung-value green">+ Rp {{ number_format($totalDeposited, 0, ',', '.') }}</div>
        </div>
        <div class="penampung-cell u-gc-span_2">
            <div class="penampung-label">Total Keluar (TF Utama)</div>
            <div class="penampung-value red">− Rp {{ number_format($totalTransferred, 0, ',', '.') }}</div>
        </div>
        <div class="penampung-cell u-gc-span_2 u-bg-melon-50">
            <div class="penampung-label">Saldo Penampung Sekarang</div>
            <div class="penampung-value {{ $penampungNow >= 0 ? 'orange' : 'red' }} u-fs-20px">
                Rp {{ number_format($penampungNow, 0, ',', '.') }}
            </div>
            <div class="u-h-4px u-bg-border u-r-xs u-overflow-hidden u-m-6px_0_4px">
                <div style="--v-w:{{ $utilisasiBar }}%" class="u-h-100pc v-w u-bg-melon u-r-xs"></div>
            </div>
            <div class="u-fs-10px u-c-text3">Terpakai {{ $utilisasiBar }}% · Sisa {{ 100-$utilisasiBar }}%</div>
        </div>
    </div>
    @if($totalSurplusAll > 0)
    <div class="u-p-10px_14px u-bg-info-soft u-bdt-1px_solid_info-line">
        <div class="u-d-flex u-jc-space-between u-ai-center">
            <span class="u-fs-11px u-fw-600 u-c-violet">💰 Total Surplus / Tabungan</span>
            <span class="u-fs-14px u-fw-600 u-c-info">Rp {{ number_format($totalSurplusAll, 0, ',', '.') }}</span>
        </div>
    </div>
    @endif
</div>

{{-- ══════════════════════════════════════════════════
     SEKSI 7 — PIUTANG & KEWAJIBAN LENGKAP
══════════════════════════════════════════════════ --}}
<div class="sec-divider">
    <span class="sec-divider-title">⚠️ Piutang &amp; Kewajiban</span>
    <span class="sec-divider-line"></span>
</div>

{{-- Total piutang summary --}}
<div class="s-card">
    <div class="s-card-header">Total Piutang &amp; Kewajiban Periode Ini</div>
    <div class="cf-row">
        <div>
            <div class="cf-label bold">Piutang DO ke Agen</div>
            <div class="u-fs-10px u-c-text3">belum terbayar dari DO baru + carry-over</div>
        </div>
        <div class="cf-amount {{ $piutangDOTotal > 0 ? 'red' : 'green' }}">
            {{ $piutangDOTotal > 0 ? 'Rp '.number_format($piutangDOTotal, 0, ',', '.') : '✓ Lunas' }}
        </div>
    </div>
    <div class="cf-row">
        <div>
            <div class="cf-label bold">Piutang Customer (Distribusi)</div>
            <div class="u-fs-10px u-c-text3">belum dibayar customer dari distribusi</div>
        </div>
        <div class="cf-amount {{ $piutangDist > 0 ? 'red' : 'green' }}">
            {{ $piutangDist > 0 ? 'Rp '.number_format($piutangDist, 0, ',', '.') : '✓ Lunas' }}
        </div>
    </div>
    @if(isset($contractCustomers))
    @foreach($contractCustomers as $customer)
    @php $cd2 = $contracts[$customer->id]; $sb2 = $cd2->saldo_bersih ?? 0; @endphp
    @if($sb2 != 0)
    <div class="cf-row">
        <div>
            <div class="cf-label bold">Saldo Kontrak {{ $customer->name }}</div>
            <div class="u-fs-10px u-c-text3">{{ $sb2 > 0 ? 'kita yang bayar ke dia' : 'dia masih kurang' }}</div>
        </div>
        <div class="cf-amount {{ $sb2 > 0 ? 'red' : 'orange' }}">
            {{ $sb2 > 0 ? 'Bayar Rp '.number_format($sb2, 0, ',', '.') : 'Kurang Rp '.number_format(abs($sb2), 0, ',', '.') }}
        </div>
    </div>
    @endif
    @endforeach
    @endif
    @if($gajiKurirTotal > 0)
    <div class="cf-row bg-yellow">
        <div>
            <div class="cf-label bold">Gaji Kurir</div>
            <div class="u-fs-10px u-c-orange">Rp 500/tab · dibayar tgl 1 bulan depan</div>
        </div>
        <div class="cf-amount u-c-orange-ink">Rp {{ number_format($gajiKurirTotal, 0, ',', '.') }}</div>
    </div>
    @endif
    <div class="cf-row net">
        @php $totalKewajiban = $piutangDOTotal + $piutangDist + max($contractSaldoBersih ?? 0, 0) + $gajiKurirTotal; @endphp
        <div class="cf-label bold u-fs-13px">Total Kewajiban Belum Selesai</div>
        <div class="cf-net-amount {{ $totalKewajiban <= 0 ? 'green' : 'red' }} {{ $totalKewajiban > 0 ? 'u-c-danger' : 'u-c-melon-dark' }}">
            {{ $totalKewajiban > 0 ? 'Rp '.number_format($totalKewajiban, 0, ',', '.') : '✓ Semua Lunas' }}
        </div>
    </div>
</div>

<div class="s-card">
    <div class="s-card-header">Detail Piutang &amp; Kewajiban</div>

    {{-- DO Unpaid --}}
    @if(isset($unpaidDOs) && $unpaidDOs->count() > 0)
    <div class="debt-section">
        <div class="debt-section-title">DO Belum Lunas (periode ini)</div>
        @foreach($unpaidDOs as $udo)
        <div class="debt-row">
            <div class="debt-row-label">
                {{ $udo->outlet->name }}
                <span class="u-fs-10px u-c-text3"> · {{ $udo->do_date->format('d/m/Y') }} · {{ $udo->qty }} tab</span>
            </div>
            <div class="debt-row-amount red">Rp {{ number_format($udo->remainingAmount(), 0, ',', '.') }}</div>
        </div>
        @endforeach
        <div class="debt-total-row"><span>Subtotal</span><span class="u-c-danger">Rp {{ number_format($unpaidDoValue ?? 0, 0, ',', '.') }}</span></div>
    </div>
    @endif

    {{-- Carry-Over --}}
    @if(isset($prevUnpaidDOs) && $prevUnpaidDOs->count() > 0)
    <div class="debt-section u-bg-warn-soft">
        <div class="debt-section-title u-c-orange">DO periode sebelumnya</div>
        @foreach($prevUnpaidDOs as $udo)
        <div class="debt-row">
            <div class="debt-row-label u-c-orange-ink">[{{ $udo->period->label }}] {{ $udo->outlet->name }}</div>
            <div class="debt-row-amount orange">Rp {{ number_format($udo->remainingAmount(), 0, ',', '.') }}</div>
        </div>
        @endforeach
        <div class="debt-total-row"><span>Subtotal</span><span class="u-c-orange">Rp {{ number_format($prevUnpaidValue ?? 0, 0, ',', '.') }}</span></div>
    </div>
    @endif

    {{-- Kontrak --}}
    @if(isset($contractPayments) && $contractPayments->count() > 0)
    <div class="debt-section">
        <div class="debt-section-title">Kontrak Pangkalan</div>
        @foreach($contractPayments as $cp)
        <div class="contract-row">
            <div class="contract-row-top">
                <div>
                    <div class="contract-name">{{ $cp->outlet->name }}</div>
                    <div class="contract-type">{{ $cp->outlet->contract_type === 'per_do' ? '× DO' : 'Flat' }} · Rp {{ number_format($cp->calculated_amount, 0, ',', '.') }}</div>
                </div>
                <div class="u-d-flex u-ai-center u-gap-6px">
                    @if($cp->status === 'paid')
                        <span class="badge badge-green">✓ Lunas</span>
                    @else
                        <span class="badge badge-red">Belum</span>
                        @if($period->status === 'open')
                        <button type="button" class="link-btn" onclick="document.getElementById('cp-{{ $cp->id }}').classList.toggle('open')">Tandai</button>
                        @endif
                    @endif
                </div>
            </div>
            @if($period->status === 'open' && $cp->status !== 'paid')
            <div id="cp-{{ $cp->id }}" class="contract-form">
                <form method="POST" action="{{ route('contract-payments.update', $cp) }}">
                    @csrf @method('PUT')
                    <div class="form-row">
                        <div class="form-field"><label>Tgl Bayar</label><input type="date" name="paid_date" value="{{ date('Y-m-d') }}"></div>
                        <div class="form-field"><label>Nominal</label><input type="number" name="paid_amount" value="{{ $cp->calculated_amount }}"></div>
                        <button type="submit" class="form-submit">Simpan</button>
                    </div>
                </form>
            </div>
            @endif
        </div>
        @endforeach
        @if($period->status === 'open')
        <div class="u-mt-6px">
            <form method="POST" action="{{ route('contract-payments.recalc') }}">
                @csrf
                <input type="hidden" name="period_id" value="{{ $period->id }}">
                <button type="submit" class="link-btn-sm">↻ Recalculate Kontrak</button>
            </form>
        </div>
        @endif
    </div>
    @endif

    {{-- Gaji Kurir --}}
    @if(isset($courierWages) && count($courierWages) > 0)
    <div class="debt-section">
        <div class="debt-section-title">Gaji Kurir (Rp 500/tabung)</div>
        @foreach($courierWages as $cw)
        <div class="debt-row">
            <div class="debt-row-label">{{ $cw['name'] }} <span class="u-c-text3">({{ number_format($cw['qty'], 0, ',', '.') }} tab)</span></div>
            <div class="debt-row-amount indigo">Rp {{ number_format($cw['wage'], 0, ',', '.') }}</div>
        </div>
        @endforeach
        <div class="debt-total-row"><span>Total Gaji</span><span class="u-c-violet">Rp {{ number_format($gajiKurirTotal, 0, ',', '.') }}</span></div>
    </div>
    @endif

    {{-- External Debt --}}
    @if(isset($externalNet) && $externalNet > 0)
    <div class="debt-section">
        <div class="debt-section-title">Piutang External</div>
        <div class="u-bg-subtle u-r-sm u-p-10px_12px">
            <div class="u-d-flex u-jc-space-between u-fs-10px u-p-2px_0 u-c-text2">
                <span>Saldo Awal + Masuk</span>
                <span class="u-c-melon-dark">Rp {{ number_format($period->opening_external_debt + ($externalIn ?? 0), 0, ',', '.') }}</span>
            </div>
            <div class="u-d-flex u-jc-space-between u-fs-10px u-p-2px_0 u-c-text2">
                <span>Dibayar / Keluar</span>
                <span class="u-c-danger">− Rp {{ number_format($externalOut ?? 0, 0, ',', '.') }}</span>
            </div>
            <div class="u-d-flex u-jc-space-between u-p-6px_0_0 u-fs-11px u-fw-600 u-bdt-1px_solid_border u-mt-3px">
                <span>Saldo Piutang</span>
                <span>Rp {{ number_format($externalNet, 0, ',', '.') }}</span>
            </div>
        </div>
    </div>
    @endif
</div>

{{-- ══════════════════════════════════════════════════
     SEKSI 8 — REKOMENDASI & KESIMPULAN
══════════════════════════════════════════════════ --}}
<div class="sec-divider">
    <span class="sec-divider-title">💡 Rekomendasi</span>
    <span class="sec-divider-line"></span>
</div>

<div class="s-card">
    <div class="s-card-header">Analisis &amp; Rekomendasi Periode Ini</div>
    <div class="pill-box u-p-12px_14px">

        {{-- Stok --}}
        @if($stockSisa >= 0)
        <div class="pill pill-green"><span class="pill-icon">✓</span><span>Stok sisa <strong>{{ number_format($stockSisa, 0, ',', '.') }} tab</strong> — kondisi aman, tidak ada defisit stok.</span></div>
        @else
        <div class="pill pill-red"><span class="pill-icon">!</span><span>Stok defisit <strong>{{ number_format(abs($stockSisa), 0, ',', '.') }} tab</strong> — segera periksa catatan DO dan distribusi.</span></div>
        @endif

        {{-- Cashflow --}}
        @if($rasioOperasional < 25)
        <div class="pill pill-green"><span class="pill-icon">✓</span><span>Rasio biaya operasional <strong>{{ $rasioOperasional }}%</strong> — sangat efisien (ideal &lt;35%).</span></div>
        @elseif($rasioOperasional < 35)
        <div class="pill pill-green"><span class="pill-icon">✓</span><span>Rasio biaya operasional <strong>{{ $rasioOperasional }}%</strong> — masih dalam batas sehat.</span></div>
        @else
        <div class="pill pill-orange"><span class="pill-icon">⚠</span><span>Rasio biaya operasional <strong>{{ $rasioOperasional }}%</strong> — melebihi 35%, perlu efisiensi pengeluaran.</span></div>
        @endif

        {{-- Transfer utilisasi --}}
        @if($utilisasi >= 80)
        <div class="pill pill-green"><span class="pill-icon">✓</span><span>Utilisasi penampung <strong>{{ $utilisasi }}%</strong> — rekening penampung berputar sehat.</span></div>
        @else
        <div class="pill pill-orange"><span class="pill-icon">⚠</span><span>Utilisasi penampung <strong>{{ $utilisasi }}%</strong> — pertimbangkan mempercepat transfer ke rekening utama.</span></div>
        @endif

        {{-- Piutang DO --}}
        @if($piutangDOTotal > 0)
        <div class="pill {{ $piutangPct > 40 ? 'pill-red' : 'pill-orange' }}">
            <span class="pill-icon">{{ $piutangPct > 40 ? '!' : '⚠' }}</span>
            <span>Piutang DO ke agen <strong>Rp {{ number_format($piutangDOTotal, 0, ',', '.') }}</strong> ({{ $piutangPct }}%) — prioritaskan pelunasan sebelum penutupan periode.</span>
        </div>
        @else
        <div class="pill pill-green"><span class="pill-icon">✓</span><span>Semua piutang DO ke agen sudah terlunasi bulan ini.</span></div>
        @endif

        {{-- Piutang customer distribusi --}}
        @if($piutangDist > 0)
        @php $pctDistP = $totalTagihanDist > 0 ? round($piutangDist / $totalTagihanDist * 100) : 0; @endphp
        <div class="pill {{ $pctDistP > 30 ? 'pill-red' : 'pill-orange' }}">
            <span class="pill-icon">⚠</span>
            <span>Piutang customer distribusi <strong>Rp {{ number_format($piutangDist, 0, ',', '.') }}</strong> ({{ $pctDistP }}%) — pastikan penagihan sebelum periode tutup.</span>
        </div>
        @else
        <div class="pill pill-green"><span class="pill-icon">✓</span><span>Semua customer distribusi sudah lunas bulan ini.</span></div>
        @endif

        {{-- Saldo penampung --}}
        @if($penampungNow < 0)
        <div class="pill pill-red"><span class="pill-icon">!</span><span>Saldo rekening penampung <strong>negatif (Rp {{ number_format($penampungNow, 0, ',', '.') }})</strong> — segera cek transaksi masuk/keluar.</span></div>
        @endif

        {{-- Admin fee --}}
        @if($rasioAdmin < 0.5)
        <div class="pill pill-green"><span class="pill-icon">✓</span><span>Biaya admin TF <strong>{{ $rasioAdmin }}%</strong> — sangat wajar dari total setoran.</span></div>
        @else
        <div class="pill pill-orange"><span class="pill-icon">⚠</span><span>Biaya admin TF <strong>{{ $rasioAdmin }}%</strong> — pertimbangkan transfer batch untuk mengurangi frekuensi.</span></div>
        @endif

        {{-- Surplus --}}
        @if($totalSurplusAll > 0)
        <div class="pill pill-blue"><span class="pill-icon">i</span><span>Surplus <strong>Rp {{ number_format($totalSurplusAll, 0, ',', '.') }}</strong> tercatat — diakumulasi sebagai tabungan periode.</span></div>
        @endif

        {{-- Prediksi --}}
        @if($predKas !== null && $remainDays > 0)
        @if($predKas < 0)
        <div class="pill pill-red"><span class="pill-icon">!</span><span>Prediksi saldo KAS akhir bulan <strong>defisit Rp {{ number_format(abs($predKas), 0, ',', '.') }}</strong> — pantau pengeluaran dan pastikan setoran masuk tepat waktu.</span></div>
        @else
        <div class="pill pill-green"><span class="pill-icon">✓</span><span>Prediksi saldo KAS akhir bulan <strong>Rp {{ number_format($predKas, 0, ',', '.') }}</strong> — proyeksi aman.</span></div>
        @endif
        @endif

        {{-- Gaji kurir --}}
        @if($gajiKurirTotal > 0)
        <div class="pill pill-blue"><span class="pill-icon">i</span><span>Kewajiban gaji kurir (Rp 500/tab) diperkirakan <strong>Rp {{ number_format($gajiKurirTotal, 0, ',', '.') }}</strong> — pastikan saldo kas cukup untuk tgl 1 bulan depan.</span></div>
        @endif
    </div>
</div>

</div>{{-- end sum-page --}}
@endsection