@extends('layouts.app')
@section('title', 'Transfer & Setoran')

@section('content')

{{--
    Semua kalkulasi berat (tren harian, komposisi kurir, indikator, mutasi saldo)
    telah dipindahkan ke TransferController. View ini hanya bertanggung jawab
    pada presentasi data.
--}}

<style>
/* ── Tab strip ── */
.tf-tab-strip {
    display: flex;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
    flex-wrap: nowrap;
    border-bottom: 0.5px solid var(--border);
    margin-bottom: 14px;
}
.tf-tab-strip::-webkit-scrollbar { display: none; }

.tf-tab-btn {
    display: flex;
    align-items: center;
    gap: 5px;
    padding: 9px 12px;
    font-size: 11px;
    font-weight: 600;
    background: none;
    border: none;
    border-bottom: 2px solid transparent;
    cursor: pointer;
    color: var(--text3);
    transition: color .15s, border-color .15s;
    white-space: nowrap;
    flex-shrink: 0;
}
.tf-tab-btn.active        { color: var(--melon-dark); border-bottom-color: var(--melon-dark); }
.tf-tab-btn:hover:not(.active) { color: var(--text1); background: var(--surface2); }
.tf-tab-btn svg           { width: 14px; height: 14px; flex-shrink: 0; }

</style>

<div x-data="{ tabActive: 'setoran' }">

    {{-- ══ HEADER ══ --}}
    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:4px;margin-bottom:12px;flex-wrap:wrap">
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
            <span style="font-size:15px;font-weight:600;color:var(--text1)">🏦 Transfer & Setoran</span>
            <form method="GET" action="{{ route('transfer.index') }}">
                <select name="period_id" onchange="this.form.submit()" class="field-select" style="padding:6px 10px;font-size:12px;width:auto">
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
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:10px">
        @foreach([
            ['Saldo Awal Penampung',        'Rp '.number_format($period->opening_penampung), '#1d4ed8'],
            ['Total Masuk (Setoran Kurir)',  'Rp '.number_format($totalDeposited),            'var(--melon-dark)'],
            ['Total Keluar (ke Rek Utama)',  'Rp '.number_format($keluarRekUtama),             '#dc2626'],
            ['Total Pemakaian Penampung',   'Rp '.number_format($totalPemakaian),             '#dc2626'],
            ['Total Biaya Admin',            'Rp '.number_format($totalAdmin),                 '#dc2626'],
        ] as [$label, $value, $color])
        <div class="card" style="padding:10px 12px;border-left:3px">
            <div style="font-size:10px;color:var(--text3)">{{ $label }}</div>
            <div style="font-size:16px;font-weight:600;color:{{ $color }}">{{ $value }}</div>
        </div>
        @endforeach

        {{-- Surplus (Tabungan) --}}
        <div class="card" style="grid-column:span 2;padding:10px 12px;border-left:3px">
            <div style="font-size:10px;color:var(--text3)">Surplus (Tabungan)</div>
            <div style="font-size:16px;font-weight:600;color:var(--melon-dark)">
                Rp {{ number_format($totalSurplus) }}
            </div>
        </div>

        <div class="card" style="grid-column:span 2;padding:10px 12px;border-left:3px">
            <div style="font-size:10px;color:var(--text3)">Saldo Penampung Saat Ini</div>
            <div style="font-size:18px;font-weight:700;color:{{ $penampungNow >= 0 ? '#c2410c' : '#dc2626' }}">
                Rp {{ number_format($penampungNow) }}
            </div>
            <div style="font-size:10px;color:var(--text3)">
                = {{ number_format($period->opening_penampung) }}
                + {{ number_format($totalDeposited) }}
                − {{ number_format($keluarRekUtama) }}
                − {{ number_format($totalSurplus) }} (tabungan)
                − {{ number_format($totalPemakaian) }} (pemakaian)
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
            <div style="padding:12px 14px">
                <form method="POST" action="{{ route('transfer.deposit.store') }}" style="display:flex;flex-direction:column;gap:10px">
                    @csrf
                    <input type="hidden" name="period_id" value="{{ $period->id }}">
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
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
                            <input type="date" name="deposit_date" value="{{ date('Y-m-d') }}" class="field-input" required>
                        </div>
                        <div>
                            <label class="field-label">Nominal Transfer (Rp)</label>
                            <input type="number" name="amount" min="1" class="field-input" required>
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
                        <tr>
                            <td>{{ $dep->deposit_date->format('d/m/Y') }}</td>
                            <td class="bold">{{ $dep->courier->name }}</td>
                            <td class="r">Rp {{ number_format($dep->amount + $dep->admin_fee) }}</td>
                            <td class="r" style="color:{{ $dep->admin_fee > 0 ? '#dc2626' : 'var(--text3)' }}">
                                {{ $dep->admin_fee > 0 ? 'Rp ' . number_format($dep->admin_fee) : '—' }}
                            </td>
                            <td class="r bold" style="color:var(--melon-dark)">Rp {{ number_format($dep->amount) }}</td>
                            <td style="color:var(--text3)">{{ $dep->reference_no ?: '—' }}</td>
                            @if($period->status === 'open')
                            <td>
                                <form method="POST" action="{{ route('transfer.deposit.destroy', $dep) }}" style="display:inline"
                                      onsubmit="return confirm('Hapus setoran ini?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="link-btn" style="color:#dc2626">Hapus</button>
                                </form>
                            </td>
                            @endif
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" style="text-align:center;padding:20px;color:var(--text3)">Belum ada setoran.</td>
                        </tr>
                        @endforelse
                        <tr class="total-row">
                            <td colspan="2" class="bold">TOTAL</td>
                            <td class="r bold">Rp {{ number_format($totalNominal) }}</td>
                            <td class="r bold">
                                {{ $totalAdmin > 0 ? 'Rp ' . number_format($totalAdmin) : '—' }}
                            </td>
                            <td class="r bold">Rp {{ number_format($totalBersih) }}</td>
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
            <div style="padding:12px 14px">
                <form method="POST" action="{{ route('transfer.account.store') }}">
                    @csrf
                    <input type="hidden" name="period_id" value="{{ $period->id }}">
                    <input type="hidden" name="alloc_mode" value="manual">

                    {{-- Tabel piutang DO (3 kelompok jelas, tanpa double-count) --}}
                    @if($allUnpaidDOs->count() > 0)
                    <div style="margin-bottom:12px;border-radius:8px;overflow:hidden;border:0.5px solid #fca5a5">
                        <div style="background:#dc2626;padding:8px 12px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:6px">
                            <span style="font-size:11px;font-weight:600;color:#fff">⚠ DO Belum Lunas</span>
                            <span style="font-size:11px;font-weight:600;color:#fff">
                                Total: Rp {{ number_format($totalPiutangDO) }}
                                @if($prevUnpaidDOs->count() > 0)
                                · <span style="opacity:.75">Bawaan: Rp {{ number_format($prevUnpaidDOs->sum(fn($u) => $u->remainingAmount())) }}</span>
                                @endif
                                · <span style="opacity:.75">Carry-over: Rp {{ number_format($allUnpaidDOs->filter(fn($u) => str_contains($u->notes ?? '', 'Carry-over'))->sum(fn($u) => $u->remainingAmount())) }}</span>
                                · <span style="opacity:.75">Bulan ini: Rp {{ number_format($unpaidDOs->sum(fn($u) => $u->remainingAmount())) }}</span>
                            </span>
                        </div>
                        <div class="scroll-x">
                            <table class="mob-table">
                                <thead>
                                    <tr>
                                        <th>Pangkalan</th><th>Tgl DO</th>
                                        <th class="r">Qty</th><th class="r">Total DO</th>
                                        <th class="r">Terbayar</th><th class="r" style="color:#dc2626">Sisa</th>
                                        <th>Kategori</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {{-- 1. Piutang bawaan periode lalu (belum di-carry-over) --}}
                                    @foreach($prevUnpaidDOs as $udo)
                                    <tr style="background:#f8f8f8">
                                        <td class="bold">{{ $udo->outlet->name }}</td>
                                        <td style="color:var(--text3)">{{ $udo->do_date->format('d/m/Y') }}</td>
                                        <td class="r">{{ number_format($udo->qty) }}</td>
                                        <td class="r">Rp {{ number_format($udo->qty * $udo->price_per_unit) }}</td>
                                        <td class="r" style="color:var(--melon-dark)">Rp {{ number_format($udo->paid_amount) }}</td>
                                        <td class="r bold" style="color:#dc2626">Rp {{ number_format($udo->remainingAmount()) }}</td>
                                        <td><span class="badge badge-muted" style="font-size:9px">↩ Bawaan</span></td>
                                    </tr>
                                    @endforeach

                                    {{-- 2. Carry-over (wakil sisa piutang periode lalu) --}}
                                    @foreach($carryoverDOs as $udo)
                                    <tr style="background:#fff7ed">
                                        <td class="bold">
                                            {{ $udo->outlet->name }}
                                            <span style="font-size:9px;color:#c2410c">↩carry</span>
                                        </td>
                                        <td style="color:var(--text3)">{{ $udo->do_date->format('d/m/Y') }}</td>
                                        <td class="r">{{ number_format($udo->qty) }}</td>
                                        <td class="r">Rp {{ number_format($udo->qty * $udo->price_per_unit) }}</td>
                                        <td class="r" style="color:var(--melon-dark)">Rp {{ number_format($udo->paid_amount) }}</td>
                                        <td class="r bold" style="color:#dc2626">Rp {{ number_format($udo->remainingAmount()) }}</td>
                                        <td><span class="badge badge-orange" style="font-size:9px">↩ CO</span></td>
                                    </tr>
                                    @endforeach

                                    {{-- 3. DO reguler bulan ini --}}
                                    @foreach($unpaidDOs as $udo)
                                    <tr>
                                        <td class="bold">{{ $udo->outlet->name }}</td>
                                        <td style="color:var(--text3)">{{ $udo->do_date->format('d/m/Y') }}</td>
                                        <td class="r">{{ number_format($udo->qty) }}</td>
                                        <td class="r">Rp {{ number_format($udo->qty * $udo->price_per_unit) }}</td>
                                        <td class="r" style="color:var(--melon-dark)">Rp {{ number_format($udo->paid_amount) }}</td>
                                        <td class="r bold" style="color:#dc2626">Rp {{ number_format($udo->remainingAmount()) }}</td>
                                        <td><span class="badge badge-blue" style="font-size:9px">BLN Ini</span></td>
                                    </tr>
                                    @endforeach

                                    {{-- Grand total --}}
                                    <tr class="total-row">
                                        <td colspan="2" class="bold">TOTAL</td>
                                        <td class="r bold">{{ number_format($allUnpaidDOs->sum('qty')) }}</td>
                                        <td class="r bold">Rp {{ number_format($allUnpaidDOs->sum(fn($u) => $u->qty * $u->price_per_unit)) }}</td>
                                        <td class="r bold" style="color:var(--melon-dark)">Rp {{ number_format($allUnpaidDOs->sum('paid_amount')) }}</td>
                                        <td class="r bold" style="color:#dc2626">Rp {{ number_format($allUnpaidDOs->sum(fn($u) => $u->remainingAmount())) }}</td>
                                        <td></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @else
                    <div style="background:#f0fdf4;border:0.5px solid #86efac;border-radius:8px;padding:10px 12px;margin-bottom:12px;font-size:11px;color:#166534">
                        ✅ Tidak ada piutang DO. Transfer ini akan dicatat sebagai surplus/tabungan.
                    </div>
                    @endif

                    {{-- Satu transfer untuk satu DO --}}
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:14px">
                        @if($allUnpaidDOs->count() > 0)
                        <div style="grid-column:1/-1">
                            <label class="field-label">DO yang Dibayar</label>
                            <select name="do_allocations[0][do_id]" x-model="doId" @change="pilihDo()" class="field-select" required>
                                <option value="">— Pilih DO —</option>
                                @foreach($allUnpaidDOs as $udo)
                                <option value="{{ $udo->id }}">
                                    {{ $udo->outlet->name }} · {{ $udo->do_date->format('d/m') }} · Sisa Rp {{ number_format($udo->remainingAmount()) }}
                                </option>
                                @endforeach
                            </select>
                        </div>
                        <input type="hidden" name="do_allocations[0][amount]" :value="amount">
                        @endif
                        <div>
                            <label class="field-label">Tanggal Transfer</label>
                            <input type="date" name="transfer_date" value="{{ date('Y-m-d') }}" class="field-input" required>
                        </div>
                        <div>
                            <label class="field-label">Nominal Transfer (Rp)</label>
                            <input type="number" name="amount" x-model="amount" min="1" class="field-input" required>
                        </div>
                        <div style="grid-column:1/-1;font-size:11px;color:#1d4ed8" x-show="doId && Number(amount) > sisa[doId]" x-cloak
                             x-text="'Lebih Rp ' + (Number(amount) - sisa[doId]).toLocaleString('id') + ' akan masuk tabungan'"></div>
                        <div style="grid-column:1/-1;font-size:11px;color:#b45309" x-show="doId && amount && Number(amount) < sisa[doId]" x-cloak
                             x-text="'DO belum lunas, kurang Rp ' + (sisa[doId] - Number(amount)).toLocaleString('id')"></div>
                        <div style="grid-column:1/-1">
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
                        <tr>
                            <td>{{ $tf->transfer_date->format('d/m/Y') }}</td>
                            <td>{{ $tf->deliveryOrders->first()?->do_date->format('d/m/Y') ?? '-' }}</td>
                            <td class="r bold" style="color:#1d4ed8">Rp {{ number_format($tf->amount) }}</td>
                            <td class="r" style="color:{{ $tf->surplus > 0 ? 'var(--melon-dark)' : 'var(--text3)' }}">
                                {{ $tf->surplus > 0 ? 'Rp ' . number_format($tf->surplus) : '—' }}
                            </td>
                            <td class="r bold" style="color:#dc2626">Rp {{ number_format($tf->amount - $tf->surplus) }}</td>
                            <td>
                                @forelse($tf->deliveryOrders as $do)
                                    <span class="badge badge-blue" style="margin-right:3px;margin-bottom:2px">
                                        {{ $do->outlet->name }} Rp{{ number_format($do->pivot->amount_allocated / 1000) }}k
                                    </span>
                                @empty
                                    <span style="color:var(--text3)">—</span>
                                @endforelse
                            </td>
                            <td style="color:var(--text3)">{{ $tf->notes ?: '—' }}</td>
                            @if($period->status === 'open')
                            <td>
                                <form method="POST" action="{{ route('transfer.account.destroy', $tf) }}" style="display:inline"
                                      onsubmit="return confirm('Hapus? Status DO akan di-reset.')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="link-btn" style="color:#dc2626">Hapus</button>
                                </form>
                            </td>
                            @endif
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" style="text-align:center;padding:20px;color:var(--text3)">Belum ada transfer.</td>
                        </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="total-row">
                            <td class="bold">TOTAL</td>
                            <td></td>
                            <td class="r bold">Rp {{ number_format($totalTransferred) }}</td>
                            <td class="r bold">{{ $totalSurplus > 0 ? 'Rp ' . number_format($totalSurplus) : '—' }}</td>
                            <td class="r bold">Rp {{ number_format($keluarRekUtama) }}</td>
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
            <form method="POST" action="{{ route('transfer.withdrawal.store') }}" style="padding:12px 14px;display:grid;gap:8px">
                @csrf
                <input type="hidden" name="period_id" value="{{ $period->id }}">
                @if($errors->hasAny(['withdrawal_date', 'amount', 'notes']))
                    <div class="pill pill-red">{{ $errors->first('withdrawal_date') ?: ($errors->first('amount') ?: $errors->first('notes')) }}</div>
                @endif
                <div>
                    <label class="field-label">Tanggal</label>
                    <input type="date" name="withdrawal_date" class="field-input" required
                        value="{{ old('withdrawal_date') }}"
                        min="{{ sprintf('%04d-%02d-01', $period->year, $period->month) }}"
                        max="{{ \Illuminate\Support\Carbon::create($period->year, $period->month)->endOfMonth()->toDateString() }}">
                </div>
                <div>
                    <label class="field-label">Nominal (Rp)</label>
                    <input type="number" name="amount" min="1" class="field-input" value="{{ old('amount') }}" required>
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
                        <tr>
                            <td>{{ $w->withdrawal_date->format('d/m/Y') }}</td>
                            <td class="r bold" style="color:#dc2626">Rp {{ number_format($w->amount) }}</td>
                            <td>{{ $w->notes }}</td>
                            @if($period->status === 'open')
                            <td>
                                <form method="POST" action="{{ route('transfer.withdrawal.destroy', $w) }}" style="display:inline"
                                      onsubmit="return confirm('Hapus catatan pemakaian ini?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="link-btn" style="color:#dc2626">Hapus</button>
                                </form>
                            </td>
                            @endif
                        </tr>
                        @empty
                        <tr><td colspan="4" style="text-align:center;padding:20px;color:var(--text3)">Belum ada pemakaian.</td></tr>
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
                        <tr style="background:var(--melon-50)">
                            <td class="bold">Saldo Awal</td>
                            <td style="color:var(--text3)">Dibawa dari bulan lalu</td>
                            <td class="r bold" style="color:var(--melon-dark)">Rp {{ number_format($period->opening_penampung) }}</td>
                            <td class="r" style="color:var(--text3)">—</td>
                            <td class="r bold" style="color:#1d4ed8">Rp {{ number_format($period->opening_penampung) }}</td>
                        </tr>
                        @foreach($balanceRows as $row)
                        <tr>
                            <td>{{ $row['date']->format('d/m/Y') }}</td>
                            <td>{{ $row['desc'] }}</td>
                            <td class="r" style="color:{{ $row['type']==='in' ? 'var(--melon-dark)' : 'var(--text3)' }};font-weight:{{ $row['type']==='in' ? 600 : 400 }}">
                                {{ $row['type'] === 'in' ? 'Rp ' . number_format($row['amount']) : '—' }}
                            </td>
                            <td class="r" style="color:{{ $row['type']==='out' ? '#dc2626' : 'var(--text3)' }};font-weight:{{ $row['type']==='out' ? 600 : 400 }}">
                                {{ $row['type'] === 'out' ? 'Rp ' . number_format($row['amount']) : '—' }}
                            </td>
                            <td class="r bold" style="color:{{ $row['balance'] >= 0 ? '#1d4ed8' : '#dc2626' }}">
                                Rp {{ number_format($row['balance']) }}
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
