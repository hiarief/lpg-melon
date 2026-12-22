@extends('layouts.app')
@section('title','Distribusi Harian')
@push('styles')
    <style>
        .kpi-grid { display:grid; grid-template-columns:repeat(2, 1fr); gap:10px; margin-bottom:14px; }
        @media (min-width:420px) { .kpi-grid { grid-template-columns:repeat(4, 1fr); } }
        .kpi-card {
            background: var(--surface);
            border: 0.5px solid var(--border);
            border-radius: var(--radius-sm);
            padding: 12px;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .kpi-label { font-size:10px; color:var(--text3); font-weight:500; }
        .kpi-value { font-size:18px; font-weight:700; line-height:1.1; }
        .kpi-sub   { font-size:10px; color:var(--text3); }
        .page-title { font-weight:700; }
        .mob-table th, .mob-table td { border: 1px solid rgba(0,0,0,.03); }
        .mob-table thead th { border-bottom: 1px solid rgba(0,0,0,.03); }
        .mob-table .total-row td { border-top: 1px solid rgba(0,0,0,.03); }
    </style>
@endpush
@section('content')

{{-- ── Shorthand aliases (tidak ada kalkulasi, hanya unpack dari controller) ── --}}
@php
    $s  = $summaryData;   // ringkasan KPI
@endphp

{{-- ══════════════════════════════════════════════════════════
    PAGE HEADER + BULK INPUT FORM
    (SATU x-data yang sama membungkus tombol toggle & form-nya,
     supaya showForm konsisten dan form benar-benar tersembunyi
     sampai tombol diklik — bukan dua scope Alpine terpisah)
══════════════════════════════════════════════════════════════ --}}
<div x-data="{
        showForm: false,
        date: '{{ date('Y-m-d') }}',
        courierId: '{{ $couriers->first()?->id }}',
        rows: [{ customer_id: '', qty: '', price_per_unit: 18000, payment_status: 'paid', paid_amount: '' }],
        addRow()    { this.rows.push({ customer_id: '', qty: '', price_per_unit: 18000, payment_status: 'paid', paid_amount: '' }) },
        removeRow(i){ if(this.rows.length > 1) this.rows.splice(i,1) },
        totalQty()   { return this.rows.reduce((s,r)=> s + (parseInt(r.qty)||0), 0) },
        totalNilai() { return this.rows.reduce((s,r)=> s + ((parseInt(r.qty)||0)*(parseInt(r.price_per_unit)||0)), 0) },
        totalBayar() {
            return this.rows.reduce((s,r)=> {
                const nilai = (parseInt(r.qty)||0)*(parseInt(r.price_per_unit)||0);
                const bayar = r.payment_status === 'paid' ? nilai : (parseInt(r.paid_amount)||0);
                return s + bayar;
            }, 0);
        },
        totalPiutang() { return this.totalNilai() - this.totalBayar(); }
    }">

    {{-- Header --}}
    <div class="page-header-row">
        <div class="page-header-left">
            <span class="page-title">🚚 Distribusi Harian</span>
            <form method="GET" action="{{ route('distributions.index') }}" class="inline-form">
                <select name="period_id" onchange="this.form.submit()" class="field-select field-select-inline">
                    @foreach($periods as $p)
                        <option value="{{ $p->id }}" {{ $p->id == $period->id ? 'selected' : '' }}>
                            {{ $p->label }}
                        </option>
                    @endforeach
                </select>
            </form>
        </div>

        @if($period->status === 'open')
            <div class="header-acts">
                <a href="{{ route('distributions.create', ['period_id' => $period->id]) }}"
                    class="btn-secondary btn-sm btn-warning-outline">
                        + Input 1 Baris
                </a>
                <button type="button" @click="showForm = !showForm" class="btn-primary btn-sm">+ Input Bulk</button>
            </div>
        @endif
    </div>

    {{-- Form bulk — x-show + x-cloak WAJIB ada supaya tersembunyi sejak render awal --}}
    <div x-show="showForm" x-cloak x-transition class="bulk-form">

        <div class="bulk-form-title">📋 Input Distribusi Bulk</div>

        <form method="POST" action="{{ route('distributions.bulk-store') }}">
            @csrf
            <input type="hidden" name="period_id" value="{{ $period->id }}">

            <div class="form-grid-2">
                <div>
                    <label class="field-label">Tanggal</label>
                    <input type="date" name="dist_date" x-model="date" class="field-input" required>
                </div>
                <div>
                    <label class="field-label">Kurir</label>
                    <select name="courier_id" x-model="courierId" class="field-select" required>
                        @foreach($couriers as $c)
                            <option value="{{ $c->id }}">{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="scroll-x mb-10">
                <table class="bulk-table">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th style="width:60px;text-align:center;">Qty</th>
                            <th style="width:100px;text-align:center;">Harga/Tab</th>
                            <th style="width:100px;">Status</th>
                            <th style="width:100px;text-align:center;">Bayar (Rp)</th>
                            <th style="width:28px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(row, i) in rows" :key="i">
                            <tr>
                                <td>
                                    <select :name="'rows['+i+'][customer_id]'" x-model="row.customer_id"
                                            class="field-select field-sm" required>
                                        <option value="">-- Customer --</option>
                                        @foreach($customers as $c)
                                            <option value="{{ $c->id }}">
                                                {{ $c->name }}{{ $c->type === 'contract' ? ' ★' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="text-center">
                                    <input type="number" :name="'rows['+i+'][qty]'" x-model="row.qty" min="1"
                                        class="field-input field-sm text-center" required>
                                </td>
                                <td>
                                    <input type="number" :name="'rows['+i+'][price_per_unit]'" x-model="row.price_per_unit" min="10000"
                                        class="field-input field-sm text-center">
                                </td>
                                <td>
                                    <select :name="'rows['+i+'][payment_status]'" x-model="row.payment_status"
                                            class="field-select field-sm">
                                        <option value="paid">Lunas</option>
                                        <option value="deferred">Tunda</option>
                                        <option value="partial">Sebagian</option>
                                    </select>
                                </td>
                                <td>
                                    <input type="number" :name="'rows['+i+'][paid_amount]'" x-model="row.paid_amount"
                                        :disabled="row.payment_status === 'paid'" min="0"
                                        :class="row.payment_status === 'paid' ? 'field-disabled-bg' : ''"
                                        class="field-input field-sm text-center">
                                </td>
                                <td class="text-center">
                                    <button type="button" @click="removeRow(i)" class="icon-remove-btn">×</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            {{-- Ringkasan total sebelum simpan --}}
            <div class="bulk-summary-box">
                <div>
                    <div class="bulk-summary-label">Total Qty</div>
                    <div class="bulk-summary-value text-blue-dark" x-text="totalQty().toLocaleString('id') + ' tab'"></div>
                </div>
                <div>
                    <div class="bulk-summary-label">Total Nilai</div>
                    <div class="bulk-summary-value text-blue-dark" x-text="'Rp ' + totalNilai().toLocaleString('id')"></div>
                </div>
                <div>
                    <div class="bulk-summary-label">Total Terbayar</div>
                    <div class="bulk-summary-value text-green" x-text="'Rp ' + totalBayar().toLocaleString('id')"></div>
                </div>
                <div>
                    <div class="bulk-summary-label">Sisa Piutang</div>
                    <div class="bulk-summary-value"
                        :class="totalPiutang() > 0 ? 'text-red' : 'text-green'"
                        x-text="totalPiutang() > 0 ? 'Rp ' + totalPiutang().toLocaleString('id') : '✓ Lunas semua'"></div>
                </div>
            </div>
            <div class="row-between">
                <button type="button" @click="addRow()" class="link-add-row">
                    + Tambah Baris
                </button>
                <button type="submit" class="btn-primary btn-sm">Simpan Semua</button>
            </div>
        </form>
    </div>
</div>

{{-- ══════════════════════════════════════════════════════════
    KONTEN LAIN (chart, tabel, dll) — TIDAK perlu Alpine sama
    sekali, jadi di luar x-data supaya render ringan sejak awal
    seperti halaman DO.
══════════════════════════════════════════════════════════════ --}}

{{-- ══════════════════════════════════════════════════════════
    CHART — ANALISIS DISTRIBUSI HARIAN
══════════════════════════════════════════════════════════ --}}
<div class="s-card">
    <div class="s-card-header row-between" style="flex-wrap:wrap;">
        <span>📈 Ringkasan Distribusi</span>
    </div>
    <div class="pad-sm">

        {{-- KPI chips --}}
        <div class="kpi-grid">
            <div class="kpi-card">
                <span class="kpi-label">Total Distribusi</span>
                <span class="kpi-value" style="color:#f10cfd;">{{ number_format($s['allQty']) }}</span>
                <span class="kpi-sub">bulan ini</span>
            </div>
            <div class="kpi-card">
                <span class="kpi-label">Stok Awal</span>
                <span class="kpi-value" style="color:#f80b0b;">{{ number_format($period->opening_stock) }}</span>
                <span class="kpi-sub">bulan lalu</span>
            </div>
            <div class="kpi-card">
                <span class="kpi-label">Total DO</span>
                <span class="kpi-value" style="color:#fd990c;">{{ number_format($totalDoQty) }}</span>
                <span class="kpi-sub">bulan ini</span>
            </div>
            <div class="kpi-card">
                <span class="kpi-label">Stok Tersedia</span>
                @php $stokTersedia = $period->opening_stock + $totalDoQty - $s['allQty']; @endphp
                <span class="kpi-value text-melon">{{ number_format($stokTersedia) }}</span>
                <span class="kpi-sub">{{ number_format($period->opening_stock) }}+{{ number_format($totalDoQty) }}-{{ number_format($s['allQty']) }}</span>
            </div>
            <div class="kpi-card">
                <span class="kpi-label">Avg / Hari Aktif</span>
                <span class="kpi-value text-blue">{{ $s['avgTabHar'] }} tab</span>
                <span class="kpi-sub">{{ $s['activeDays'] }} hari aktif</span>
            </div>
            <div class="kpi-card">
                <span class="kpi-label">Avg Harga / Tab</span>
                <span class="kpi-value" style="color:#7c3aed;">Rp {{ number_format($s['avgHargaC']) }}</span>
                <span class="kpi-sub">rata-rata bulan ini</span>
            </div>
            <div class="kpi-card {{ $s['piutang'] > 0 ? 'border-warn-red' : '' }}">
                <span class="kpi-label">Sisa Piutang</span>
                <span class="kpi-value {{ $s['piutang'] > 0 ? 'text-red' : 'text-melon' }}">
                    {{ $s['piutang'] > 0 ? 'Rp '.number_format($s['piutang']) : '✓ Lunas' }}
                </span>
                <span class="kpi-sub">belum terbayar</span>
            </div>
            <div class="kpi-card border-mint">
                <span class="kpi-label">Total Margin</span>
                <span class="kpi-value text-green">Rp {{ number_format($s['allMargin']) }}</span>
                <span class="kpi-sub">tagihan − HPP Rp16.000/tab</span>
            </div>
        </div>

    </div>
</div>

{{-- ══════════════════════════════════════════════════════════
    RINGKASAN DISTRIBUSI HARIAN
══════════════════════════════════════════════════════════ --}}

{{-- Ranking piutang per customer (dihitung di view karena butuh $customers + $customerTotals) --}}
@php
$rankPiutang = $customers->map(function ($c) use ($customerTotals) {
    $t = $customerTotals[$c->id] ?? ['qty' => 0, 'total_value' => 0, 'paid' => 0];
    $pctLunas = $t['total_value'] > 0 ? round($t['paid'] / $t['total_value'] * 100) : 100;
    return [
        'id'        => $c->id,
        'name'      => $c->name,
        'type'      => $c->type,
        'tagihan'   => $t['total_value'],
        'bayar'     => $t['paid'],
        'piutang'   => $t['total_value'] - $t['paid'],
        'qty'       => $t['qty'],
        'pct_lunas' => $pctLunas,
    ];
})->filter(fn($c) => $c['piutang'] > 0)->sortByDesc('piutang')->values();

@endphp

<div class="s-card">
    <div class="s-card-header">🏆 Ranking Piutang Customer</div>
    <div class="pad-sm">

        {{-- Ranking piutang --}}
        @if($rankPiutang->count() > 0)
        <div style="overflow:hidden;border:0.5px solid var(--border);border-radius:var(--radius-sm);">
            <div class="scroll-x">
                <table class="rank-table">
                    <thead>
                        <tr>
                            <th style="width:32px;">#</th>
                            <th>Customer</th>
                            <th class="r">Tagihan</th>
                            <th class="r">Terbayar</th>
                            <th class="r">Piutang</th>
                            <th>Progres</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $rankColors = ['#A32D2D','#D85A30','#BA7517','#854F0B','#5F5E5A']; @endphp
                        @foreach($rankPiutang as $i => $rc)
                        @php
                            $pctShare = $s['piutang'] > 0 ? round($rc['piutang'] / $s['piutang'] * 100) : 0;
                            $rColor   = $rankColors[$i] ?? '#888';
                            $barColor = $rc['pct_lunas'] >= 70 ? 'var(--melon)' : ($rc['pct_lunas'] >= 40 ? '#f59e0b' : '#dc2626');
                            if ($rc['pct_lunas'] == 0)       { $sLbl = 'Belum bayar';    $sBg = '#fef2f2';          $sCol = '#991b1b'; }
                            elseif ($rc['pct_lunas'] < 50)   { $sLbl = 'Sebagian kecil'; $sBg = '#fff7ed';          $sCol = '#9a3412'; }
                            elseif ($rc['pct_lunas'] < 80)   { $sLbl = 'Sebagian';       $sBg = '#eff6ff';          $sCol = '#1e40af'; }
                            else                             { $sLbl = 'Hampir lunas';   $sBg = 'var(--melon-light)'; $sCol = 'var(--melon-deep)'; }
                        @endphp
                        <tr>
                            <td><span class="rank-num" style="background:{{ $rColor }};">{{ $i + 1 }}</span></td>
                            <td class="bold">
                                {{ $rc['name'] }}
                                @if($rc['type'] === 'contract') <span style="color:#d97706;">★</span> @endif
                            </td>
                            <td class="r text-secondary">Rp {{ number_format($rc['tagihan']) }}</td>
                            <td class="r text-melon">Rp {{ number_format($rc['bayar']) }}</td>
                            <td class="r bold" style="color:{{ $rColor }};">Rp {{ number_format($rc['piutang']) }}</td>
                            <td>
                                <div class="text-note" style="margin-bottom:3px;">
                                    {{ $rc['pct_lunas'] }}% · {{ $pctShare }}% total
                                </div>
                                <div class="progress-bar">
                                    <div class="progress-fill" style="width:{{ $rc['pct_lunas'] }}%;background:{{ $barColor }};"></div>
                                </div>
                            </td>
                            <td><span class="badge" style="background:{{ $sBg }};color:{{ $sCol }};">{{ $sLbl }}</span></td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @else
        <div class="pill pill-green" style="margin-top:6px;">
            <span class="pill-icon">✓</span>
            <span>Semua customer sudah lunas — tidak ada piutang bulan ini</span>
        </div>
        @endif

    </div>
</div>

{{-- ══════════════════════════════════════════════════════════
    REKAP PER CUSTOMER PER TANGGAL
══════════════════════════════════════════════════════════ --}}
@php
    // avgHarga & selisih per hari sudah dihitung SEKALI di controller
    // (DistributionController::buildFullDailyBreakdown → $dailyFull), jadi di sini
    // tidak perlu lagi loop collect($grid)->sum(...) per hari — tinggal array-lookup.
    $avgPriceTotal = $s['allQty'] > 0 ? round($s['allVal'] / $s['allQty']) : 0;
    $avgQtyPerDay  = $s['activeDays'] > 0 ? round($s['allQty'] / $s['activeDays'], 1) : 0;
    $avgValPerDay  = $s['activeDays'] > 0 ? round($s['allVal'] / $s['activeDays']) : 0;
    $avgPaidPerDay = $s['activeDays'] > 0 ? round($s['allPaid'] / $s['activeDays']) : 0;
@endphp

<div class="s-card">
    <div class="s-card-header">📊 Rekap Distribusi per Customer</div>
    <div class="scroll-x">
        <table class="mob-table">
            <thead>
                <tr>
                    <th class="sticky-col-header-lg min-w-110">Customer</th>
                    @for($d = 1; $d <= $daysInMonth; $d++)
                        <th class="r" style="min-width:28px;">{{ $d }}</th>
                    @endfor
                    <th class="r bg-melon-50">Tab</th>
                    <th class="r bg-melon-50">Nilai (Rp)</th>
                    <th class="r bg-melon-50">Terbayar</th>
                    <th class="r bg-purple-50">Avg/Tab</th>
                    <th class="r bg-mint-50">Margin</th>
                    <th class="r bg-red-50">Piutang</th>
                </tr>
            </thead>
            <tbody>
                @foreach($customers as $c)
                @php
                    $t        = $customerTotals[$c->id] ?? ['qty' => 0, 'total_value' => 0, 'paid' => 0];
                    $avgHarga = $t['qty'] > 0 ? round($t['total_value'] / $t['qty']) : 0;
                    $selisih  = $t['total_value'] - $t['paid'];
                    $margin    = $customerTotals[$c->id]['margin']     ?? 0;
                    $baseCost = $customerTotals[$c->id]['base_cost'] ?? 0;
                @endphp
                <tr class="{{ $c->type === 'contract' ? 'row-contract' : '' }}">
                    <td class="bold sticky-col-body-lg min-w-110 {{ $c->type === 'contract' ? 'bg-contract' : '' }}">
                        {{ $c->name }}
                        @if($c->type === 'contract') <span style="color:#d97706;">★</span> @endif
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php $cell = $grid[$c->id][$day] ?? null; @endphp
                    <td class="r" style="padding:6px 2px;font-size:10px;">
                        @if($cell)
                            <span style="color:{{ $cell['payment_status'] === 'deferred' ? '#ca8a04' : ($cell['payment_status'] === 'partial' ? '#2563eb' : 'var(--melon-dark)') }};font-weight:600;"
                                title="Nilai: Rp {{ number_format($cell['total_value']) }} | Bayar: Rp {{ number_format($cell['paid_amount']) }}">
                                {{ $cell['qty'] }}{{ count($cell['ids']) > 1 ? '*' : '' }}
                            </span>
                        @else
                            <span style="color:var(--border);">–</span>
                        @endif
                    </td>
                    @endfor
                    <td class="r bold {{ $t['qty'] > 0 ? 'text-melon' : 'text-muted' }}">
                        {{ $t['qty'] > 0 ? number_format($t['qty']) : '-' }}
                    </td>
                    <td class="r">{{ $t['total_value'] > 0 ? 'Rp '.number_format($t['total_value']) : '-' }}</td>
                    <td class="r" style="color:{{ $t['paid'] < $t['total_value'] && $t['total_value'] > 0 ? '#dc2626' : 'var(--melon-dark)' }};">
                        {{ $t['total_value'] > 0 ? 'Rp '.number_format($t['paid']) : '-' }}
                    </td>
                    <td class="r" style="color:#7c3aed;font-weight:600;">
                        {{ $avgHarga > 0 ? 'Rp '.number_format($avgHarga) : '-' }}
                    </td>
                    <td class="r" style="font-weight:600;color:{{ $margin >= 0 ? '#059669' : '#dc2626' }};">
                        {{ $t['qty'] > 0 ? 'Rp '.number_format($margin) : '-' }}
                    </td>
                    <td class="r" style="font-weight:600;color:{{ $selisih > 0 ? '#dc2626' : ($t['total_value'] > 0 ? 'var(--melon-dark)' : 'var(--text3)') }};">
                        {{ $t['total_value'] > 0 ? ($selisih > 0 ? 'Rp '.number_format($selisih) : '✓ Lunas') : '-' }}
                    </td>
                </tr>
                @endforeach

                {{-- Total row --}}
                <tr class="total-row">
                    <td class="sticky-col-header-lg min-w-110" style="background:var(--melon);color:#fff;">TOTAL</td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        <td class="r" style="font-size:10px;">{{ $dailyFull[$day]['qty'] ?: '-' }}</td>
                    @endfor
                    <td class="r">{{ number_format($s['allQty']) }}</td>
                    <td class="r">Rp {{ number_format($s['allVal']) }}</td>
                    <td class="r">Rp {{ number_format($s['allPaid']) }}</td>
                    <td class="r">Rp {{ number_format($avgPriceTotal) }}</td>
                    <td class="r">Rp {{ number_format($s['allMargin']) }}</td>
                    <td class="r">{{ $s['piutang'] > 0 ? 'Rp '.number_format($s['piutang']) : '✓ Lunas' }}</td>
                </tr>

                {{-- Avg harga/tab per hari --}}
                <tr class="bg-purple-50">
                    <td class="sticky-col-body-lg min-w-110 bg-purple-50">
                        <span class="grid-hdr" style="color:#7c3aed;">Avg Harga/Tab</span>
                        <div class="grid-sub">rata-rata per hari</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        @php $avg = $dailyFull[$day]['avgHarga'] ?? 0; @endphp
                        <td class="r" style="font-size:10px;color:{{ $avg > 0 ? '#7c3aed' : 'var(--border)' }};font-weight:{{ $avg > 0 ? 600 : 400 }};">
                            {{ $avg > 0 ? number_format($avg / 1000, 1).'k' : '-' }}
                        </td>
                    @endfor
                    <td class="r" style="color:#7c3aed;font-weight:700;font-size:11px;"></td>
                    <td class="r" style="color:#7c3aed;font-weight:700;font-size:11px;"></td>
                    <td class="r" style="color:#7c3aed;font-weight:700;font-size:11px;"></td>
                    <td class="r" style="color:#7c3aed;font-weight:700;font-size:11px;">Rp {{ number_format($avgPriceTotal) }}/tab</td>
                    <td class="r" style="color:#7c3aed;font-weight:700;font-size:11px;"></td>
                    <td class="r" style="color:#7c3aed;font-weight:700;font-size:11px;"></td>
                </tr>

                {{-- Selisih piutang per hari --}}
                <tr class="bg-red-50">
                    <td class="sticky-col-body-lg min-w-110 bg-red-50">
                        <span class="grid-hdr" style="color:#dc2626;">Selisih (Piutang)</span>
                        <div class="grid-sub">nilai − terbayar</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        @php
                            $dvD  = $dailyFull[$day]['val'];
                            $dSel = $dailyFull[$day]['selisih'];
                        @endphp
                        <td class="r" style="font-size:10px;color:{{ $dSel > 0 ? '#dc2626' : ($dvD > 0 ? 'var(--melon-dark)' : 'var(--border)') }};font-weight:{{ $dSel > 0 || $dvD > 0 ? 600 : 400 }};">
                            {{ $dvD > 0 ? ($dSel > 0 ? number_format($dSel / 1000).'k' : '✓') : '-' }}
                        </td>
                    @endfor
                    <td class="r text-muted" style="font-size:10px;">tagihan</td>
                    <td class="r text-muted" style="font-size:10px;">terbayar</td>
                    <td class="r" style="font-weight:700;font-size:12px;color:{{ $s['piutang'] > 0 ? '#dc2626' : 'var(--melon-dark)' }};">
                        {{ $s['piutang'] > 0 ? 'Rp '.number_format($s['piutang']) : '✓ Lunas' }}
                    </td>
                    <td class="r text-muted" style="font-size:10px;"></td>
                    <td class="r text-muted" style="font-size:10px;"></td>
                    <td class="r text-muted" style="font-size:10px;"></td>
                </tr>

                {{-- Penjualan (Rp) per hari --}}
                <tr class="bg-blue-50">
                    <td class="sticky-col-body-lg min-w-110 bg-blue-50">
                        <span class="grid-hdr" style="color:#1d4ed8;">Penjualan (Rp)</span>
                        <div class="grid-sub">nilai jual per hari</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        @php $dVal = $dailyFull[$day]['val'] ?? 0; @endphp
                        <td class="r" style="font-size:10px;color:{{ $dVal > 0 ? '#1d4ed8' : 'var(--border)' }};font-weight:{{ $dVal > 0 ? 600 : 400 }};">
                            {{ $dVal > 0 ? number_format($dVal / 1000).'k' : '-' }}
                        </td>
                    @endfor
                    <td class="r" style="color:#1d4ed8;font-weight:700;font-size:11px;">Rp {{ number_format($s['allVal']) }}</td>
                    <td class="r" style="color:#1d4ed8;font-weight:700;font-size:11px;"></td>
                    <td class="r" style="color:#1d4ed8;font-weight:700;font-size:11px;"></td>
                    <td class="r" style="color:#1d4ed8;font-weight:700;font-size:11px;"></td>
                    <td class="r" style="color:#1d4ed8;font-weight:700;font-size:11px;"></td>
                    <td class="r" style="color:#1d4ed8;font-weight:700;font-size:11px;"></td>
                </tr>

                {{-- Margin (Rp) per hari — setelah HPP Rp16.000/tabung --}}
                <tr class="bg-mint-50">
                    <td class="sticky-col-body-lg min-w-110 bg-mint-50">
                        <span class="grid-hdr" style="color:#059669;">Margin (Rp)</span>
                        <div class="grid-sub">penjualan − HPP 16rb/tab</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        @php
                            $dMar = $dailyFull[$day]['margin'] ?? 0;
                            $dQty = $dailyFull[$day]['qty'] ?? 0;
                        @endphp
                        <td class="r" style="font-size:10px;color:{{ $dMar > 0 ? '#059669' : ($dQty > 0 ? '#dc2626' : 'var(--border)') }};font-weight:{{ $dQty > 0 ? 600 : 400 }};">
                            {{ $dQty > 0 ? number_format($dMar / 1000).'k' : '-' }}
                        </td>
                    @endfor
                    <td class="r" style="color:#059669;font-weight:700;font-size:11px;"></td>
                    <td class="r" style="color:#059669;font-weight:700;font-size:11px;"></td>
                    <td class="r" style="color:#059669;font-weight:700;font-size:11px;"></td>
                    <td class="r" style="color:#059669;font-weight:700;font-size:11px;"></td>
                    <td class="r" style="color:#059669;font-weight:700;font-size:11px;">Rp {{ number_format($s['allMargin']) }}</td>
                    <td class="r" style="color:#059669;font-weight:700;font-size:11px;"></td>
                </tr>

                {{-- Avg per hari aktif --}}
                <tr>
                    <td class="sticky-col-body-lg min-w-110 bg-surface2">
                        <span class="grid-hdr text-secondary">Rata-rata/Hari</span>
                        <div class="grid-sub">dari {{ $s['activeDays'] }} hari aktif</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        <td class="r bg-surface2" style="font-size:11px;color:var(--text2);">–</td>
                    @endfor
                    <td class="r bg-surface2" style="font-size:11px;color:var(--text2);font-weight:600;">{{ $avgQtyPerDay }} tab</td>
                    <td class="r bg-surface2" style="font-size:11px;color:var(--text2);">Rp {{ number_format($avgValPerDay) }}</td>
                    <td class="r bg-surface2" style="font-size:11px;color:var(--text2);">Rp {{ number_format($avgPaidPerDay) }}</td>
                    <td class="r bg-surface2" style="font-size:11px;color:var(--text2);"></td>
                    <td class="r bg-surface2" style="font-size:11px;color:var(--text2);"></td>
                    <td class="r bg-surface2" style="font-size:11px;color:var(--text2);"></td>
                </tr>
            </tbody>
        </table>
    </div>
    <div class="table-footnote">
        <span><span style="color:var(--melon-dark);font-weight:600;">Hijau</span> = Lunas</span>
        <span><span style="color:#ca8a04;font-weight:600;">Kuning</span> = Ditunda</span>
        <span><span style="color:#2563eb;font-weight:600;">Biru</span> = Sebagian</span>
        <span><span style="color:#d97706;font-weight:600;">★</span> = Kontrak</span>
        <span><span style="color:#7c3aed;font-weight:600;">Ungu</span> = Avg Harga</span>
        <span><span style="color:#dc2626;font-weight:600;">Merah</span> = Piutang</span>
    </div>
</div>
{{-- ══════════════════════════════════════════════════════════
    DETAIL DISTRIBUSI
══════════════════════════════════════════════════════════ --}}
<div class="s-card">
    <div class="s-card-header">📋 Detail Distribusi</div>
    <div class="scroll-x">
        <table class="mob-table">
            <thead>
                <tr>
                    <th>Tgl</th>
                    <th>Customer</th>
                    <th>Kurir</th>
                    <th class="r">Qty</th>
                    <th class="r">Harga</th>
                    <th class="r">Nilai</th>
                    <th class="r bg-mint-50">Margin</th>
                    <th class="r">Bayar</th>
                    <th class="r">Selisih</th>
                    <th>Status</th>
                    @if($period->status === 'open') <th>Aksi</th> @endif
                </tr>
            </thead>
            <tbody>
                @php
                    $totalQty = 0;
                    $totalNilai = 0;
                    $totalMargin = 0;
                    $totalBayar = 0;
                    $totalSelisih = 0;
                @endphp
                @forelse($distributions as $dist)
                @php
                    $distNilai   = $dist->qty * $dist->price_per_unit;
                    $distMargin   = $distNilai - ($dist->qty * 16000);
                    $distSelisih = $distNilai - $dist->paid_amount;

                    $totalQty     += $dist->qty;
                    $totalNilai   += $distNilai;
                    $totalMargin  += max(0, $distMargin);
                    $totalBayar   += $dist->paid_amount;
                    $totalSelisih += max(0, $distSelisih);
                @endphp
                <tr class="{{ $dist->customer->type === 'contract' ? 'row-contract' : '' }}">
                    <td>{{ $dist->dist_date->format('d/m') }}</td>
                    <td class="bold">{{ $dist->customer->name }}</td>
                    <td class="text-muted">{{ $dist->courier->name }}</td>
                    <td class="r bold">{{ $dist->qty }}</td>
                    <td class="r">{{ number_format($dist->price_per_unit) }}</td>
                    <td class="r bold">{{ number_format($distNilai) }}</td>
                    <td class="r" style="font-weight:600;color:{{ $distMargin >= 0 ? '#059669' : '#dc2626' }};">
                        {{ number_format($distMargin) }}
                    </td>
                    <td class="r">{{ number_format($dist->paid_amount) }}</td>
                    <td class="r bold" style="color:{{ $distSelisih > 0 ? '#dc2626' : 'var(--melon-dark)' }};">
                        {{ $distSelisih > 0 ? number_format($distSelisih) : '✓' }}
                    </td>
                    <td>
                        @if($dist->payment_status === 'paid')
                            <span class="badge badge-green">Lunas</span>
                        @elseif($dist->payment_status === 'deferred')
                            <span class="badge badge-orange">Tunda</span>
                        @else
                            <span class="badge badge-blue">Sebagian</span>
                        @endif
                    </td>
                    @if($period->status === 'open')
                    <td>
                        <div class="action-links action-links-wrap">
                            <a href="{{ route('distributions.edit', $dist) }}" class="link-btn-sm">Edit</a>
                            @if(in_array($dist->payment_status, ['deferred','partial']))
                                <button onclick="document.getElementById('pay-{{ $dist->id }}').classList.toggle('hidden')"
                                        class="link-btn-sm" style="color:var(--melon-dark);">Bayar</button>
                            @endif
                            <form method="POST" action="{{ route('distributions.destroy', $dist) }}"
                                class="inline-form" onsubmit="return confirm('Hapus?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="link-btn-sm" style="color:#dc2626;">Hapus</button>
                            </form>
                        </div>
                        @if(in_array($dist->payment_status, ['deferred','partial']))
                        <div id="pay-{{ $dist->id }}" class="hidden">
                            <form method="POST" action="{{ route('distributions.payment', $dist) }}" class="pay-form">
                                @csrf
                                <input type="number" name="paid_amount" placeholder="Nominal"
                                    min="1" max="{{ $dist->remainingAmount() }}" class="pay-input">
                                <button type="submit" class="pay-btn">OK</button>
                            </form>
                        </div>
                        @endif
                    </td>
                    @endif
                </tr>
                @empty
                <tr>
                    <td colspan="10" class="empty-row-cell">Belum ada distribusi.</td>
                </tr>
                @endforelse
                <tr class="total-row-light">
                    <td colspan="3" class="r">TOTAL</td>
                    <td class="r">{{ number_format($totalQty) }}</td>
                    <td></td>
                    <td class="r">{{ number_format($totalNilai) }}</td>
                    <td class="r" style="color:#059669;">
                        {{ number_format($totalMargin) }}
                    </td>
                    <td class="r">{{ number_format($totalBayar) }}</td>
                    <td class="r" style="color:#dc2626;">
                        {{ number_format($totalSelisih) }}
                    </td>
                    <td colspan="{{ $period->status === 'open' ? 2 : 1 }}"></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

@endsection
