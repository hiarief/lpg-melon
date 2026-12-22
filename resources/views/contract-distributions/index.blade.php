@extends('layouts.app')
@section('title','Distribusi Kontrak')

@section('content')

<div x-data="{}">

{{-- ══ PAGE HEADER ══ --}}
<div class="page-header">
    <div>
        <div class="page-title">⭐ Distribusi Customer Kontrak</div>
        <div class="page-sub">Rekap terpisah Angga &amp; Sukmedi — kalkulasi otomatis per skema</div>
    </div>
    <div class="u-d-flex u-gap-8px u-ai-center u-fxw-wrap">
        <form method="GET" action="{{ route('contract-dist.index') }}">
            <select name="period_id" onchange="this.form.submit()" class="field-select field-select-inline">
                @foreach($periods as $p)
                <option value="{{ $p->id }}" {{ $p->id == $period->id ? 'selected' : '' }}>{{ $p->label }}</option>
                @endforeach
            </select>
        </form>
        <form method="POST" action="{{ route('contract-dist.sync') }}">
            @csrf
            <input type="hidden" name="period_id" value="{{ $period->id }}">
            <button class="btn-secondary btn-sm">🔄 Sync</button>
        </form>
    </div>
</div>

{{-- ══ PENJELASAN SKEMA ══ --}}
<div class="scheme-wrap">
<div class="scheme-grid">
    {{-- Angga --}}
    <div class="scheme-card u-bg-warn-soft u-bdc-warn">
        <div class="scheme-title u-c-orange-ink">★ Skema Angga — Flat Bulanan</div>
        <div class="scheme-row u-c-orange">• Harga distribusi gas: <strong>Rp 18.000/tabung</strong></div>
        <div class="scheme-row u-c-orange">• Kontrak pangkalan: <strong>Flat Rp 600.000/bulan</strong></div>
        <div class="scheme-row u-c-orange">• Tabung "ditinggalkan" = <strong>tidak ditagih</strong>, nilainya langsung offset ke kontrak</div>
        <div class="scheme-box u-bg-warn-line u-c-orange-ink">
            Contoh: Angga tinggal 33 tab → 33×18.000 = <strong>Rp 594.000</strong><br>
            → Offset kontrak 600rb → Sisa kontrak: <strong>Rp 6.000</strong>
        </div>
    </div>
    {{-- Sukmedi --}}
    <div class="scheme-card u-bg-info-soft u-bdc-info-line">
        <div class="scheme-title u-c-info-ink">★ Skema Sukmedi — Per DO (Rp 1.000/tabung)</div>
        <div class="scheme-row u-c-info">• Harga distribusi gas: <strong>Rp 18.000/tabung</strong></div>
        <div class="scheme-row u-c-info">• Hak kontrak: <strong>Rp 1.000 × total DO qty Sukmedi</strong> (dibayar kita ke dia)</div>
        <div class="scheme-row u-c-info">• Sukmedi setor seadanya → akhir bulan dihitung bersih</div>
        <div class="scheme-box u-bg-info-soft u-c-info-ink">
            <strong>Piutang distribusi</strong> = tagihan distribusi − setoran masuk<br>
            <strong>Saldo bersih</strong> = hak kontrak − piutang distribusi<br>
            <div class="u-mt-6px u-pt-6px u-bdt-1px_solid_info-line">
                Contoh: 50 tab, tagihan Rp 900rb, bayar Rp 828rb → piutang <strong>Rp 72rb</strong><br>
                DO 170 tab → hak kontrak <strong>Rp 170rb</strong><br>
                Saldo = 170.000 − 72.000 = <strong>+Rp 98.000 (kita bayar ke Sukmedi)</strong>
            </div>
        </div>
    </div>
</div>
</div>

{{-- ══ KARTU PER CUSTOMER ══ --}}
@foreach($contractCustomers as $customer)
@php
    $cd          = $contracts[$customer->id];
    $outlet      = $customer->outlet;
    $dists       = $cd->dailyDistributions;
    $isFlat      = $cd->isFlat();
    $isPerDo     = $cd->isPerDo();
    $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $period->month, $period->year);
    $accentBg    = $isFlat ? 'var(--c-warn-soft)' : 'var(--c-info-soft)';
    $accentBdr   = $isFlat ? 'var(--c-warn)' : 'var(--c-info-line)';
    $accentCol   = $isFlat ? 'var(--c-orange-ink)' : 'var(--c-info-ink)';
    $avatarBg    = $isFlat ? 'var(--c-orange)' : 'var(--c-info)';
@endphp

<div class="cust-card" x-data="{ showTimeline: false, showForm: false }">

    {{-- Header --}}
    <div class="cust-header v-bg" style="--v-bg:{{ $accentBg }}">
        <div class="u-d-flex u-ai-center u-gap-10px">
            <div class="cust-avatar v-bg" style="--v-bg:{{ $avatarBg }}">{{ strtoupper(substr($customer->name,0,1)) }}</div>
            <div>
                <div class="cust-name">{{ $customer->name }}</div>
                <div class="cust-scheme v-c" style="--v-c:{{ $accentCol }}">
                    @if($isFlat) Flat Rp {{ number_format($outlet->contract_rate, 0, ',', '.') }}/bulan
                    @elseif($isPerDo) Per DO Rp {{ number_format($outlet->contract_rate, 0, ',', '.') }}/tab
                    @endif
                    @if($cd->is_cutoff)
                        &nbsp;·&nbsp;<span class="u-c-melon-dark u-fw-700">✓ Cutoff {{ $cd->cutoff_date?->format('d/m/Y') }}</span>
                    @endif
                </div>
            </div>
        </div>

        {{-- Saldo badge --}}
        @if($cd->saldo_bersih > 0)
        <div class="saldo-badge u-bg-subtle u-bdc-danger-line">
            <div class="saldo-label u-c-danger">⚠ Kita Bayar ke {{ $customer->name }}</div>
            <div class="saldo-value u-c-danger">Rp {{ number_format($cd->saldo_bersih, 0, ',', '.') }}</div>
            <div class="saldo-note u-c-danger-line">{{ $cd->sudah_diselesaikan ? '✓ Sudah diselesaikan' : 'Belum dibayarkan' }}</div>
        </div>
        @elseif($cd->saldo_bersih < 0)
        <div class="saldo-badge u-bg-warn-soft u-bdc-orange-line">
            <div class="saldo-label u-c-orange">{{ $customer->name }} Masih Kurang</div>
            <div class="saldo-value u-c-orange">Rp {{ number_format(abs($cd->saldo_bersih), 0, ',', '.') }}</div>
            <div class="saldo-note u-c-orange-line">piutang ke kita</div>
        </div>
        @elseif($cd->total_qty > 0)
        <div class="saldo-badge u-bg-melon-50 u-bdc-melon-mid">
            <div class="saldo-label u-c-melon-dark">✓ Saldo Seimbang</div>
            <div class="saldo-value u-c-melon-dark">Rp 0</div>
        </div>
        @endif
    </div>

    <div class="cust-body">

    {{-- ════════════════════════
         SKEMA ANGGA (FLAT)
    ════════════════════════ --}}
    @if($isFlat)
    <div>
        <div class="sub-hdr">Kalkulasi Skema Angga (Flat)</div>
        <div class="u-overflow-hidden u-bd-1px_solid_border u-r-radius-sm">
        <table class="calc-table">
            <tbody>
                <tr>
                    <td class="calc-num">①</td>
                    <td class="u-c-info u-fw-600">
                        Total distribusi gas bulan ini
                        <div class="calc-note">{{ number_format($cd->total_qty, 0, ',', '.') }} tab × Rp {{ number_format($cd->price_per_unit, 0, ',', '.') }}</div>
                    </td>
                    <td class="calc-val u-c-info">Rp {{ number_format($cd->tagihan_distribusi, 0, ',', '.') }}</td>
                </tr>
                <tr class="u-bg-warn-soft">
                    <td class="calc-num u-c-warn">②</td>
                    <td class="u-c-orange-ink u-fw-600">
                        Tabung "ditinggalkan" (tidak ditagih)
                        <div class="calc-note">nilainya langsung offset kontrak flat · {{ number_format($cd->qty_ditinggalkan, 0, ',', '.') }} tab × Rp {{ number_format($cd->price_per_unit, 0, ',', '.') }}</div>
                    </td>
                    <td class="calc-val u-c-orange">(Rp {{ number_format($cd->nilai_ditinggalkan, 0, ',', '.') }})</td>
                </tr>
                <tr>
                    <td class="calc-num">③</td>
                    <td class="u-c-text2 u-fw-600">
                        Tagihan distribusi bersih (yang ditagih)
                        <div class="calc-note">① − ②</div>
                    </td>
                    <td class="calc-val u-c-text1">Rp {{ number_format($cd->tagihanDistribusiBersihAngga(), 0, ',', '.') }}</td>
                </tr>
                <tr>
                    <td class="calc-num">④</td>
                    <td class="u-c-melon-dark u-fw-600">
                        Setoran distribusi diterima
                        <div class="calc-note">dari paid_amount distributions</div>
                    </td>
                    <td class="calc-val u-c-melon-dark">Rp {{ number_format($cd->total_setoran, 0, ',', '.') }}</td>
                </tr>
                @php $piutangAngga = $cd->piutangDistribusiAngga(); @endphp
                <tr class="{{ $piutangAngga > 0 ? 'u-bg-subtle' : 'u-bg-melon-50' }}">
                    <td class="calc-num">=</td>
                    <td class="u-fw-600 {{ $piutangAngga > 0 ? 'u-c-danger' : 'u-c-melon-dark' }}">
                        Piutang distribusi (③ − ④)
                    </td>
                    <td class="calc-val u-fs-14px {{ $piutangAngga > 0 ? 'u-c-danger' : 'u-c-melon-dark' }}">
                        {{ $piutangAngga > 0 ? 'Rp '.number_format($piutangAngga, 0, ',', '.') : '✓ Lunas' }}
                    </td>
                </tr>
                <tr class="u-bg-warn-soft u-bdt-2px_solid_warn">
                    <td class="calc-num u-c-warn u-fw-700">⑤</td>
                    <td class="u-c-orange-ink u-fw-700">
                        Kontrak flat bulanan
                        <div class="calc-note">tagihan Rp {{ number_format($cd->tagihan_kontrak, 0, ',', '.') }}</div>
                    </td>
                    <td class="calc-val u-c-orange">Rp {{ number_format($cd->tagihan_kontrak, 0, ',', '.') }}</td>
                </tr>
                <tr class="u-bg-warn-soft">
                    <td class="calc-num u-c-warn">↳</td>
                    <td class="u-c-orange">
                        Offset dari tabung ditinggalkan
                        <div class="calc-note">min(nilai_ditinggalkan, tagihan_kontrak) · Rp {{ number_format($cd->nilai_ditinggalkan, 0, ',', '.') }} → {{ number_format($cd->offsetDariDistribusiAngga(), 0, ',', '.') }}</div>
                    </td>
                    <td class="calc-val u-c-orange">(Rp {{ number_format($cd->offsetDariDistribusiAngga(), 0, ',', '.') }})</td>
                </tr>
                @if($cd->bayar_kontrak_tunai > 0)
                <tr class="u-bg-warn-soft">
                    <td class="calc-num u-c-warn">↳</td>
                    <td class="u-c-orange">Bayar kontrak tunai</td>
                    <td class="calc-val u-c-orange">(Rp {{ number_format($cd->bayar_kontrak_tunai, 0, ',', '.') }})</td>
                </tr>
                @endif
                @php $sisaKontrak = $cd->sisaKontrakAngga(); @endphp
                <tr class="{{ $sisaKontrak > 0 ? 'u-bg-warn-soft' : 'u-bg-melon-50' }} u-bdt-1px_solid_warn">
                    <td class="calc-num">=</td>
                    <td class="u-fw-600 {{ $sisaKontrak > 0 ? 'u-c-orange' : 'u-c-melon-dark' }}">Sisa kewajiban kontrak</td>
                    <td class="calc-val {{ $sisaKontrak > 0 ? 'u-c-orange' : 'u-c-melon-dark' }}">
                        {{ $sisaKontrak > 0 ? 'Rp '.number_format($sisaKontrak, 0, ',', '.') : '✓ Lunas' }}
                    </td>
                </tr>
                {{-- Saldo bersih --}}
                <tr class="{{ $cd->saldo_bersih > 0 ? 'u-bg-subtle' : ($cd->saldo_bersih < 0 ? 'u-bg-warn-soft' : 'u-bg-melon-50') }} u-bdt-2px_solid_border2">
                    <td class="calc-num u-fs-16px">⚖</td>
                    <td class="u-fw-700 u-fs-12px {{ $cd->saldo_bersih > 0 ? 'u-c-danger' : ($cd->saldo_bersih < 0 ? 'u-c-orange' : 'u-c-melon-dark') }}">
                        Saldo Bersih Akhir
                        <div class="calc-note">setoran − (distribusi bersih + sisa kontrak)</div>
                    </td>
                    <td class="calc-val u-fs-16px {{ $cd->saldo_bersih > 0 ? 'u-c-danger' : ($cd->saldo_bersih < 0 ? 'u-c-orange' : 'u-c-melon-dark') }}">
                        @if($cd->saldo_bersih > 0)
                            +Rp {{ number_format($cd->saldo_bersih, 0, ',', '.') }}
                            <div class="u-fs-10px u-fw-400 u-c-danger-line">kita bayar ke Angga</div>
                        @elseif($cd->saldo_bersih < 0)
                            Rp {{ number_format(abs($cd->saldo_bersih), 0, ',', '.') }}
                            <div class="u-fs-10px u-fw-400 u-c-orange-line">Angga masih kurang</div>
                        @else
                            Rp 0 ✓
                        @endif
                    </td>
                </tr>
            </tbody>
        </table>
        </div>
    </div>

    {{-- ════════════════════════
         SKEMA SUKMEDI (PER DO)
    ════════════════════════ --}}
    @elseif($isPerDo)
    <div>
        <div class="sub-hdr">Kalkulasi Skema Sukmedi (Per DO)</div>
        <div class="u-overflow-hidden u-bd-1px_solid_border u-r-radius-sm">
        <table class="calc-table">
            <tbody>
                <tr>
                    <td class="calc-num">①</td>
                    <td class="u-c-info u-fw-600">
                        Tagihan distribusi gas
                        <div class="calc-note">berapa yang seharusnya Sukmedi bayar · {{ number_format($cd->total_qty, 0, ',', '.') }} tab × Rp {{ number_format($cd->price_per_unit, 0, ',', '.') }}</div>
                    </td>
                    <td class="calc-val u-c-info">Rp {{ number_format($cd->tagihan_distribusi, 0, ',', '.') }}</td>
                </tr>
                <tr>
                    <td class="calc-num">②</td>
                    <td class="u-c-melon-dark u-fw-600">
                        Total setoran diterima dari Sukmedi
                        <div class="calc-note">dari paid_amount distribusi</div>
                    </td>
                    <td class="calc-val u-c-melon-dark">Rp {{ number_format($cd->total_setoran, 0, ',', '.') }}</td>
                </tr>
                @php $piutangDist = $cd->piutangDistribusiSukmedi(); @endphp
                <tr class="{{ $piutangDist > 0 ? 'u-bg-warn-soft' : 'u-bg-melon-50' }}">
                    <td class="calc-num">=</td>
                    <td class="u-fw-600 {{ $piutangDist > 0 ? 'u-c-orange' : 'u-c-melon-dark' }}">
                        Piutang distribusi Sukmedi (① − ②)
                        <div class="calc-note">yang belum dilunasi dari distribusi gas</div>
                    </td>
                    <td class="calc-val {{ $piutangDist > 0 ? 'u-c-orange' : 'u-c-melon-dark' }}">
                        {{ $piutangDist > 0 ? 'Rp '.number_format($piutangDist, 0, ',', '.') : '✓ Lunas' }}
                    </td>
                </tr>
                @php
                    $doQty = \App\Models\DeliveryOrder::where('period_id',$period->id)
                        ->where('outlet_id',$outlet->id)
                        ->where(fn($q) => $q->whereNull('notes')->orWhere('notes','not like','%Carry-over%'))
                        ->sum('qty');
                @endphp
                <tr class="u-bg-info-soft u-bdt-2px_solid_info-line">
                    <td class="calc-num u-c-info u-fw-700">③</td>
                    <td class="u-c-info-ink u-fw-700">
                        Hak kontrak Sukmedi (per DO)
                        <div class="calc-note">= DO qty Sukmedi × Rp {{ number_format($outlet->contract_rate, 0, ',', '.') }} — yang berhak diterima Sukmedi dari kita · {{ number_format($doQty, 0, ',', '.') }} tab × Rp {{ number_format($outlet->contract_rate, 0, ',', '.') }}</div>
                    </td>
                    <td class="calc-val u-c-info">Rp {{ number_format($cd->tagihan_kontrak, 0, ',', '.') }}</td>
                </tr>
                @php $saldo = $cd->saldoSetoran(); @endphp
                <tr class="{{ $saldo > 0 ? 'u-bg-subtle' : ($saldo < 0 ? 'u-bg-warn-soft' : 'u-bg-melon-50') }} u-bdt-2px_solid_border2">
                    <td class="calc-num u-fs-16px">⚖</td>
                    <td class="u-fw-700 u-fs-12px {{ $saldo > 0 ? 'u-c-danger' : ($saldo < 0 ? 'u-c-orange' : 'u-c-melon-dark') }}">
                        Saldo Bersih (③ − Piutang)
                        <div class="calc-note">hak kontrak Sukmedi − piutang distribusinya · Rp {{ number_format($cd->tagihan_kontrak, 0, ',', '.') }} − Rp {{ number_format($piutangDist, 0, ',', '.') }}</div>
                    </td>
                    <td class="calc-val u-fs-16px {{ $saldo > 0 ? 'u-c-danger' : ($saldo < 0 ? 'u-c-orange' : 'u-c-melon-dark') }}">
                        @if($saldo > 0)
                            +Rp {{ number_format($saldo, 0, ',', '.') }}
                            <div class="u-fs-10px u-fw-400 u-c-danger-line">kita bayar ke Sukmedi</div>
                        @elseif($saldo < 0)
                            Rp {{ number_format(abs($saldo), 0, ',', '.') }}
                            <div class="u-fs-10px u-fw-400 u-c-orange-line">Sukmedi masih kurang</div>
                        @else
                            Rp 0 ✓
                        @endif
                    </td>
                </tr>
            </tbody>
        </table>
        </div>

        {{-- Info mini cards --}}
        <div class="info-grid-wrap u-mt-10px">
        <div class="info-grid">
            <div class="info-card">
                <div class="info-label">Tagihan distribusi</div>
                <div class="info-val u-c-info">Rp {{ number_format($cd->tagihan_distribusi, 0, ',', '.') }}</div>
                <div class="info-sub">{{ number_format($cd->total_qty, 0, ',', '.') }} tab × Rp {{ number_format($cd->price_per_unit, 0, ',', '.') }}</div>
            </div>
            <div class="info-card">
                <div class="info-label">Total setoran</div>
                <div class="info-val u-c-melon-dark">Rp {{ number_format($cd->total_setoran, 0, ',', '.') }}</div>
                <div class="info-sub">diterima dari Sukmedi</div>
            </div>
            <div class="info-card {{ $cd->piutangDistribusiSukmedi() > 0 ? 'u-bg-warn-soft u-bdc-orange-line' : 'u-bg-melon-50' }}">
                <div class="info-label">Piutang distribusi</div>
                <div class="info-val {{ $cd->piutangDistribusiSukmedi() > 0 ? 'u-c-orange' : 'u-c-melon-dark' }}">
                    {{ $cd->piutangDistribusiSukmedi() > 0 ? 'Rp '.number_format($cd->piutangDistribusiSukmedi(), 0, ',', '.') : '✓ Lunas' }}
                </div>
                <div class="info-sub">tagihan − setoran</div>
            </div>
            <div class="info-card u-bg-info-soft u-bdc-info-line">
                <div class="info-label">Hak kontrak DO</div>
                <div class="info-val u-c-info">Rp {{ number_format($cd->hakKontrakSukmedi(), 0, ',', '.') }}</div>
                <div class="info-sub">{{ number_format($doQty, 0, ',', '.') }} tab DO × Rp 1.000</div>
            </div>
        </div>
        </div>
    </div>
    @endif

    {{-- ══ PENYELESAIAN SALDO ══ --}}
    @if($cd->saldo_bersih != 0 && $period->status === 'open')
    <div class="u-overflow-hidden u-bd-1px_solid_border u-r-radius-sm">
        <div class="s-card-header u-d-flex u-ai-center u-jc-space-between u-gap-8px u-fxw-wrap">
            <span>{{ $cd->hutang_ke_customer ? '💸 Catat Pembayaran ke '.strtoupper($customer->name) : '📥 Catat Pelunasan dari '.strtoupper($customer->name) }}</span>
            @if($cd->sudah_diselesaikan)
            <span class="badge badge-green">✓ Selesai</span>
            @else
            <span class="badge badge-red">Sisa Rp {{ number_format($cd->sisaBelumDiselesaikan(), 0, ',', '.') }}</span>
            @endif
        </div>
        @if(!$cd->sudah_diselesaikan)
        <form method="POST" action="{{ route('contract-dist.selesaikan', $cd) }}" class="selesai-form">
            @csrf
            <div class="selesai-input-wrap">
                <label class="field-label">Nominal (Rp) — sisa Rp {{ number_format($cd->sisaBelumDiselesaikan(), 0, ',', '.') }}</label>
                <input type="number" name="nominal" min="1" max="{{ $cd->sisaBelumDiselesaikan() }}"
                       value="{{ $cd->sisaBelumDiselesaikan() }}" class="field-input">
            </div>
            <div class="selesai-input-wrap">
                <label class="field-label">Catatan</label>
                <input type="text" name="catatan" class="field-input"
                       placeholder="{{ $cd->hutang_ke_customer ? 'misal: bayar tunai tgl 30' : 'misal: terima lunasan tgl 30' }}">
            </div>
            <button type="submit"
                    class="{{ $cd->hutang_ke_customer ? 'btn-danger' : 'btn-primary' }} btn-sm u-mb-1px">
                {{ $cd->hutang_ke_customer ? 'Catat Bayar ke '.$customer->name : 'Catat Terima dari '.$customer->name }}
            </button>
        </form>
        @else
        <div class="selesai-done">
            <span class="u-fs-11px u-c-melon-dark">✓ Sudah diselesaikan — Rp {{ number_format($cd->nominal_diselesaikan, 0, ',', '.') }}</span>
            <form method="POST" action="{{ route('contract-dist.reset', $cd) }}">
                @csrf
                <button type="submit" class="u-bg-none u-bd-none u-fs-10px u-c-text3 u-td-underline u-cursor-pointer">Reset</button>
            </form>
        </div>
        @endif
    </div>
    @endif

    {{-- ══ TIMELINE DISTRIBUSI HARIAN ══ --}}
    <div>
        <button class="toggle-btn" @click="showTimeline = !showTimeline">
            <span>📅 Timeline Distribusi Harian ({{ $dists->count() }} entri · {{ number_format($cd->total_qty, 0, ',', '.') }} tabung · setoran Rp {{ number_format($cd->total_setoran, 0, ',', '.') }})</span>
            <span class="toggle-arrow" x-text="showTimeline ? '▲' : '▼'"></span>
        </button>
        <div x-show="showTimeline" x-transition class="u-mt-8px">
            @if($dists->count() > 0)
            <div class="u-overflow-hidden u-bd-1px_solid_border u-r-radius-sm">
            <div class="scroll-x">
            <table class="mob-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th class="r">Qty</th>
                        <th class="r">Harga/Tab</th>
                        <th class="r">Tagihan</th>
                        <th class="r">Setoran</th>
                        <th class="r">Sisa</th>
                        <th>Status</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($dists as $dist)
                    @php $nilai = $dist->qty * $dist->price_per_unit; $sisa = $nilai - $dist->paid_amount; @endphp
                    <tr class="{{ $dist->payment_status === 'deferred' ? 'u-bg-warn-soft' : '' }}">
                        <td>{{ $dist->dist_date->format('d/m/Y') }}</td>
                        <td class="r bold u-c-melon-dark">{{ number_format($dist->qty, 0, ',', '.') }}</td>
                        <td class="r u-c-text3">{{ number_format($dist->price_per_unit, 0, ',', '.') }}</td>
                        <td class="r u-c-info">Rp {{ number_format($nilai, 0, ',', '.') }}</td>
                        <td class="r u-c-melon-dark">Rp {{ number_format($dist->paid_amount, 0, ',', '.') }}</td>
                        <td class="r {{ $sisa > 0 ? 'u-c-danger' : 'u-c-melon-dark' }} {{ $sisa > 0 ? 'u-fw-600' : 'u-fw-400' }}">
                            {{ $sisa > 0 ? 'Rp '.number_format($sisa, 0, ',', '.') : '✓' }}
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
                        <td class="u-c-text3">{{ $dist->contract_note ?? $dist->notes ?? '-' }}</td>
                    </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    @php $sisaTotal = $cd->tagihan_distribusi - $cd->total_setoran; @endphp
                    <tr class="u-bg-melon-50 u-fw-700">
                        <td class="u-c-melon-dark">TOTAL</td>
                        <td class="r u-c-melon-dark">{{ number_format($cd->total_qty, 0, ',', '.') }}</td>
                        <td class="r u-c-text3 u-fw-400 u-fs-10px">avg Rp {{ number_format($cd->price_per_unit, 0, ',', '.') }}</td>
                        <td class="r u-c-info">Rp {{ number_format($cd->tagihan_distribusi, 0, ',', '.') }}</td>
                        <td class="r u-c-melon-dark">Rp {{ number_format($cd->total_setoran, 0, ',', '.') }}</td>
                        <td class="r {{ $sisaTotal > 0 ? 'u-c-danger' : 'u-c-melon-dark' }}">
                            {{ $sisaTotal > 0 ? 'Rp '.number_format($sisaTotal, 0, ',', '.') : '✓' }}
                        </td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
            </div>
            </div>
            @else
            <div class="u-ta-center u-p-20px u-c-text3 u-fs-12px u-bg-surface2 u-r-sm">
                Belum ada distribusi untuk {{ $customer->name }} bulan ini.
            </div>
            @endif
        </div>
    </div>

    {{-- ══ FORM EDIT MANUAL ══ --}}
    <div>
        <button class="toggle-btn" @click="showForm = !showForm">
            <span>✏️ Edit Data Manual &amp; Catatan</span>
            <span class="toggle-arrow" x-text="showForm ? '▲' : '▼'"></span>
        </button>
        <div x-show="showForm" x-transition class="u-mt-8px">
            <form method="POST" action="{{ route('contract-dist.update', $cd) }}"
                  class="u-bg-surface2 u-bd-1px_solid_border u-r-radius-sm u-p-12px">
                @csrf @method('PUT')
                <div class="edit-grid">

                    @if($isFlat)
                    <div>
                        <label class="field-label">
                            Qty Tabung "Ditinggalkan"
                            <span class="u-c-orange u-fw-400">→ offset ke kontrak flat</span>
                        </label>
                        <div class="u-d-flex u-gap-6px u-ai-center">
                            <input type="number" name="qty_ditinggalkan" value="{{ $cd->qty_ditinggalkan }}"
                                   min="0" max="{{ $cd->total_qty }}" class="field-input u-flex-1">
                            <span class="u-fs-11px u-c-text3">tab</span>
                        </div>
                        @if($cd->qty_ditinggalkan > 0)
                        <div class="u-fs-10px u-c-orange u-mt-4px">
                            = Rp {{ number_format($cd->qty_ditinggalkan * $cd->price_per_unit, 0, ',', '.') }}
                            → offset ke kontrak Rp {{ number_format($cd->offsetDariDistribusiAngga(), 0, ',', '.') }}
                        </div>
                        @endif
                    </div>
                    <div>
                        <label class="field-label">
                            Bayar Kontrak Tunai (Rp)
                            <span class="u-c-text3 u-fw-400">jika ada sisa kontrak yang dibayar cash</span>
                        </label>
                        <input type="number" name="bayar_kontrak_tunai" value="{{ $cd->bayar_kontrak_tunai }}"
                               min="0" max="{{ $cd->tagihan_kontrak }}" class="field-input">
                    </div>
                    @endif

                    <div>
                        <label class="field-label">📦 Catatan Distribusi</label>
                        <textarea name="catatan_distribusi" rows="3" class="edit-area"
                                  placeholder="Distribusi tgl 1-28, ada retur tgl 15...">{{ $cd->catatan_distribusi }}</textarea>
                    </div>
                    <div>
                        <label class="field-label">📋 Catatan Kontrak</label>
                        <textarea name="catatan_kontrak" rows="3" class="edit-area"
                                  placeholder="{{ $isFlat ? 'Kontrak flat 600rb, offset 33 tab...' : 'Sukmedi setor tgl 5, 10, 25...' }}">{{ $cd->catatan_kontrak }}</textarea>
                    </div>
                    <div class="{{ $isFlat ? '' : 'u-gc-1_-1' }}">
                        <label class="field-label">📝 Catatan Khusus</label>
                        <textarea name="catatan_khusus" rows="2" class="edit-area"
                                  placeholder="Perjanjian, masalah, dll...">{{ $cd->catatan_khusus }}</textarea>
                    </div>

                    <div class="u-gc-1_-1 u-d-flex u-ai-center u-jc-space-between u-gap-8px u-fxw-wrap">
                        @if(!$cd->is_cutoff && $period->status === 'open')
                        <div class="u-d-flex u-ai-center u-gap-6px u-fxw-wrap">
                            <label class="field-label u-m-0">Cutoff tanggal:</label>
                            <input type="date" name="cutoff_date" value="{{ date('Y-m-d') }}"
                                   class="field-input u-w-auto u-p-4px_8px u-fs-12px">
                            <span class="u-fs-10px u-c-text3">(kosongkan jika belum cutoff)</span>
                        </div>
                        @else
                        <div></div>
                        @endif
                        <button type="submit" class="btn-primary btn-sm">Simpan</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- ══ CATATAN RINGKASAN ══ --}}
    @if($cd->catatan_distribusi || $cd->catatan_kontrak || $cd->catatan_khusus)
    <div class="notes-grid-wrap">
    <div class="notes-grid">
        @if($cd->catatan_distribusi)
        <div class="note-card u-bg-info-soft u-bdc-info-line">
            <div class="note-label u-c-info">📦 Catatan Distribusi</div>
            <div class="note-body u-c-info-ink">{{ $cd->catatan_distribusi }}</div>
        </div>
        @endif
        @if($cd->catatan_kontrak)
        <div class="note-card {{ $isFlat ? 'u-bg-warn-soft' : 'u-bg-info-soft' }} {{ $isFlat ? 'u-bdc-warn' : 'u-bdc-info-line' }}">
            <div class="note-label {{ $isFlat ? 'u-c-orange' : 'u-c-info' }}">📋 Catatan Kontrak</div>
            <div class="note-body {{ $isFlat ? 'u-c-orange-ink' : 'u-c-info-ink' }}">{{ $cd->catatan_kontrak }}</div>
        </div>
        @endif
        @if($cd->catatan_khusus)
        <div class="note-card u-bg-subtle u-bdc-violet-soft">
            <div class="note-label u-c-violet">📝 Catatan Khusus</div>
            <div class="note-body u-c-violet-ink">{{ $cd->catatan_khusus }}</div>
        </div>
        @endif
    </div>
    </div>
    @endif

    </div>{{-- end cust-body --}}
</div>{{-- end cust-card --}}
@endforeach

</div>{{-- end x-data --}}
@endsection