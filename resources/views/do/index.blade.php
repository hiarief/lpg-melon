@extends('layouts.app')
@section('title', 'DO Agen')


@section('content')

{{-- ══════════════════════════════════════════════════════════════
    HEADER & PERIOD SELECTOR
══════════════════════════════════════════════════════════════ --}}

<div class="page-header-row">
    <div class="page-header-left">
        <span class="page-title">📦 DO Agen</span>

        <form method="GET" action="{{ route('do.index') }}" class="u-d-inline">
            <select name="period_id" onchange="this.form.submit()" class="field-select field-select-inline">
                @foreach($periods as $p)
                    <option value="{{ $p->id }}" {{ $p->id == $period->id ? 'selected' : '' }}>{{ $p->label }}</option>
                @endforeach
            </select>
        </form>

        @if($period->status === 'open')
            <span class="badge badge-green">🟢 Buka</span>
        @else
            <span class="badge badge-muted">🔒 Tutup</span>
        @endif
    </div>

    @if($period->status === 'open')
        <a href="{{route('do.create', ['period_id' => $period->id]) }}" class="btn-primary btn-sm">+ Input DO</a>
    @endif
    <form method="GET" action="{{ route('do.export-year') }}" class="u-d-inline-flex u-ai-center u-gap-6px">
        <select name="year" class="field-select field-select-inline">
            @for($y = date('Y'); $y >= 2020; $y--)
                <option value="{{ $y }}" {{ $y == date('Y') ? 'selected' : '' }}>{{ $y }}</option>
            @endfor
        </select>
        <button type="submit" class="btn-primary btn-sm">📥 Export Excel</button>
    </form>
</div>

{{-- ══════════════════════════════════════════════════════════════
     KALKULASI ANALISIS (PHP Block Terpusat)
══════════════════════════════════════════════════════════════ --}}
@php
    // ── Ringkasan DO Bulan Ini ────────────────────────────────────────────────
    $grandTotal   = $dos->sum('qty');
    $grandValue   = $dos->sum(fn ($d) => $d->qty * $d->price_per_unit);
    $grandBayar   = $dos->sum('paid_amount');
    $grandSurplus = $dos->sum(fn ($d) => $d->transfers->sum('surplus'));
    $grandPiutang = $grandValue - $grandBayar;

    // ── Carry-Over ───────────────────────────────────────────────────────────
    $coValue   = $carryoverDOs->sum(fn ($d) => $d->qty * $d->price_per_unit);
    $coBayar   = $carryoverDOs->sum('paid_amount');
    $coPiutang = $carryoverDOs->sum(fn ($d) => $d->remainingAmount());

    // ── Totals Gabungan ───────────────────────────────────────────────────────
    $totalNilaiAll   = $grandValue + $coValue;
    $totalBayarAll   = $grandBayar + $coBayar;
    $totalPiutangAll = $grandPiutang + $coPiutang;
    $rasioLunas      = $totalNilaiAll > 0 ? $totalBayarAll / $totalNilaiAll * 100 : 0;
    $pctPiutang      = $totalNilaiAll > 0 ? $totalPiutangAll / $totalNilaiAll * 100 : 0;

    // ── Ranking Piutang per Pangkalan ────────────────────────────────────────
    $rankPiutangDO = $outlets->map(function ($outlet) use ($dos, $carryoverDOs) {
        $outletDOs = $dos->where('outlet_id', $outlet->id);
        $coOutlet  = $carryoverDOs->where('outlet_id', $outlet->id);

        $nilai  = $outletDOs->sum(fn ($d) => $d->qty * $d->price_per_unit)
                + $coOutlet->sum(fn ($d) => $d->qty * $d->price_per_unit);
        $bayar  = $outletDOs->sum('paid_amount')
                + $coOutlet->sum('paid_amount');
        $piutang = $nilai - $bayar;

        return [
            'name'         => $outlet->name,
            'qty'          => $outletDOs->sum('qty'),
            'nilai'        => $nilai,
            'bayar'        => $bayar,
            'piutang'      => $piutang,
            'pct_lunas'    => $nilai > 0 ? round($bayar / $nilai * 100) : 100,
            'has_carryover'=> $coOutlet->count() > 0,
        ];
    })->filter(fn ($o) => $o['piutang'] > 0)->sortByDesc('piutang')->values();

@endphp


{{-- ══════════════════════════════════════════════════════════════
     REKAP DO PER TANGGAL — klik nilai DO per pangkalan untuk rincian
══════════════════════════════════════════════════════════════ --}}
@php
    $cellMeta = [
        'lunas'    => ['bg' => 'var(--c-ok-soft)', 'bd' => 'var(--c-ok)', 'fg' => 'var(--c-ok-ink)', 'label' => 'Lunas'],
        'sebagian' => ['bg' => 'var(--c-warn-soft)', 'bd' => 'var(--c-warn)', 'fg' => 'var(--c-warn-ink)', 'label' => 'Sebagian'],
        'belum'    => ['bg' => 'var(--c-danger-soft)', 'bd' => 'var(--c-danger)', 'fg' => 'var(--c-danger)', 'label' => 'Belum bayar'],
        'kosong'   => ['bg' => 'var(--c-subtle)', 'bd' => 'var(--c-line)', 'fg' => 'var(--c-text3)', 'label' => '—'],
    ];
@endphp

<div class="s-card">
    <div class="s-card-header u-d-flex u-fxw-wrap u-ai-center u-gap-8px">
        <span>📅 Rekap DO per Tanggal</span>
        <span class="u-ml-auto u-fs-10px u-fw-400 u-c-text3 u-font-style-italic">
            klik angka untuk rincian pembayaran
        </span>
    </div>

    {{-- Legend warna --}}
    <div class="u-d-flex u-fxw-wrap u-gap-14px u-p-0_18px_10px u-fs-10px u-c-text3">
        @foreach([
            ['var(--c-ok-soft)', 'var(--c-ok)', 'Lunas'],
            ['var(--c-warn-soft)', 'var(--c-warn)', 'Sebagian'],
            ['var(--c-danger-soft)', 'var(--c-danger)', 'Belum bayar'],
        ] as [$bg, $bd, $lbl])
            <span class="u-d-flex u-ai-center u-gap-4px">
                <span style="--v-bg:{{ $bg }};--v-bd:1px solid {{ $bd }}" class="u-w-12px u-h-12px u-r-xs v-bg v-bd"></span> {{ $lbl }}
            </span>
        @endforeach
        <span class="u-d-flex u-ai-center u-gap-4px">
            <span class="u-fw-700 u-c-violet">+</span> ada surplus transfer
        </span>
    </div>

    <div class="scroll-x">
        <table class="mob-table">
            <thead>
                <tr>
                    <th class="sticky-col-header">Pangkalan</th>
                    @for($d = 1; $d <= $daysInMonth; $d++)
                        <th class="day-cell-th">{{ $d }}</th>
                    @endfor
                    <th class="r">Total</th>
                    <th class="r">Nilai</th>
                </tr>
            </thead>
            <tbody>
                @foreach($outlets as $outlet)
                @php
                    $outletDOs   = $dos->where('outlet_id', $outlet->id);
                    $outletTotal = $outletDOs->sum('qty');
                    $outletValue = $outletDOs->sum(fn ($d) => $d->qty * $d->price_per_unit);
                @endphp
                <tr>
                    <td class="bold sticky-col sticky-col-body">{{ $outlet->name }}</td>

                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php
                        $dateStr = sprintf('%04d-%02d-%02d', $period->year, $period->month, $day);
                        $cellKey = $dateStr . '|' . $outlet->id;
                        $det     = $doDayDetail[$cellKey] ?? null;
                        $meta    = $det ? $cellMeta[$det['status']] : null;
                    @endphp
                    <td class="day-cell">
                        @if($det)
                            <button type="button"
                                class="do-cell-btn"
                                data-do-key="{{ $cellKey }}"
                                title="{{ $det['dateFmt'] }} — {{ $outlet->name }} · {{ $meta['label'] }}"
                                style="--cb-bg:{{ $meta['bg'] }};--cb-bd:{{ $meta['bd'] }};--cb-fg:{{ $meta['fg'] }}">
                                <span class="do-cell-qty">{{ $det['qty'] }}</span>
                                <span class="do-cell-info">{{ $det['sisa'] > 0 ? number_format($det['sisa']/1000, 0, ',', '.').'k' : '✓' }}</span>
                                @if($det['surplus'] > 0)
                                    <span class="do-cell-surplus">+{{ number_format($det['surplus']/1000, 0, ',', '.') }}k</span>
                                @endif
                            </button>
                        @else
                            <span class="u-c-gray-300">-</span>
                        @endif
                    </td>
                    @endfor

                    <td class="r bold {{ $outletTotal > 0 ? 'text-melon' : 'text-muted' }}">
                        {{ $outletTotal > 0 ? number_format($outletTotal, 0, ',', '.') : '-' }}
                    </td>
                    <td class="r text-secondary">
                        {{ $outletTotal > 0 ? 'Rp '.number_format($outletValue, 0, ',', '.') : '-' }}
                    </td>
                </tr>
                @endforeach

                {{-- Row Total --}}
                <tr class="total-row">
                    <td class="bold sticky-col sticky-col-total">TOTAL</td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php
                        $dateStr  = sprintf('%04d-%02d-%02d', $period->year, $period->month, $day);
                        $dayTotal = $dos->filter(fn ($d) => $d->do_date->format('Y-m-d') === $dateStr)->sum('qty');
                    @endphp
                    <td class="day-cell">{{ $dayTotal ?: '-' }}</td>
                    @endfor
                    <td class="r">{{ number_format($grandTotal, 0, ',', '.') }}</td>
                    <td class="r">Rp {{ number_format($grandValue, 0, ',', '.') }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

{{-- ══════════════════════════════════════════════════════════════
     MODAL DETAIL — SENGAJA DI LUAR .s-card
     (.s-card punya overflow:hidden yang akan memotong position:fixed)
══════════════════════════════════════════════════════════════ --}}
<div id="doModal" role="dialog" aria-modal="true" aria-labelledby="doModalTitle">
    <div class="do-modal-backdrop" data-modal-close></div>

    <div class="do-modal-panel">
        <div class="do-modal-head">
            <div class="u-flex-1 u-minw-0">
                <div id="doModalTitle" class="do-modal-title"></div>
                <div class="do-modal-subrow">
                    <span id="doModalBadge" class="do-modal-badge"></span>
                    <span id="doModalSub" class="do-modal-sub"></span>
                </div>
            </div>
            <button type="button" class="do-modal-x" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div id="doModalBody" class="do-modal-body"></div>
    </div>
</div>
{{-- ══════════════════════════════════════════════════════════════
     KPI CARDS
══════════════════════════════════════════════════════════════ --}}
<div class="kpi-grid">
    <div class="card kpi-card" data-accent="orange">
        <div class="kpi-label">Total DO Diterima</div>
        <div class="kpi-value text-orange">{{ number_format($grandTotal, 0, ',', '.') }} tab</div>
        <div class="kpi-sub">Rp {{ number_format($grandValue, 0, ',', '.') }}</div>
    </div>

    <div class="card kpi-card" data-accent="melon">
        <div class="kpi-label">Total Terbayar ke Agen</div>
        <div class="kpi-value text-melon">Rp {{ number_format($totalBayarAll, 0, ',', '.') }}</div>
        <div class="kpi-sub">{{ number_format($rasioLunas, 1, ',', '.') }}% dari nilai DO</div>
    </div>

    <div class="card kpi-card" data-accent="blue">
        <div class="kpi-label">Piutang ke Agen</div>
        <div class="kpi-value {{ $totalPiutangAll > 0 ? 'text-red' : 'text-melon' }}">
            {{ $totalPiutangAll > 0 ? 'Rp '.number_format($totalPiutangAll, 0, ',', '.') : '✓ Lunas' }}
        </div>
        <div class="kpi-sub">{{ number_format($pctPiutang, 1, ',', '.') }}% · termasuk carry-over</div>
    </div>

    <div class="card kpi-card" data-accent="purple">
        <div class="kpi-label">Surplus Transfer</div>
        <div class="kpi-value text-blue">Rp {{ number_format($grandSurplus, 0, ',', '.') }}</div>
        <div class="kpi-sub">dari transfer ke rek utama</div>
    </div>
</div>


{{-- ══════════════════════════════════════════════════════════════
     RANKING PIUTANG PER PANGKALAN
══════════════════════════════════════════════════════════════ --}}
@if($rankPiutangDO->count() > 0)
<div class="s-card">
    <div class="s-card-header">🏆 Ranking Piutang per Pangkalan</div>
    <div class="scroll-x">
        <table class="mob-table freeze-2">
            <thead>
                <tr>
                    <th class="u-w-28px">#</th>
                    <th>Pangkalan</th>
                    <th class="r">Nilai DO</th>
                    <th class="r">Terbayar</th>
                    <th class="r">Piutang</th>
                    <th class="u-minw-120px">Progres</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @php $rankColors = ['var(--c-danger)','var(--c-orange)','var(--c-orange)','var(--c-warn-ink)','var(--c-text2)']; @endphp

                @foreach($rankPiutangDO as $i => $rp)
                @php
                    $rColor    = $rankColors[$i] ?? 'var(--c-text3)';
                    $barColor  = $rp['pct_lunas'] >= 70 ? 'var(--c-ok)' : ($rp['pct_lunas'] >= 40 ? 'var(--c-warn)' : 'var(--c-danger)');
                    $pctShare  = $totalPiutangAll > 0 ? round($rp['piutang'] / $totalPiutangAll * 100) : 0;

                    [$sLbl, $sBadge] = match(true) {
                        $rp['pct_lunas'] === 0    => ['Belum',          'badge-red'],
                        $rp['pct_lunas'] < 50     => ['Sebagian kecil', 'badge-orange'],
                        $rp['pct_lunas'] < 80     => ['Sebagian',       'badge-blue'],
                        default                   => ['Hampir lunas',   'badge-green'],
                    };
                @endphp
                <tr>
                    <td>
                        <span class="rank-badge" style="--rank-color:{{ $rColor }}">{{ $i + 1 }}</span>
                    </td>
                    <td class="bold">
                        {{ $rp['name'] }}
                        @if($rp['has_carryover'])
                            <span class="co-tag">↩ c/o</span>
                        @endif
                    </td>
                    <td class="r">Rp {{ number_format($rp['nilai'], 0, ',', '.') }}</td>
                    <td class="r text-melon">Rp {{ number_format($rp['bayar'], 0, ',', '.') }}</td>
                    <td class="r bold v-c" style="--v-c:{{ $rColor }}">Rp {{ number_format($rp['piutang'], 0, ',', '.') }}</td>
                    <td>
                        <div class="mini-progress-label">{{ $rp['pct_lunas'] }}% · {{ $pctShare }}% total</div>
                        <div class="mini-progress-track">
                            <div class="mini-progress-fill v-w" style="--v-w:{{ $rp['pct_lunas'] }}%;--mini-color:{{ $barColor }}"></div>
                        </div>
                    </td>
                    <td><span class="badge {{ $sBadge }}">{{ $sLbl }}</span></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@else
<div class="notice-success empty-state pad-sm">
    ✅ Semua pangkalan sudah lunas — tidak ada piutang DO
</div>
@endif


{{-- ══════════════════════════════════════════════════════════════
     DETAIL LIST DO BARU
══════════════════════════════════════════════════════════════ --}}
<div class="s-card">
    <div class="s-card-header">📋 DO Baru Bulan Ini</div>
    <div class="scroll-x">
        <table class="mob-table">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Pangkalan</th>
                    <th class="r">Qty</th>
                    <th class="r">Harga</th>
                    <th class="r">Nilai DO</th>
                    <th class="r">Terbayar</th>
                    <th class="r">Surplus</th>
                    <th>Status</th>
                    @if($period->status === 'open') <th>Aksi</th> @endif
                </tr>
            </thead>
            <tbody>
                @forelse($dos as $do)
                <tr class="{{ ($prevDay ?? null) !== ($prevDay = $do->do_date->format('Y-m-d')) ? 'day-start' : '' }}">
                    <td>{{ $do->do_date->format('d/m/Y') }}</td>
                    <td class="bold">{{ $do->outlet->name }}</td>
                    <td class="r bold">{{ number_format($do->qty, 0, ',', '.') }}</td>
                    <td class="r">Rp {{ number_format($do->price_per_unit, 0, ',', '.') }}</td>
                    <td class="r bold">Rp {{ number_format($do->qty * $do->price_per_unit, 0, ',', '.') }}</td>
                    <td class="r">Rp {{ number_format($do->paid_amount, 0, ',', '.') }}</td>
                    <td class="r text-blue">Rp {{ number_format($do->transfers->sum('surplus'), 0, ',', '.') }}</td>
                    <td>
                        @if($do->payment_status === 'paid')
                            <span class="badge badge-green">✓ Lunas</span>
                        @elseif($do->payment_status === 'partial')
                            <span class="badge badge-orange">⚡ Sebagian</span>
                        @else
                            <span class="badge badge-red">✗ Belum</span>
                        @endif
                    </td>
                    @if($period->status === 'open')
                    <td>
                        <div class="action-links">
                            <a href="{{ route('do.edit', $do) }}" class="link-edit">Edit</a>
                            <form method="POST" action="{{ route('do.destroy', $do) }}" class="inline-form" onsubmit="return confirm('Hapus DO ini?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="link-btn danger" {{ $do->transfers()->count() > 0 ? 'disabled' : '' }}>
                                    {{ $do->transfers()->count() > 0 ? '🔒' : 'Hapus' }}
                                </button>
                            </form>
                        </div>
                    </td>
                    @endif
                </tr>
                @empty
                <tr>
                    <td colspan="{{ $period->status === 'open' ? 9 : 8 }}" class="empty-row-cell">Belum ada DO baru untuk periode ini.</td>
                </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="total-row">
                    <td colspan="2" class="bold">Total</td>
                    <td class="r bold">{{ number_format($dos->sum('qty'), 0, ',', '.') }}</td>
                    <td class="r"></td>
                    <td class="r bold">Rp {{ number_format($dos->sum(fn($d) => $d->qty * $d->price_per_unit), 0, ',', '.') }}</td>
                    <td class="r bold">Rp {{ number_format($dos->sum('paid_amount'), 0, ',', '.') }}</td>
                    <td class="r bold">Rp {{ number_format($grandSurplus, 0, ',', '.') }}</td>
                    <td></td>
                    @if($period->status === 'open') <td></td> @endif
                </tr>
            </tfoot>
        </table>
    </div>
</div>


{{-- ══════════════════════════════════════════════════════════════
     CARRY-OVER DO
══════════════════════════════════════════════════════════════ --}}
@if($carryoverDOs->count() > 0)
<div class="s-card card-accent-orange">
    <div class="s-card-header s-card-header-warning">
        <span>↩️ Piutang DO Carry-Over (dari bulan lalu)</span>
        <span class="badge badge-orange">
            {{ number_format($carryoverDOs->sum('qty'), 0, ',', '.') }} tab · Rp {{ number_format($carryoverDOs->sum(fn ($d) => $d->qty * $d->price_per_unit), 0, ',', '.') }}
        </span>
    </div>

    <div class="warning-note">
        ⚠️ Ini hanya <strong>piutang pembayaran</strong> ke agen dari bulan lalu. Stoknya sudah terhitung di Stok Awal
        ({{ number_format($period->opening_stock, 0, ',', '.') }} tabung) — tidak dihitung ulang.
    </div>

    <div class="scroll-x">
        <table class="mob-table">
            <thead>
                <tr>
                    <th>Tgl DO (asli)</th>
                    <th>Pangkalan</th>
                    <th class="r">Qty</th>
                    <th class="r">Nilai</th>
                    <th class="r">Terbayar</th>
                    <th class="r">Surplus</th>
                    <th class="r">Sisa</th>
                    <th>Status</th>
                    @if($period->status === 'open') <th>Aksi</th> @endif
                </tr>
            </thead>
            <tbody>
                @foreach($carryoverDOs as $do)
                <tr class="{{ ($prevDay ?? null) !== ($prevDay = $do->do_date->format('Y-m-d')) ? 'day-start' : '' }}">
                    <td class="text-muted">{{ $do->do_date->format('d/m/Y') }}</td>
                    <td class="bold">{{ $do->outlet->name }}</td>
                    <td class="r bold">{{ number_format($do->qty, 0, ',', '.') }}</td>
                    <td class="r">Rp {{ number_format($do->qty * $do->price_per_unit, 0, ',', '.') }}</td>
                    <td class="r text-melon">Rp {{ number_format($do->paid_amount, 0, ',', '.') }}</td>
                    <td class="r text-blue">Rp {{ number_format($do->transfers->sum('surplus'), 0, ',', '.') }}</td>
                    <td class="r bold {{ $do->remainingAmount() > 0 ? 'text-red' : 'text-melon' }}">
                        Rp {{ number_format($do->remainingAmount(), 0, ',', '.') }}
                    </td>
                    <td>
                        @if($do->payment_status === 'paid')
                            <span class="badge badge-green">✓ Lunas</span>
                        @elseif($do->payment_status === 'partial')
                            <span class="badge badge-orange">⚡ Sebagian</span>
                        @else
                            <span class="badge badge-red">✗ Belum</span>
                        @endif
                    </td>
                    @if($period->status === 'open')
                    <td>
                        <div class="action-links">
                            <a href="{{ route('do.edit', $do) }}" class="link-edit">Edit</a>
                            <form method="POST" action="{{ route('do.destroy', $do) }}" class="inline-form" onsubmit="return confirm('Hapus DO carry-over ini?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="link-btn danger">Hapus</button>
                            </form>
                        </div>
                    </td>
                    @endif
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="total-row">
                    <td colspan="2" class="bold">Total</td>
                    <td class="r bold">{{ number_format($carryoverDOs->sum('qty'), 0, ',', '.') }}</td>
                    <td class="r bold">Rp {{ number_format($carryoverDOs->sum(fn($d) => $d->qty * $d->price_per_unit), 0, ',', '.') }}</td>
                    <td class="r bold">Rp {{ number_format($carryoverDOs->sum(fn($d) => $d->paid_amount + $d->transfers->sum('surplus')), 0, ',', '.') }}</td>
                    <td class="r bold">Rp {{ number_format($carryoverDOs->sum(fn($d) => $d->transfers->sum('surplus')), 0, ',', '.') }}</td>
                    <td class="r bold">Rp {{ number_format($carryoverDOs->sum(fn($d) => $d->remainingAmount()), 0, ',', '.') }}</td>
                    <td></td>
                    @if($period->status === 'open') <td></td> @endif
                </tr>
            </tfoot>

        </table>
    </div>
</div>
@endif

@endsection


@push('scripts')
    <script>
        // ── Modal detail per tanggal DO (vanilla JS) ─────────────────────────────
        (function () {
            const DATA = @json($doDayDetail);

            const DAY_META = {
                'lunas':         { tone: 'ok',     label: 'Lunas'         },
                'sebagian':      { tone: 'warn',   label: 'Sebagian'      },
                'belum':         { tone: 'danger', label: 'Belum bayar'   },
                'transfer-saja': { tone: 'violet', label: 'Transfer saja' },
                'kosong':        { tone: 'muted',  label: '—'             },
            };
            const DO_STATUS = {
                'paid':    { tone: 'ok',     label: 'Lunas'    },
                'partial': { tone: 'warn',   label: 'Sebagian' },
                'unpaid':  { tone: 'danger', label: 'Belum'    },
            };

            const esc = s => String(s == null ? '' : s)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#39;');

            const rp = v => 'Rp ' + (Number(v) || 0).toLocaleString('id-ID');
            const rpK = v => (Number(v) || 0).toLocaleString('id-ID') + 'k';

            const modal = document.getElementById('doModal');
            const titleEl = document.getElementById('doModalTitle');
            const badgeEl = document.getElementById('doModalBadge');
            const subEl   = document.getElementById('doModalSub');
            const bodyEl  = document.getElementById('doModalBody');
            if (!modal) return;

            function statCard(label, value, tone) {
                return '<div class="dm-stat tone-' + tone + '">'
                     +   '<div class="dm-stat-l">' + esc(label) + '</div>'
                     +   '<div class="dm-stat-v">' + esc(value) + '</div>'
                     + '</div>';
            }

            function render(key) {
                const d = DATA[key];
                if (!d) return;
                const m = DAY_META[d.status] || DAY_META.kosong;

                titleEl.textContent = d.outlet + ' — ' + d.dateFmt;
                badgeEl.textContent = m.label;
                badgeEl.className = 'do-modal-badge tone-' + m.tone;
                subEl.textContent = d.qty + ' tabung · ' + d.dos.length + ' DO';

                let html = '';

                // ── Ringkasan angka ──
                html += '<div class="dm-grid2">';
                html += statCard('Nilai DO', rp(d.nilai), 'muted');
                html += statCard('Sudah dibayar', rp(d.bayar), 'ok');
                html += d.sisa > 0
                    ? statCard('Harus dibayar (sisa)', rp(d.sisa), 'danger')
                    : statCard('Harus dibayar (sisa)', '✓ Lunas', 'ok');
                html += d.surplus > 0
                    ? statCard('Surplus transfer', rp(d.surplus), 'violet')
                    : statCard('Surplus transfer', '—', 'muted');
                html += '</div>';

                // ── DO tanggal ini ──
                html += '<div><div class="dm-sec-title">📦 DO Pangkalan Ini</div>';
                if (d.dos.length === 0) {
                    html += '<div class="dm-empty">Tidak ada DO pada tanggal ini.</div>';
                } else {
                    html += '<div class="dm-stack">';
                    d.dos.forEach(function (r) {
                        const st = DO_STATUS[r.status] || DO_STATUS.unpaid;
                        html += '<div class="dm-card">'
                             +   '<div class="dm-row">'
                             +     '<div class="dm-grow">'
                             +       '<div class="dm-name">DO ' + esc(r.qty) + ' tab</div>'
                             +       '<div class="dm-sub">' + esc(r.qty) + ' tab × ' + esc(rp(r.price)) + ' = ' + esc(rp(r.total)) + '</div>'
                             +     '</div>'
                             +     '<span class="dm-pill tone-' + st.tone + '">' + esc(st.label) + '</span>'
                             +   '</div>'
                             +   '<div class="dm-line">'
                             +     '<span class="dm-ok">Dibayar: <strong>' + esc(rp(r.paid)) + '</strong></span>'
                             +     '<span class="' + (r.sisa > 0 ? 'dm-danger' : 'dm-ok') + '">Sisa: <strong>' + esc(r.sisa > 0 ? rp(r.sisa) : '✓ Lunas') + '</strong></span>'
                             +   '</div>';

                        if (r.payments.length > 0) {
                            html += '<div class="dm-pay">'
                                 +  '<div class="dm-pay-t">Dibayar via transfer:</div>';
                            r.payments.forEach(function (pp) {
                                html += '<div class="dm-pay-r">'
                                     +    '<span>TF #' + esc(pp.id) + ' · ' + esc(pp.dateFmt) + '</span>'
                                     +    '<span class="dm-strong">' + esc(rp(pp.alloc)) + '</span>'
                                     +  '</div>';
                            });
                            html += '</div>';
                        } else if (r.sisa > 0) {
                            html += '<div class="dm-pay dm-danger">'
                                 +  '⚠ Belum ada transfer yang melunasi DO ini</div>';
                        }

                        html += '</div>';
                    });
                    html += '</div>';
                }
                html += '</div>';

                // ── Transfer yang melunasi DO pada sel ini ──
                var tfList = [];
                d.dos.forEach(function (x) {
                    x.payments.forEach(function (pp) { tfList.push(pp); });
                });

                if (tfList.length > 0) {
                    html += '<div><div class="dm-sec-title">🏦 Transfer yang Melunasi</div>';
                    html += '<div class="dm-stack">';
                    tfList.forEach(function (t) {
                        html += '<div class="dm-tf">'
                             +   '<div class="dm-row">'
                             +     '<div>'
                             +       '<div class="dm-tf-title">Transfer #' + esc(t.id) + '</div>'
                             +       '<div class="dm-sub">transfer ' + esc(t.dateFmt) + ' · dialokasikan ke DO ini: ' + esc(rp(t.alloc)) + '</div>'
                             +     '</div>'
                             +     '<div class="dm-end">'
                             +       (t.surplus > 0
                                        ? '<div class="dm-tf-surplus">+ surplus ' + esc(rp(t.surplus)) + '</div>'
                                        : '')
                             +     '</div>'
                             +   '</div>'
                             + '</div>';
                    });
                    html += '</div></div>';
                }

                // ── Catatan penutup ──
                if (d.sisa > 0) {
                    const n = d.dos.filter(function (x) { return x.sisa > 0; }).length;
                    html += '<div class="dm-note tone-danger">'
                         +   '<strong>Harus dibayar:</strong> ' + esc(rp(d.sisa))
                         +   ' untuk ' + esc(n) + ' DO yang belum lunas</div>';
                }
                if (d.surplus > 0) {
                    html += '<div class="dm-note tone-violet">'
                         +   '<strong>Surplus:</strong> ' + esc(rp(d.surplus))
                         +   ' masuk tabungan (tidak dihitung pengeluaran)</div>';
                }

                bodyEl.innerHTML = html;
            }

            let openedAt = 0;

            function openModal(key) {
                if (!DATA[key]) return;
                render(key);
                modal.classList.add('is-open');
                document.body.style.overflow = 'hidden';
                openedAt = Date.now();
            }
            function closeModal(force) {
                // Guard: abaikan close dalam 300ms pertama — mencegah klik ganda
                // yang tidak sengaja mengenai backdrop sesaat setelah modal dibuka
                if (!force && Date.now() - openedAt < 300) return;
                modal.classList.remove('is-open');
                document.body.style.overflow = '';
            }

            // Klik tombol tanggal — listener langsung per tombol (paling andal)
            document.querySelectorAll('[data-do-key]').forEach(function (b) {
                b.addEventListener('click', function (ev) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    openModal(b.getAttribute('data-do-key'));
                });
            });

            // Tutup: backdrop, tombol ×, dan Escape
            modal.querySelectorAll('[data-modal-close]').forEach(function (el) {
                el.addEventListener('click', function (ev) {
                    ev.preventDefault();
                    closeModal();
                });
            });
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && modal.classList.contains('is-open')) closeModal(true);
            });

            // Deep-link: ?do_day=YYYY-MM-DD langsung membuka modal
            const qs = new URLSearchParams(location.search).get('do_key');
            if (qs && DATA[qs]) { openModal(qs); }

            // Ekspos untuk keperluan uji
            window.doDayDetailModal = { open: openModal, close: closeModal, data: DATA };
        })();

    </script>
@endpush
