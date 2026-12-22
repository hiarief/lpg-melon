@extends('layouts.app')
@section('title', 'Transfer & Setoran')

@section('content')

{{--
    Semua kalkulasi berat (tren harian, komposisi kurir, indikator, mutasi saldo)
    telah dipindahkan ke TransferController. View ini hanya bertanggung jawab
    pada presentasi data.
--}}


<div x-data="{ tabActive: 'setoran' }">

    {{-- ══ HEADER ══ --}}
    <div class="page-header-row">
        <div class="page-header-left">
            <span class="page-title">🏦 Transfer & Setoran</span>
            <form method="GET" action="{{ route('transfer.index') }}">
                <select name="period_id" onchange="this.form.submit()" class="field-select field-select-inline">
                    @foreach($periods as $p)
                        <option value="{{ $p->id }}" @selected($p->id == $period->id)>{{ $p->label }}</option>
                    @endforeach
                </select>
            </form>
        </div>
    </div>

    {{-- ══ SUMMARY CARDS ══ --}}
    @php
        $keluarRekUtama = $totalTransferred - $totalSurplus; // nominal transfer tanpa surplus
        $totalPemakaian = $withdrawals->sum('amount');
    @endphp
    <div class="u-d-grid u-gtc-1fr_1fr u-gap-8px u-mb-10px">
        @foreach([
            ['Saldo Awal Penampung',        'Rp '.number_format($period->opening_penampung, 0, ',', '.'), 'var(--c-info)'],
            ['Total Masuk (Setoran Kurir)',  'Rp '.number_format($totalDeposited, 0, ',', '.'),            'var(--melon-dark)'],
            ['Total Keluar (ke Rek Utama)',  'Rp '.number_format($keluarRekUtama, 0, ',', '.'),             'var(--c-danger)'],
            ['Total Pemakaian Penampung',   'Rp '.number_format($totalPemakaian, 0, ',', '.'),             'var(--c-danger)'],
            ['Total Biaya Admin',            'Rp '.number_format($totalAdmin, 0, ',', '.'),                 'var(--c-danger)'],
        ] as [$label, $value, $color])
        <div class="card u-p-10px_12px u-bdl-3px">
            <div class="u-fs-10px u-c-text3">{{ $label }}</div>
            <div style="--v-c:{{ $color }}" class="u-fs-16px u-fw-600 v-c">{{ $value }}</div>
        </div>
        @endforeach

        {{-- Surplus (Tabungan) --}}
        <div class="card u-gc-span_2 u-p-10px_12px u-bdl-3px">
            <div class="u-fs-10px u-c-text3">Surplus (Tabungan)</div>
            <div class="u-fs-16px u-fw-600 u-c-melon-dark">
                Rp {{ number_format($totalSurplus, 0, ',', '.') }}
            </div>
        </div>

        <div class="card u-gc-span_2 u-p-10px_12px u-bdl-3px">
            <div class="u-fs-10px u-c-text3">Saldo Penampung Saat Ini</div>
            <div class="u-fs-18px u-fw-700 {{ $penampungNow >= 0 ? 'u-c-orange' : 'u-c-danger' }}">
                Rp {{ number_format($penampungNow, 0, ',', '.') }}
            </div>
            <div class="u-fs-10px u-c-text3">
                = {{ number_format($period->opening_penampung, 0, ',', '.') }}
                + {{ number_format($totalDeposited, 0, ',', '.') }}
                − {{ number_format($keluarRekUtama, 0, ',', '.') }}
                − {{ number_format($totalSurplus, 0, ',', '.') }} (tabungan)
                − {{ number_format($totalPemakaian, 0, ',', '.') }} (pemakaian)
            </div>
        </div>
    </div>

    {{-- ══ TAB STRIP ══ --}}
    <div class="tf-tab-strip">
        @foreach([
            ['setoran',  '<path d="M8 11V4m0 7-3-3m3 3 3-3"/><rect x="2" y="13" width="12" height="1.5" rx=".75"/>',  'Setoran'],
            ['transfer', '<path d="M8 5v7M8 5l-3 3M8 5l3 3"/><rect x="2" y="2" width="12" height="1.5" rx=".75"/>',   'Transfer'],
            ['riwayat',  '<circle cx="8" cy="8" r="6"/><path d="M8 5v3.5l2 2"/>',                                      'Riwayat'],
        ] as [$tab, $svgPath, $label])
        <button class="tf-tab-btn" :class="tabActive==='{{ $tab }}'?'active':''" @click="tabActive='{{ $tab }}'">
            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">{!! $svgPath !!}</svg>
            {{ $label }}
        </button>
        @endforeach
    </div>

    {{-- ══════════════════════════════════════════════════════════════
         TAB: SETORAN
    ══════════════════════════════════════════════════════════════ --}}
    <div x-show="tabActive==='setoran'" x-cloak>

        @if($period->status === 'open')
        <div class="s-card">
            <div class="s-card-header">+ Input Setoran Kurir ke Rekening Penampung</div>
            <div class="u-p-12px_14px">
                <form method="POST" action="{{ route('transfer.deposit.store') }}" class="u-d-flex u-fxd-column u-gap-10px">
                    @csrf
                    <input type="hidden" name="period_id" value="{{ $period->id }}">
                    <div class="u-d-grid u-gtc-1fr_1fr u-gap-10px">
                        <div>
                            <label class="field-label">Kurir</label>
                            <select name="courier_id" class="field-select" required>
                                @foreach($couriers as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="field-label">Tanggal Transfer</label>
                            <input type="date" name="deposit_date" value="{{ $period->defaultDate() }}" min="{{ $period->firstDate() }}" max="{{ $period->lastDate() }}" class="field-input" required>
                        </div>
                        <div>
                            <label class="field-label">Nominal Transfer (Rp)</label>
                            <input type="number" name="amount" min="1" max="100000000" class="field-input" required>
                        </div>
                        <div>
                            <label class="field-label">Biaya Admin (Rp)</label>
                            <input type="number" name="admin_fee" value="0" min="0" class="field-input">
                        </div>
                        <div>
                            <label class="field-label">No. Referensi</label>
                            <input type="text" name="reference_no" class="field-input" placeholder="Opsional">
                        </div>
                        <div>
                            <label class="field-label">Catatan</label>
                            <input type="text" name="notes" class="field-input" placeholder="Opsional">
                        </div>
                    </div>
                    <div><button type="submit" class="btn-primary">✅ Simpan Setoran</button></div>
                </form>
            </div>
        </div>
        @endif

        <div class="s-card">
            <div class="s-card-header">📋 Daftar Setoran Kurir</div>
            <div class="scroll-x">
                <table class="mob-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Kurir</th>
                            <th class="r">Nominal</th>
                            <th class="r">Admin</th>
                            <th class="r">Bersih</th>
                            <th>No. Ref</th>
                            @if($period->status === 'open') <th>Aksi</th> @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($deposits as $dep)
                        <tr class="{{ ($prevDay ?? null) !== ($prevDay = $dep->deposit_date->format('Y-m-d')) ? 'day-start' : '' }}">
                            <td>{{ $dep->deposit_date->format('d/m/Y') }}</td>
                            <td class="bold">{{ $dep->courier->name }}</td>
                            <td class="r">Rp {{ number_format($dep->amount + $dep->admin_fee, 0, ',', '.') }}</td>
                            <td class="r {{ $dep->admin_fee > 0 ? 'u-c-danger' : 'u-c-text3' }}">
                                {{ $dep->admin_fee > 0 ? 'Rp ' . number_format($dep->admin_fee, 0, ',', '.') : '—' }}
                            </td>
                            <td class="r bold u-c-melon-dark">Rp {{ number_format($dep->amount, 0, ',', '.') }}</td>
                            <td class="u-c-text3">{{ $dep->reference_no ?: '—' }}</td>
                            @if($period->status === 'open')
                            <td>
                                <form method="POST" action="{{ route('transfer.deposit.destroy', $dep) }}" class="u-d-inline"onsubmit="return confirm('Hapus setoran ini?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="link-btn u-c-danger">Hapus</button>
                                </form>
                            </td>
                            @endif
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="u-ta-center u-p-20px u-c-text3">Belum ada setoran.</td>
                        </tr>
                        @endforelse
                        <tr class="total-row">
                            <td colspan="2" class="bold">TOTAL</td>
                            <td class="r bold">Rp {{ number_format($totalNominal, 0, ',', '.') }}</td>
                            <td class="r bold">
                                {{ $totalAdmin > 0 ? 'Rp ' . number_format($totalAdmin, 0, ',', '.') : '—' }}
                            </td>
                            <td class="r bold">Rp {{ number_format($totalBersih, 0, ',', '.') }}</td>
                            <td colspan="{{ $period->status === 'open' ? 2 : 1 }}"></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>{{-- /tab setoran --}}

    {{-- ══════════════════════════════════════════════════════════════
         TAB: TRANSFER
    ══════════════════════════════════════════════════════════════ --}}
    <div x-show="tabActive==='transfer'" x-cloak
        x-data="{
            doId: '',
            amount: '',
            sisa: @js($allUnpaidDOs->mapWithKeys(fn ($d) => [$d->id => $d->remainingAmount()])),
            pilihDo() { this.amount = this.sisa[this.doId] ?? '' }
        }">

    @php
        // Kelompok DO belum lunas (sudah diurutkan controller: prev → CO → bulan ini)
        $carryoverDOs  = $allUnpaidDOs->filter(fn($d) => str_contains($d->notes ?? '', 'Carry-over'));
        $unpaidDOs     = $allUnpaidDOs->reject(fn($d) => str_contains($d->notes ?? '', 'Carry-over'))
                                      ->where('period_id', $period->id);
        $prevUnpaidDOs = $allUnpaidDOs->where('period_id', '<', $period->id);
    @endphp

        @if($period->status === 'open')
        <div class="s-card">
            <div class="s-card-header">+ Transfer Rekening Penampung → Rekening Utama</div>
            <div class="u-p-12px_14px">
                <form method="POST" action="{{ route('transfer.account.store') }}">
                    @csrf
                    <input type="hidden" name="period_id" value="{{ $period->id }}">
                    <input type="hidden" name="alloc_mode" value="manual">

                    {{-- Tabel piutang DO (3 kelompok jelas, tanpa double-count) --}}
                    @if($allUnpaidDOs->count() > 0)
                    <div class="u-mb-12px u-r-sm u-overflow-hidden u-bd-1px_solid_danger-line">
                        <div class="u-bg-danger u-p-8px_12px u-d-flex u-jc-space-between u-ai-center u-fxw-wrap u-gap-6px">
                            <span class="u-fs-11px u-fw-600 u-c-white">⚠ DO Belum Lunas</span>
                            <span class="u-fs-11px u-fw-600 u-c-white">
                                Total: Rp {{ number_format($totalPiutangDO, 0, ',', '.') }}
                                @if($prevUnpaidDOs->count() > 0)
                                · <span class="u-opacity-p75">Bawaan: Rp {{ number_format($prevUnpaidDOs->sum(fn($u) => $u->remainingAmount()), 0, ',', '.') }}</span>
                                @endif
                                · <span class="u-opacity-p75">Carry-over: Rp {{ number_format($allUnpaidDOs->filter(fn($u) => str_contains($u->notes ?? '', 'Carry-over'))->sum(fn($u) => $u->remainingAmount()), 0, ',', '.') }}</span>
                                · <span class="u-opacity-p75">Bulan ini: Rp {{ number_format($unpaidDOs->sum(fn($u) => $u->remainingAmount()), 0, ',', '.') }}</span>
                            </span>
                        </div>
                        <div class="scroll-x">
                            <table class="mob-table">
                                <thead>
                                    <tr>
                                        <th>Pangkalan</th><th>Tgl DO</th>
                                        <th class="r">Qty</th><th class="r">Total DO</th>
                                        <th class="r">Terbayar</th><th class="r u-c-danger">Sisa</th>
                                        <th>Kategori</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {{-- 1. Piutang bawaan periode lalu (belum di-carry-over) --}}
                                    @foreach($prevUnpaidDOs as $udo)
                                    <tr class="u-bg-subtle">
                                        <td class="bold">{{ $udo->outlet->name }}</td>
                                        <td class="u-c-text3">{{ $udo->do_date->format('d/m/Y') }}</td>
                                        <td class="r">{{ number_format($udo->qty, 0, ',', '.') }}</td>
                                        <td class="r">Rp {{ number_format($udo->qty * $udo->price_per_unit, 0, ',', '.') }}</td>
                                        <td class="r u-c-melon-dark">Rp {{ number_format($udo->paid_amount, 0, ',', '.') }}</td>
                                        <td class="r bold u-c-danger">Rp {{ number_format($udo->remainingAmount(), 0, ',', '.') }}</td>
                                        <td><span class="badge badge-muted u-fs-10px">↩ Bawaan</span></td>
                                    </tr>
                                    @endforeach

                                    {{-- 2. Carry-over (wakil sisa piutang periode lalu) --}}
                                    @foreach($carryoverDOs as $udo)
                                    <tr class="u-bg-warn-soft">
                                        <td class="bold">
                                            {{ $udo->outlet->name }}
                                            <span class="u-fs-10px u-c-orange">↩carry</span>
                                        </td>
                                        <td class="u-c-text3">{{ $udo->do_date->format('d/m/Y') }}</td>
                                        <td class="r">{{ number_format($udo->qty, 0, ',', '.') }}</td>
                                        <td class="r">Rp {{ number_format($udo->qty * $udo->price_per_unit, 0, ',', '.') }}</td>
                                        <td class="r u-c-melon-dark">Rp {{ number_format($udo->paid_amount, 0, ',', '.') }}</td>
                                        <td class="r bold u-c-danger">Rp {{ number_format($udo->remainingAmount(), 0, ',', '.') }}</td>
                                        <td><span class="badge badge-orange u-fs-10px">↩ CO</span></td>
                                    </tr>
                                    @endforeach

                                    {{-- 3. DO reguler bulan ini --}}
                                    @foreach($unpaidDOs as $udo)
                                    <tr>
                                        <td class="bold">{{ $udo->outlet->name }}</td>
                                        <td class="u-c-text3">{{ $udo->do_date->format('d/m/Y') }}</td>
                                        <td class="r">{{ number_format($udo->qty, 0, ',', '.') }}</td>
                                        <td class="r">Rp {{ number_format($udo->qty * $udo->price_per_unit, 0, ',', '.') }}</td>
                                        <td class="r u-c-melon-dark">Rp {{ number_format($udo->paid_amount, 0, ',', '.') }}</td>
                                        <td class="r bold u-c-danger">Rp {{ number_format($udo->remainingAmount(), 0, ',', '.') }}</td>
                                        <td><span class="badge badge-blue u-fs-10px">BLN Ini</span></td>
                                    </tr>
                                    @endforeach

                                    {{-- Grand total --}}
                                    <tr class="total-row">
                                        <td colspan="2" class="bold">TOTAL</td>
                                        <td class="r bold">{{ number_format($allUnpaidDOs->sum('qty'), 0, ',', '.') }}</td>
                                        <td class="r bold">Rp {{ number_format($allUnpaidDOs->sum(fn($u) => $u->qty * $u->price_per_unit), 0, ',', '.') }}</td>
                                        <td class="r bold u-c-melon-dark">Rp {{ number_format($allUnpaidDOs->sum('paid_amount'), 0, ',', '.') }}</td>
                                        <td class="r bold u-c-danger">Rp {{ number_format($allUnpaidDOs->sum(fn($u) => $u->remainingAmount()), 0, ',', '.') }}</td>
                                        <td></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @else
                    <div class="u-bg-subtle u-bd-1px_solid_ok-line u-r-sm u-p-10px_12px u-mb-12px u-fs-11px u-c-ok-ink">
                        ✅ Tidak ada piutang DO. Transfer ini akan dicatat sebagai surplus/tabungan.
                    </div>
                    @endif

                    {{-- Satu transfer untuk satu DO --}}
                    <div class="u-d-grid u-gtc-1fr_1fr u-gap-10px u-mb-14px">
                        @if($allUnpaidDOs->count() > 0)
                        <div class="u-gc-1_-1">
                            <label class="field-label">DO yang Dibayar</label>
                            <select name="do_allocations[0][do_id]" x-model="doId" @change="pilihDo()" class="field-select" required>
                                <option value="">— Pilih DO —</option>
                                @foreach($allUnpaidDOs as $udo)
                                <option value="{{ $udo->id }}">
                                    {{ $udo->outlet->name }} · {{ $udo->do_date->format('d/m') }} · Sisa Rp {{ number_format($udo->remainingAmount(), 0, ',', '.') }}
                                </option>
                                @endforeach
                            </select>
                        </div>
                        <input type="hidden" name="do_allocations[0][amount]" :value="amount">
                        @endif
                        <div>
                            <label class="field-label">Tanggal Transfer</label>
                            <input type="date" name="transfer_date" value="{{ $period->defaultDate() }}" min="{{ $period->firstDate() }}" max="{{ $period->lastDate() }}" class="field-input" required>
                        </div>
                        <div>
                            <label class="field-label">Nominal Transfer (Rp)</label>
                            <input type="number" name="amount" x-model="amount" min="1" max="100000000" class="field-input" required>
                        </div>
                        <div class="u-gc-1_-1 u-fs-11px u-c-info"x-show="doId && Number(amount) > sisa[doId]" x-cloak
                             x-text="'Lebih Rp ' + (Number(amount) - sisa[doId]).toLocaleString('id') + ' akan masuk tabungan'"></div>
                        <div class="u-gc-1_-1 u-fs-11px u-c-orange"x-show="doId && amount && Number(amount) < sisa[doId]" x-cloak
                             x-text="'DO belum lunas, kurang Rp ' + (sisa[doId] - Number(amount)).toLocaleString('id')"></div>
                        <div class="u-gc-1_-1">
                            <label class="field-label">Catatan</label>
                            <input type="text" name="notes" class="field-input" placeholder="Opsional">
                        </div>
                    </div>

                    <button type="submit" class="btn-primary">💾 Simpan Transfer & Perbarui Status DO</button>
                </form>
            </div>
        </div>
        @endif

        <div class="s-card">
            <div class="s-card-header">📋 Riwayat Transfer ke Rek Utama</div>
            <div class="scroll-x">
                <table class="mob-table">
                    <thead>
                        <tr>
                            <th>Tanggal Transfer</th>
                            <th>Tanggal DO</th>
                            <th class="r">Nominal</th>
                            <th class="r">Surplus</th>
                            <th class="r">Keluar ke Rek Utama</th>
                            <th>DO Dilunasi</th>
                            <th>Catatan</th>
                            @if($period->status === 'open') <th>Aksi</th> @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($transfers as $tf)
                        <tr class="{{ ($prevDay ?? null) !== ($prevDay = $tf->transfer_date->format('Y-m-d')) ? 'day-start' : '' }}">
                            <td>{{ $tf->transfer_date->format('d/m/Y') }}</td>
                            <td>{{ $tf->deliveryOrders->first()?->do_date->format('d/m/Y') ?? '-' }}</td>
                            <td class="r bold u-c-info">Rp {{ number_format($tf->amount, 0, ',', '.') }}</td>
                            <td class="r {{ $tf->surplus > 0 ? 'u-c-melon-dark' : 'u-c-text3' }}">
                                {{ $tf->surplus > 0 ? 'Rp ' . number_format($tf->surplus, 0, ',', '.') : '—' }}
                            </td>
                            <td class="r bold u-c-danger">Rp {{ number_format($tf->amount - $tf->surplus, 0, ',', '.') }}</td>
                            <td>
                                @forelse($tf->deliveryOrders as $do)
                                    <span class="badge badge-blue u-mr-3px u-mb-2px">
                                        {{ $do->outlet->name }} Rp{{ number_format($do->pivot->amount_allocated / 1000, 0, ',', '.') }}k
                                    </span>
                                @empty
                                    <span class="u-c-text3">—</span>
                                @endforelse
                            </td>
                            <td class="u-c-text3">{{ $tf->notes ?: '—' }}</td>
                            @if($period->status === 'open')
                            <td>
                                <form method="POST" action="{{ route('transfer.account.destroy', $tf) }}" class="u-d-inline"onsubmit="return confirm('Hapus? Status DO akan di-reset.')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="link-btn u-c-danger">Hapus</button>
                                </form>
                            </td>
                            @endif
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="u-ta-center u-p-20px u-c-text3">Belum ada transfer.</td>
                        </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="total-row">
                            <td class="bold">TOTAL</td>
                            <td></td>
                            <td class="r bold">Rp {{ number_format($totalTransferred, 0, ',', '.') }}</td>
                            <td class="r bold">{{ $totalSurplus > 0 ? 'Rp ' . number_format($totalSurplus, 0, ',', '.') : '—' }}</td>
                            <td class="r bold">Rp {{ number_format($keluarRekUtama, 0, ',', '.') }}</td>
                            <td colspan="{{ $period->status === 'open' ? 3 : 2 }}"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        {{-- Pemakaian penampung di luar transfer DO --}}
        <div class="s-card">
            <div class="s-card-header">💸 Pemakaian Penampung (di luar DO)</div>
            @if($period->status === 'open')
            <form method="POST" action="{{ route('transfer.withdrawal.store') }}" class="u-p-12px_14px u-d-grid u-gap-8px">
                @csrf
                <input type="hidden" name="period_id" value="{{ $period->id }}">
                @if($errors->hasAny(['withdrawal_date', 'amount', 'notes']))
                    <div class="pill pill-red">{{ $errors->first('withdrawal_date') ?: ($errors->first('amount') ?: $errors->first('notes')) }}</div>
                @endif
                <div>
                    <label class="field-label">Tanggal</label>
                    <input type="date" name="withdrawal_date" class="field-input" required
                        value="{{ old('withdrawal_date') }}"
                        min="{{ $period->firstDate() }}"
                        max="{{ $period->lastDate() }}">
                </div>
                <div>
                    <label class="field-label">Nominal (Rp)</label>
                    <input type="number" name="amount" min="1" max="100000000" class="field-input" value="{{ old('amount') }}" required>
                </div>
                <div>
                    <label class="field-label">Dipakai untuk apa</label>
                    <input type="text" name="notes" maxlength="255" class="field-input" value="{{ old('notes') }}" required>
                </div>
                <button type="submit" class="btn-primary">Simpan Pemakaian</button>
            </form>
            @endif
            <div class="scroll-x">
                <table class="mob-table">
                    <thead>
                        <tr><th>Tanggal</th><th class="r">Nominal</th><th>Keterangan</th>@if($period->status === 'open')<th>Aksi</th>@endif</tr>
                    </thead>
                    <tbody>
                        @forelse($withdrawals as $w)
                        <tr class="{{ ($prevDay ?? null) !== ($prevDay = $w->withdrawal_date->format('Y-m-d')) ? 'day-start' : '' }}">
                            <td>{{ $w->withdrawal_date->format('d/m/Y') }}</td>
                            <td class="r bold u-c-danger">Rp {{ number_format($w->amount, 0, ',', '.') }}</td>
                            <td>{{ $w->notes }}</td>
                            @if($period->status === 'open')
                            <td>
                                <form method="POST" action="{{ route('transfer.withdrawal.destroy', $w) }}" class="u-d-inline"onsubmit="return confirm('Hapus catatan pemakaian ini?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="link-btn u-c-danger">Hapus</button>
                                </form>
                            </td>
                            @endif
                        </tr>
                        @empty
                        <tr><td colspan="4" class="u-ta-center u-p-20px u-c-text3">Belum ada pemakaian.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>{{-- /tab transfer --}}

    {{-- ══════════════════════════════════════════════════════════════
         TAB: RIWAYAT
    ══════════════════════════════════════════════════════════════ --}}
    <div x-show="tabActive==='riwayat'" x-cloak>
        <div class="s-card">
            <div class="s-card-header">📜 Mutasi Rekening Penampung</div>
            <div class="scroll-x">
                <table class="mob-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th><th>Keterangan</th>
                            <th class="r">Masuk</th><th class="r">Keluar</th><th class="r">Saldo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="u-bg-melon-50">
                            <td class="bold">Saldo Awal</td>
                            <td class="u-c-text3">Dibawa dari bulan lalu</td>
                            <td class="r bold u-c-melon-dark">Rp {{ number_format($period->opening_penampung, 0, ',', '.') }}</td>
                            <td class="r u-c-text3">—</td>
                            <td class="r bold u-c-info">Rp {{ number_format($period->opening_penampung, 0, ',', '.') }}</td>
                        </tr>
                        @foreach($balanceRows as $row)
                        <tr class="{{ ($prevDay ?? null) !== ($prevDay = $row['date']->format('Y-m-d')) ? 'day-start' : '' }}">
                            <td>{{ $row['date']->format('d/m/Y') }}</td>
                            <td>{{ $row['desc'] }}</td>
                            <td class="r {{ $row['type']==='in' ? 'u-c-melon-dark' : 'u-c-text3' }} {{ $row['type']==='in' ? 'u-fw-600' : 'u-fw-400' }}">
                                {{ $row['type'] === 'in' ? 'Rp ' . number_format($row['amount'], 0, ',', '.') : '—' }}
                            </td>
                            <td class="r {{ $row['type']==='out' ? 'u-c-danger' : 'u-c-text3' }} {{ $row['type']==='out' ? 'u-fw-600' : 'u-fw-400' }}">
                                {{ $row['type'] === 'out' ? 'Rp ' . number_format($row['amount'], 0, ',', '.') : '—' }}
                            </td>
                            <td class="r bold {{ $row['balance'] >= 0 ? 'u-c-info' : 'u-c-danger' }}">
                                Rp {{ number_format($row['balance'], 0, ',', '.') }}
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>{{-- /tab riwayat --}}

</div>{{-- /x-data --}}

@endsection
