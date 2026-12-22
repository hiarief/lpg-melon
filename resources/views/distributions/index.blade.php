@extends('layouts.app')
@section('title','Distribusi Harian')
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
        date: '{{ $period->defaultDate() }}',
        courierId: '{{ $couriers->first()?->id }}',
        nextKey: 1,
        rows: [{ key: 0, customer_id: '', qty: '', price_per_unit: {{ \App\Models\Customer::PRICE }}, payment_status: 'paid', paid_amount: '' }],
        addRow()    { this.rows.push({ key: this.nextKey++, customer_id: '', qty: '', price_per_unit: {{ \App\Models\Customer::PRICE }}, payment_status: 'paid', paid_amount: '' }) },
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

    @include('distributions._customer-picker-script')

    {{-- Form bulk — x-show + x-cloak WAJIB ada supaya tersembunyi sejak render awal --}}
    <div x-show="showForm" x-cloak x-transition class="bulk-form">

        <div class="bulk-form-title">📋 Input Distribusi Bulk</div>

        <form method="POST" action="{{ route('distributions.bulk-store') }}">
            @csrf
            <input type="hidden" name="period_id" value="{{ $period->id }}">

            <div class="form-grid-2">
                <div>
                    <label class="field-label">Tanggal</label>
                    <input type="date" name="dist_date" x-model="date" min="{{ $period->firstDate() }}" max="{{ $period->lastDate() }}" class="field-input" required>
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
                            <th class="bulk-no">No</th>
                            <th class="u-minw-150px">Customer</th>
                            <th class="u-minw-90px u-ta-center">Qty</th>
                            <th class="u-minw-110px u-ta-center">Harga/Tab</th>
                            <th class="u-minw-110px">Status</th>
                            <th class="u-minw-110px u-ta-center">Bayar (Rp)</th>
                            <th class="u-w-28px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(row, i) in rows" :key="row.key">
                            <tr>
                                <td class="bulk-no" x-text="i + 1"></td>
                                <td>
                                    <div x-data="customerPicker(row.customer_id)"
                                        @picked="row.customer_id = $event.detail.id; if ($event.detail.price) row.price_per_unit = $event.detail.price">
                                        @include('distributions._customer-picker', ['name' => "'rows['+i+'][customer_id]'", 'class' => 'field-sm'])
                                    </div>
                                </td>
                                <td class="text-center">
                                    <input type="number" :name="'rows['+i+'][qty]'" x-model="row.qty" min="1" max="1000"
                                        class="field-input field-sm text-center" required>
                                </td>
                                <td>
                                    <input type="number" :name="'rows['+i+'][price_per_unit]'" x-model="row.price_per_unit" min="10000" max="25000"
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
                <button type="submit" class="btn-primary btn-sm" x-text="'Simpan Semua (' + rows.length + ')'">Simpan Semua</button>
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
    <div class="s-card-header row-between u-fxw-wrap">
        <span>📈 Ringkasan Distribusi</span>
    </div>
    <div class="pad-sm">

        {{-- KPI chips --}}
        <div class="kpi-grid">
            <div class="kpi-card">
                <span class="kpi-label">Total Distribusi</span>
                <span class="kpi-value u-c-violet">{{ number_format($s['allQty'], 0, ',', '.') }}</span>
                <span class="kpi-sub">bulan ini</span>
            </div>
            <div class="kpi-card">
                <span class="kpi-label">Stok Awal</span>
                <span class="kpi-value u-c-danger">{{ number_format($period->opening_stock, 0, ',', '.') }}</span>
                <span class="kpi-sub">bulan lalu</span>
            </div>
            <div class="kpi-card">
                <span class="kpi-label">Total DO</span>
                <span class="kpi-value u-c-warn">{{ number_format($totalDoQty, 0, ',', '.') }}</span>
                <span class="kpi-sub">bulan ini</span>
            </div>
            <div class="kpi-card">
                <span class="kpi-label">Stok Tersedia</span>
                @php $stokTersedia = $period->opening_stock + $totalDoQty - $s['allQty']; @endphp
                <span class="kpi-value text-melon">{{ number_format($stokTersedia, 0, ',', '.') }}</span>
                <span class="kpi-sub">{{ number_format($period->opening_stock, 0, ',', '.') }}+{{ number_format($totalDoQty, 0, ',', '.') }}-{{ number_format($s['allQty'], 0, ',', '.') }}</span>
            </div>
            <div class="kpi-card">
                <span class="kpi-label">Avg / Hari Aktif</span>
                <span class="kpi-value text-blue">{{ $s['avgTabHar'] }} tab</span>
                <span class="kpi-sub">{{ $s['activeDays'] }} hari aktif</span>
            </div>
            <div class="kpi-card">
                <span class="kpi-label">Avg Harga / Tab</span>
                <span class="kpi-value u-c-violet">Rp {{ number_format($s['avgHargaC'], 0, ',', '.') }}</span>
                <span class="kpi-sub">rata-rata bulan ini</span>
            </div>
            <div class="kpi-card {{ $s['piutang'] > 0 ? 'border-warn-red' : '' }}">
                <span class="kpi-label">Sisa Piutang</span>
                <span class="kpi-value {{ $s['piutang'] > 0 ? 'text-red' : 'text-melon' }}">
                    {{ $s['piutang'] > 0 ? 'Rp '.number_format($s['piutang'], 0, ',', '.') : '✓ Lunas' }}
                </span>
                <span class="kpi-sub">belum terbayar</span>
            </div>
            <div class="kpi-card border-mint">
                <span class="kpi-label">Total Margin</span>
                <span class="kpi-value text-green">Rp {{ number_format($s['allMargin'], 0, ',', '.') }}</span>
                <span class="kpi-sub">tagihan − HPP Rp{{ number_format($period->cost_price, 0, ',', '.') }}/tab</span>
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
        <div class="u-overflow-hidden u-bd-1px_solid_border u-r-radius-sm">
            <div class="scroll-x">
                <table class="rank-table freeze-2">
                    <thead>
                        <tr>
                            <th class="u-w-32px">#</th>
                            <th>Customer</th>
                            <th class="r">Tagihan</th>
                            <th class="r">Terbayar</th>
                            <th class="r">Piutang</th>
                            <th>Progres</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $rankColors = ['var(--c-danger)','var(--c-orange)','var(--c-warn)','var(--c-warn-ink)','var(--c-text2)']; @endphp
                        @foreach($rankPiutang as $i => $rc)
                        @php
                            $pctShare = $s['piutang'] > 0 ? round($rc['piutang'] / $s['piutang'] * 100) : 0;
                            $rColor   = $rankColors[$i] ?? 'var(--c-text3)';
                            $barColor = $rc['pct_lunas'] >= 70 ? 'var(--melon)' : ($rc['pct_lunas'] >= 40 ? 'var(--c-warn)' : 'var(--c-danger)');
                            if ($rc['pct_lunas'] == 0)       { $sLbl = 'Belum bayar';    $sBg = 'var(--c-subtle)';          $sCol = 'var(--c-danger)'; }
                            elseif ($rc['pct_lunas'] < 50)   { $sLbl = 'Sebagian kecil'; $sBg = 'var(--c-warn-soft)';          $sCol = 'var(--c-orange)'; }
                            elseif ($rc['pct_lunas'] < 80)   { $sLbl = 'Sebagian';       $sBg = 'var(--c-info-soft)';          $sCol = 'var(--c-violet)'; }
                            else                             { $sLbl = 'Hampir lunas';   $sBg = 'var(--melon-light)'; $sCol = 'var(--melon-deep)'; }
                        @endphp
                        <tr>
                            <td><span class="rank-num v-bg" style="--v-bg:{{ $rColor }}">{{ $i + 1 }}</span></td>
                            <td class="bold">
                                {{ $rc['name'] }}
                                @if($rc['type'] === 'contract') <span class="u-c-orange">★</span> @endif
                            </td>
                            <td class="r text-secondary">Rp {{ number_format($rc['tagihan'], 0, ',', '.') }}</td>
                            <td class="r text-melon">Rp {{ number_format($rc['bayar'], 0, ',', '.') }}</td>
                            <td class="r bold v-c" style="--v-c:{{ $rColor }}">Rp {{ number_format($rc['piutang'], 0, ',', '.') }}</td>
                            <td>
                                <div class="text-note u-mb-3px">
                                    {{ $rc['pct_lunas'] }}% · {{ $pctShare }}% total
                                </div>
                                <div class="progress-bar">
                                    <div class="progress-fill v-w v-bg" style="--v-w:{{ $rc['pct_lunas'] }}%;--v-bg:{{ $barColor }}"></div>
                                </div>
                            </td>
                            <td><span class="badge v-bg v-c" style="--v-bg:{{ $sBg }};--v-c:{{ $sCol }}">{{ $sLbl }}</span></td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @else
        <div class="pill pill-green u-mt-6px">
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
                        <th class="r u-minw-28px">{{ $d }}</th>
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
                @foreach($buyers as $c)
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
                        @if($c->type === 'contract') <span class="u-c-orange">★</span> @endif
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php $cell = $grid[$c->id][$day] ?? null; @endphp
                    <td class="r u-fs-10px">
                        @if($cell)
                            <span class="{{ $cell['payment_status'] === 'deferred' ? 'u-c-warn' : ($cell['payment_status'] === 'partial' ? 'u-c-info' : 'u-c-melon-dark') }} u-fw-600"title="Nilai: Rp {{ number_format($cell['total_value'], 0, ',', '.') }} | Bayar: Rp {{ number_format($cell['paid_amount'], 0, ',', '.') }}">
                                {{ $cell['qty'] }}{{ count($cell['ids']) > 1 ? '*' : '' }}
                            </span>
                        @else
                            <span class="u-c-border">–</span>
                        @endif
                    </td>
                    @endfor
                    <td class="r bold {{ $t['qty'] > 0 ? 'text-melon' : 'text-muted' }}">
                        {{ $t['qty'] > 0 ? number_format($t['qty'], 0, ',', '.') : '-' }}
                    </td>
                    <td class="r">{{ $t['total_value'] > 0 ? 'Rp '.number_format($t['total_value'], 0, ',', '.') : '-' }}</td>
                    <td class="r {{ $t['paid'] < $t['total_value'] && $t['total_value'] > 0 ? 'u-c-danger' : 'u-c-melon-dark' }}">
                        {{ $t['total_value'] > 0 ? 'Rp '.number_format($t['paid'], 0, ',', '.') : '-' }}
                    </td>
                    <td class="r u-c-violet u-fw-600">
                        {{ $avgHarga > 0 ? 'Rp '.number_format($avgHarga, 0, ',', '.') : '-' }}
                    </td>
                    <td class="r u-fw-600 {{ $margin >= 0 ? 'u-c-ok-ink' : 'u-c-danger' }}">
                        {{ $t['qty'] > 0 ? 'Rp '.number_format($margin, 0, ',', '.') : '-' }}
                    </td>
                    <td class="r u-fw-600 {{ $selisih > 0 ? 'u-c-danger' : ($t['total_value'] > 0 ? 'u-c-melon-dark' : 'u-c-text3') }}">
                        {{ $t['total_value'] > 0 ? ($selisih > 0 ? 'Rp '.number_format($selisih, 0, ',', '.') : '✓ Lunas') : '-' }}
                    </td>
                </tr>
                @endforeach

                {{-- Total row --}}
                <tr class="total-row">
                    <td class="sticky-col-header-lg min-w-110 u-bg-melon u-c-white">TOTAL</td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        <td class="r u-fs-10px">{{ $dailyFull[$day]['qty'] ?: '-' }}</td>
                    @endfor
                    <td class="r">{{ number_format($s['allQty'], 0, ',', '.') }}</td>
                    <td class="r">Rp {{ number_format($s['allVal'], 0, ',', '.') }}</td>
                    <td class="r">Rp {{ number_format($s['allPaid'], 0, ',', '.') }}</td>
                    <td class="r">Rp {{ number_format($avgPriceTotal, 0, ',', '.') }}</td>
                    <td class="r">Rp {{ number_format($s['allMargin'], 0, ',', '.') }}</td>
                    <td class="r">{{ $s['piutang'] > 0 ? 'Rp '.number_format($s['piutang'], 0, ',', '.') : '✓ Lunas' }}</td>
                </tr>

                {{-- Avg harga/tab per hari --}}
                <tr class="bg-purple-50">
                    <td class="sticky-col-body-lg min-w-110 bg-purple-50">
                        <span class="grid-hdr u-c-violet">Avg Harga/Tab</span>
                        <div class="grid-sub">rata-rata per hari</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        @php $avg = $dailyFull[$day]['avgHarga'] ?? 0; @endphp
                        <td class="r u-fs-10px {{ $avg > 0 ? 'u-c-violet' : 'u-c-border' }} {{ $avg > 0 ? 'u-fw-600' : 'u-fw-400' }}">
                            {{ $avg > 0 ? number_format($avg / 1000, 1, ',', '.').'k' : '-' }}
                        </td>
                    @endfor
                    <td class="r u-c-violet u-fw-700 u-fs-11px"></td>
                    <td class="r u-c-violet u-fw-700 u-fs-11px"></td>
                    <td class="r u-c-violet u-fw-700 u-fs-11px"></td>
                    <td class="r u-c-violet u-fw-700 u-fs-11px">Rp {{ number_format($avgPriceTotal, 0, ',', '.') }}/tab</td>
                    <td class="r u-c-violet u-fw-700 u-fs-11px"></td>
                    <td class="r u-c-violet u-fw-700 u-fs-11px"></td>
                </tr>

                {{-- Selisih piutang per hari --}}
                <tr class="bg-red-50">
                    <td class="sticky-col-body-lg min-w-110 bg-red-50">
                        <span class="grid-hdr u-c-danger">Selisih (Piutang)</span>
                        <div class="grid-sub">nilai − terbayar</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        @php
                            $dvD  = $dailyFull[$day]['val'];
                            $dSel = $dailyFull[$day]['selisih'];
                        @endphp
                        <td class="r u-fs-10px {{ $dSel > 0 ? 'u-c-danger' : ($dvD > 0 ? 'u-c-melon-dark' : 'u-c-border') }} {{ $dSel > 0 || $dvD > 0 ? 'u-fw-600' : 'u-fw-400' }}">
                            {{ $dvD > 0 ? ($dSel > 0 ? number_format($dSel / 1000, 0, ',', '.').'k' : '✓') : '-' }}
                        </td>
                    @endfor
                    <td class="r text-muted u-fs-10px">tagihan</td>
                    <td class="r text-muted u-fs-10px">terbayar</td>
                    <td class="r u-fw-700 u-fs-12px {{ $s['piutang'] > 0 ? 'u-c-danger' : 'u-c-melon-dark' }}">
                        {{ $s['piutang'] > 0 ? 'Rp '.number_format($s['piutang'], 0, ',', '.') : '✓ Lunas' }}
                    </td>
                    <td class="r text-muted u-fs-10px"></td>
                    <td class="r text-muted u-fs-10px"></td>
                    <td class="r text-muted u-fs-10px"></td>
                </tr>

                {{-- Penjualan (Rp) per hari --}}
                <tr class="bg-blue-50">
                    <td class="sticky-col-body-lg min-w-110 bg-blue-50">
                        <span class="grid-hdr u-c-info">Penjualan (Rp)</span>
                        <div class="grid-sub">nilai jual per hari</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        @php $dVal = $dailyFull[$day]['val'] ?? 0; @endphp
                        <td class="r u-fs-10px {{ $dVal > 0 ? 'u-c-info' : 'u-c-border' }} {{ $dVal > 0 ? 'u-fw-600' : 'u-fw-400' }}">
                            {{ $dVal > 0 ? number_format($dVal / 1000, 0, ',', '.').'k' : '-' }}
                        </td>
                    @endfor
                    <td class="r u-c-info u-fw-700 u-fs-11px">Rp {{ number_format($s['allVal'], 0, ',', '.') }}</td>
                    <td class="r u-c-info u-fw-700 u-fs-11px"></td>
                    <td class="r u-c-info u-fw-700 u-fs-11px"></td>
                    <td class="r u-c-info u-fw-700 u-fs-11px"></td>
                    <td class="r u-c-info u-fw-700 u-fs-11px"></td>
                    <td class="r u-c-info u-fw-700 u-fs-11px"></td>
                </tr>

                {{-- Margin (Rp) per hari — setelah harga modal periode --}}
                <tr class="bg-mint-50">
                    <td class="sticky-col-body-lg min-w-110 bg-mint-50">
                        <span class="grid-hdr u-c-ok-ink">Margin (Rp)</span>
                        <div class="grid-sub">penjualan − HPP Rp{{ number_format($period->cost_price, 0, ',', '.') }}/tab</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        @php
                            $dMar = $dailyFull[$day]['margin'] ?? 0;
                            $dQty = $dailyFull[$day]['qty'] ?? 0;
                        @endphp
                        <td class="r u-fs-10px {{ $dMar > 0 ? 'u-c-ok-ink' : ($dQty > 0 ? 'u-c-danger' : 'u-c-border') }} {{ $dQty > 0 ? 'u-fw-600' : 'u-fw-400' }}">
                            {{ $dQty > 0 ? number_format($dMar / 1000, 0, ',', '.').'k' : '-' }}
                        </td>
                    @endfor
                    <td class="r u-c-ok-ink u-fw-700 u-fs-11px"></td>
                    <td class="r u-c-ok-ink u-fw-700 u-fs-11px"></td>
                    <td class="r u-c-ok-ink u-fw-700 u-fs-11px"></td>
                    <td class="r u-c-ok-ink u-fw-700 u-fs-11px"></td>
                    <td class="r u-c-ok-ink u-fw-700 u-fs-11px">Rp {{ number_format($s['allMargin'], 0, ',', '.') }}</td>
                    <td class="r u-c-ok-ink u-fw-700 u-fs-11px"></td>
                </tr>

                {{-- Avg per hari aktif --}}
                <tr>
                    <td class="sticky-col-body-lg min-w-110 bg-surface2">
                        <span class="grid-hdr text-secondary">Rata-rata/Hari</span>
                        <div class="grid-sub">dari {{ $s['activeDays'] }} hari aktif</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        <td class="r bg-surface2 u-fs-11px u-c-text2">–</td>
                    @endfor
                    <td class="r bg-surface2 u-fs-11px u-c-text2 u-fw-600">{{ $avgQtyPerDay }} tab</td>
                    <td class="r bg-surface2 u-fs-11px u-c-text2">Rp {{ number_format($avgValPerDay, 0, ',', '.') }}</td>
                    <td class="r bg-surface2 u-fs-11px u-c-text2">Rp {{ number_format($avgPaidPerDay, 0, ',', '.') }}</td>
                    <td class="r bg-surface2 u-fs-11px u-c-text2"></td>
                    <td class="r bg-surface2 u-fs-11px u-c-text2"></td>
                    <td class="r bg-surface2 u-fs-11px u-c-text2"></td>
                </tr>
            </tbody>
        </table>
    </div>
    <div class="table-footnote">
        <span><span class="u-c-melon-dark u-fw-600">Hijau</span> = Lunas</span>
        <span><span class="u-c-warn u-fw-600">Kuning</span> = Ditunda</span>
        <span><span class="u-c-info u-fw-600">Biru</span> = Sebagian</span>
        <span><span class="u-c-orange u-fw-600">★</span> = Kontrak</span>
        <span><span class="u-c-violet u-fw-600">Ungu</span> = Avg Harga</span>
        <span><span class="u-c-danger u-fw-600">Merah</span> = Piutang</span>
    </div>
</div>
{{-- Customer aktif tanpa transaksi di periode ini --}}
@if($nonBuyers->isNotEmpty())
<div class="s-card">
    <div class="s-card-header">💤 Customer Tanpa Transaksi — {{ $period->label }} ({{ $nonBuyers->count() }})</div>
    <div class="scroll-x">
        <table class="mob-table">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>Terakhir Beli</th>
                </tr>
            </thead>
            <tbody>
                @foreach($nonBuyers as $c)
                <tr>
                    <td class="bold">{{ $c->name }}@if($c->type === 'contract') <span class="u-c-orange">★</span>@endif</td>
                    <td class="{{ $c->last_dist_date ? '' : 'text-muted' }}">
                        {{ $c->last_dist_date ? \Carbon\Carbon::parse($c->last_dist_date)->format('d/m/Y') : 'Belum pernah' }}
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
{{-- ══════════════════════════════════════════════════════════
    DETAIL DISTRIBUSI
══════════════════════════════════════════════════════════ --}}
@php
    // [tanggal, qty, nilai, margin, bayar, selisih] per baris, untuk total sesuai tanggal yang dipilih
    $detailRows = $distributions->map(fn ($d) => [
        $d->dist_date->day,
        (int) $d->qty,
        $d->totalValue(),
        max(0, $d->totalValue() - $d->qty * $period->cost_price),
        (int) $d->paid_amount,
        max(0, $d->totalValue() - $d->paid_amount),
    ])->values();
@endphp
<div class="s-card" x-data="{
        rows: @js($detailRows),
        from: 0, to: 0,
        init() {
            // Setelah Edit/Bayar/Hapus, kembali ke tanggal yang tadi dilihat
            const saved = sessionStorage.getItem('dist-range-{{ $period->id }}');
            sessionStorage.removeItem('dist-range-{{ $period->id }}');
            if (saved) [this.from, this.to] = saved.split('-').map(Number);
        },
        remember() { if (this.from) sessionStorage.setItem('dist-range-{{ $period->id }}', this.from + '-' + this.to); },
        setFrom(day) {
            // Tanpa rentang, tanggal akhir ikut tanggal awal
            if (!day || this.to === this.from || this.to < day) this.to = day;
            this.from = day;
            this.$refs.box.scrollTop = 0;
        },
        shown(day) { return !this.from || (day >= this.from && day <= this.to); },
        get active() { return this.rows.filter(r => this.shown(r[0])); },
        sum(i) { return this.active.reduce((s, r) => s + r[i], 0).toLocaleString('id-ID'); }
    }">
    <div class="s-card-header">📋 Detail Distribusi</div>
    <div class="u-d-flex u-fxw-wrap u-ai-center u-gap-8px u-p-10px_14px">
        <span class="u-fs-12px u-c-text3">Tanggal</span>
        <select class="field-select field-select-inline" aria-label="Dari tanggal" :value="from" @change="setFrom(+$event.target.value)">
            <option value="0">Semua</option>
            @for($d = 1; $d <= $daysInMonth; $d++)
                <option value="{{ $d }}">{{ $d }}</option>
            @endfor
        </select>
        <span class="u-fs-12px u-c-text3">s/d</span>
        <select class="field-select field-select-inline" aria-label="Sampai tanggal" :value="to" :disabled="!from"
            @change="to = +$event.target.value; $refs.box.scrollTop = 0">
            <option value="0" disabled>-</option>
            @for($d = 1; $d <= $daysInMonth; $d++)
                <option value="{{ $d }}" :disabled="{{ $d }} < from">{{ $d }}</option>
            @endfor
        </select>
        <button type="button" x-show="from" x-cloak @click="setFrom(0)" class="link-btn-sm">Tampilkan semua</button>
    </div>
    <div class="u-p-10px_14px u-fs-12px u-c-text2">
        <strong x-text="active.length"></strong> transaksi · <strong x-text="sum(1)"></strong> tabung ·
        Nilai <strong x-text="'Rp ' + sum(2)"></strong> · Dibayar <strong x-text="'Rp ' + sum(4)"></strong>
    </div>
    <div class="scroll-x" x-ref="box" @submit="remember()">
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
                    $distMargin   = $distNilai - ($dist->qty * $period->cost_price);
                    $distSelisih = $distNilai - $dist->paid_amount;

                    $totalQty     += $dist->qty;
                    $totalNilai   += $distNilai;
                    $totalMargin  += max(0, $distMargin);
                    $totalBayar   += $dist->paid_amount;
                    $totalSelisih += max(0, $distSelisih);
                @endphp
                <tr x-show.immediate="shown({{ $dist->dist_date->day }})" class="{{ $dist->customer->type === 'contract' ? 'row-contract' : '' }} {{ ($prevDay ?? null) !== ($prevDay = $dist->dist_date->format('Y-m-d')) ? 'day-start' : '' }}">
                    <td>{{ $dist->dist_date->format('d/m') }}</td>
                    <td class="bold">{{ $dist->customer->name }}</td>
                    <td class="text-muted">{{ $dist->courier->name }}</td>
                    <td class="r bold">{{ $dist->qty }}</td>
                    <td class="r">{{ number_format($dist->price_per_unit, 0, ',', '.') }}</td>
                    <td class="r bold">{{ number_format($distNilai, 0, ',', '.') }}</td>
                    <td class="r u-fw-600 {{ $distMargin >= 0 ? 'u-c-ok-ink' : 'u-c-danger' }}">
                        {{ number_format($distMargin, 0, ',', '.') }}
                    </td>
                    <td class="r">{{ number_format($dist->paid_amount, 0, ',', '.') }}</td>
                    <td class="r bold {{ $distSelisih > 0 ? 'u-c-danger' : 'u-c-melon-dark' }}">
                        {{ $distSelisih > 0 ? number_format($distSelisih, 0, ',', '.') : '✓' }}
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
                            <a href="{{ route('distributions.edit', $dist) }}" @click="remember()" class="link-btn-sm">Edit</a>
                            @if(in_array($dist->payment_status, ['deferred','partial']))
                                <button onclick="document.getElementById('pay-{{ $dist->id }}').classList.toggle('hidden')"
                                        class="link-btn-sm u-c-melon-dark">Bayar</button>
                            @endif
                            <form method="POST" action="{{ route('distributions.destroy', $dist) }}"
                                class="inline-form" onsubmit="return confirm('Hapus?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="link-btn-sm u-c-danger">Hapus</button>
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
                <tr x-show.immediate="rows.length && !active.length" x-cloak>
                    <td colspan="11" class="empty-row-cell">Tidak ada distribusi di tanggal ini.</td>
                </tr>
                <tr class="total-row-light">
                    <td colspan="3" class="r">TOTAL</td>
                    <td class="r" x-text="sum(1)">{{ number_format($totalQty, 0, ',', '.') }}</td>
                    <td></td>
                    <td class="r" x-text="sum(2)">{{ number_format($totalNilai, 0, ',', '.') }}</td>
                    <td class="r u-c-ok-ink" x-text="sum(3)">
                        {{ number_format($totalMargin, 0, ',', '.') }}
                    </td>
                    <td class="r" x-text="sum(4)">{{ number_format($totalBayar, 0, ',', '.') }}</td>
                    <td class="r u-c-danger" x-text="sum(5)">
                        {{ number_format($totalSelisih, 0, ',', '.') }}
                    </td>
                    <td colspan="{{ $period->status === 'open' ? 2 : 1 }}"></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

@endsection
