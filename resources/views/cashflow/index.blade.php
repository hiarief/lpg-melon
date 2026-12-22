@extends('layouts.app')
@section('title','Cashflow Harian')
@section('content')

<div x-data="{ showForm: false, showBulk: false }">

{{-- ══ HEADER ══ --}}
<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:4px;margin-bottom:12px;flex-wrap:wrap">
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
        <span style="font-size:15px;font-weight:600;color:var(--text1)">💸 Cashflow Harian</span>
        <form method="GET" action="{{ route('cashflow.index') }}">
            <select name="period_id" onchange="this.form.submit()" class="field-select" style="padding:6px 10px;font-size:12px;width:auto">
                @foreach($periods as $periodItem)
                    <option value="{{ $periodItem->id }}" {{ $periodItem->id == $period->id ? 'selected' : '' }}>
                        {{ $periodItem->label }}
                    </option>
                @endforeach
            </select>
        </form>
        <span style="font-size:10px;color:var(--text3)">{{ $summary['cfActiveDays'] }} hari aktif</span>
    </div>
    @if($period->status === 'open')
        <div style="display:flex;gap:6px;flex-wrap:wrap">
            <button @click="showForm = !showForm; showBulk = false" class="btn-secondary btn-sm"
                    style="background:#fff7ed;color:#9a3412;border-color:#fed7aa">+ Input 1 Baris</button>
            <button @click="showBulk = !showBulk; showForm = false" class="btn-primary btn-sm">+ Input Bulk</button>
        </div>
    @endif
</div>

{{-- ══ FORM INPUT ══ --}}
@if($period->status === 'open')
<div x-show="showForm" x-cloak x-transition style="margin-bottom:10px">
    <div class="s-card">
        <div class="s-card-header">+ Input Pengeluaran</div>
        <div style="padding:12px 14px">
            <form method="POST" action="{{ route('cashflow.store') }}" style="display:flex;flex-direction:column;gap:10px">
                @csrf
                <input type="hidden" name="period_id" value="{{ $period->id }}">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                    <div>
                        <label class="field-label">Tanggal</label>
                        <input type="date" name="expense_date" value="{{ date('Y-m-d') }}" class="field-input" required>
                    </div>
                    <div>
                        <label class="field-label">Kategori</label>
                        <select name="category" class="field-select" required>
                            @foreach(\App\Models\DailyExpense::$categoryLabels as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="field-label">Nominal (Rp)</label>
                        <input type="number" name="amount" min="1" class="field-input" required>
                    </div>
                    <div>
                        <label class="field-label">Keterangan</label>
                        <input type="text" name="description" class="field-input" placeholder="Opsional">
                    </div>
                </div>
                <button type="submit" class="btn-primary">✅ Simpan</button>
            </form>
        </div>
    </div>
</div>
@endif

{{-- ══ FORM INPUT BULK ══ --}}
@if($period->status === 'open')
<div x-show="showBulk" x-cloak x-transition style="margin-bottom:10px"
     x-data="{
        rows: [{ category: '{{ array_key_first(\App\Models\DailyExpense::$categoryLabels) }}', amount: '', description: '' }],
        addRow()    { this.rows.push({ category: '{{ array_key_first(\App\Models\DailyExpense::$categoryLabels) }}', amount: '', description: '' }) },
        removeRow(i){ if (this.rows.length > 1) this.rows.splice(i, 1) },
        totalAmount() { return this.rows.reduce((s, r) => s + (parseInt(r.amount) || 0), 0) },
        totalBaris()  { return this.rows.filter(r => (parseInt(r.amount) || 0) > 0).length }
     }">
    <div class="s-card">
        <div class="s-card-header">📋 Input Pengeluaran Bulk</div>
        <div style="padding:12px 14px">
            <form method="POST" action="{{ route('cashflow.bulk-store') }}">
                @csrf
                <input type="hidden" name="period_id" value="{{ $period->id }}">

                <div style="margin-bottom:12px;max-width:240px">
                    <label class="field-label">Tanggal (berlaku untuk semua baris)</label>
                    <input type="date" name="expense_date" value="{{ date('Y-m-d') }}" class="field-input" required>
                </div>

                <div class="scroll-x" style="margin-bottom:10px">
                    <table class="mob-table" style="font-size:12px">
                        <thead>
                            <tr>
                                <th style="min-width:140px">Kategori</th>
                                <th style="min-width:120px;text-align:center">Nominal (Rp)</th>
                                <th style="min-width:160px">Keterangan</th>
                                <th style="width:28px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(row, i) in rows" :key="i">
                                <tr>
                                    <td style="padding:5px 4px">
                                        <select :name="'rows['+i+'][category]'" x-model="row.category"
                                                class="field-select" style="padding:6px 8px;font-size:12px" required>
                                            @foreach(\App\Models\DailyExpense::$categoryLabels as $key => $label)
                                                <option value="{{ $key }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td style="padding:5px 4px">
                                        <input type="number" :name="'rows['+i+'][amount]'" x-model="row.amount" min="1"
                                               class="field-input" style="padding:6px 8px;font-size:12px;text-align:right" required>
                                    </td>
                                    <td style="padding:5px 4px">
                                        <input type="text" :name="'rows['+i+'][description]'" x-model="row.description"
                                               placeholder="Opsional" class="field-input" style="padding:6px 8px;font-size:12px">
                                    </td>
                                    <td style="text-align:center;padding:5px 4px">
                                        <button type="button" @click="removeRow(i)"
                                                style="background:none;border:none;color:#ef4444;font-size:18px;line-height:1;cursor:pointer;padding:0">×</button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                {{-- Total sebelum simpan --}}
                <div style="background:var(--surface2);border:0.5px solid var(--border);border-radius:8px;padding:10px 12px;margin-bottom:10px;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
                    <div>
                        <div style="font-size:10px;color:var(--text3)">Total pengeluaran yang akan disimpan</div>
                        <div style="font-size:10px;color:var(--text3)" x-text="totalBaris() + ' baris terisi'"></div>
                    </div>
                    <div style="font-size:20px;font-weight:700;color:#dc2626;white-space:nowrap"
                         x-text="'Rp ' + totalAmount().toLocaleString('id')"></div>
                </div>

                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
                    <button type="button" @click="addRow()"
                            style="background:none;border:none;font-size:12px;color:#1e40af;cursor:pointer;font-family:inherit;font-weight:500">
                        + Tambah Baris
                    </button>
                    <button type="submit" class="btn-primary btn-sm">✅ Simpan Semua</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

{{-- ══ RINGKASAN CASHFLOW ══ --}}
<div class="s-card">
    <div class="s-card-header">📊 Ringkasan Cashflow</div>
    <div style="padding:12px 14px;display:flex;flex-direction:column;gap:14px">

        {{-- Pemasukan --}}
        @include('cashflow._section-header', ['color' => 'var(--melon)', 'label' => 'Pemasukan'])
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
            <div class="card" style="padding:10px 12px">
                <div style="font-size:10px;color:var(--text3)">Penjualan gas (kas diterima)</div>
                <div style="font-size:16px;font-weight:600;color:var(--melon-dark);margin-top:2px">Rp {{ number_format($totalIncome) }}</div>
                <div style="font-size:10px;color:var(--text3)">avg Rp {{ number_format($summary['avgSales']) }}/hari</div>
            </div>
            <div class="card" style="padding:10px 12px">
                <div style="font-size:10px;color:var(--text3)">Margin Kotor (setelah HPP)</div>
                <div style="font-size:16px;font-weight:600;color:#0369a1;margin-top:2px">Rp {{ number_format($totalMargin) }}</div>
                <div style="font-size:10px;color:var(--text3)">avg Rp {{ number_format($totalMargin > 0 ? round($totalMargin / $summary['cfActiveDays']) : 0) }}/hari</div>
            </div>
            @if($openingCash > 0)
            <div class="card" style="padding:10px 12px">
                <div style="font-size:10px;color:var(--text3)">Saldo awal KAS</div>
                <div style="font-size:16px;font-weight:600;color:#b45309;margin-top:2px">Rp {{ number_format($openingCash) }}</div>
                <div style="font-size:10px;color:var(--text3)">cutoff periode lalu</div>
            </div>
            @endif
            <div class="card" style="padding:10px 12px">
                <div style="font-size:10px;color:var(--text3)">Total kas tersedia</div>
                <div style="font-size:16px;font-weight:600;color:var(--text1);margin-top:2px">Rp {{ number_format($summary['totalAvailable']) }}</div>
                <div style="font-size:10px;color:var(--text3)">saldo awal + penjualan riil</div>
            </div>
        </div>

        {{-- Pengeluaran Operasional --}}
        @include('cashflow._section-header', ['color' => '#ef4444', 'label' => 'Pengeluaran Operasional'])
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
            <div class="card" style="padding:10px 12px">
                <div style="font-size:10px;color:var(--text3)">Total pengeluaran</div>
                <div style="font-size:16px;font-weight:600;color:#dc2626;margin-top:2px">Rp {{ number_format($totalExpense) }}</div>
                <div style="font-size:10px;color:var(--text3)">avg Rp {{ number_format($summary['avgExpense']) }}/hari</div>
            </div>
        </div>

        {{-- Transfer ke Penampung --}}
        @include('cashflow._section-header', ['color' => '#3b82f6', 'label' => 'Transfer ke Penampung'])
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
            <div class="card" style="padding:10px 12px">
                <div style="font-size:10px;color:var(--text3)">TF ke rekening penampung</div>
                <div style="font-size:16px;font-weight:600;color:#1d4ed8;margin-top:2px">Rp {{ number_format($totalDeposits) }}</div>
                <div style="font-size:10px;color:var(--text3)">avg Rp {{ number_format($summary['avgDeposit']) }}/hari</div>
            </div>
            <div class="card" style="padding:10px 12px">
                <div style="font-size:10px;color:var(--text3)">Admin TF penampung</div>
                <div style="font-size:16px;font-weight:600;color:#1d4ed8;margin-top:2px">{{ $totalAdminFees > 0 ? 'Rp '.number_format($totalAdminFees) : '—' }}</div>
                <div style="font-size:10px;color:var(--text3)">avg Rp {{ number_format($summary['avgAdminFee']) }}/hari</div>
            </div>
        </div>

        {{-- Transfer ke Rekening Utama --}}
        @include('cashflow._section-header', ['color' => '#7c3aed', 'label' => 'Transfer ke Rekening Utama'])
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
            <div class="card" style="padding:10px 12px">
                <div style="font-size:10px;color:var(--text3)">TF ke rekening utama</div>
                <div style="font-size:16px;font-weight:600;color:#6d28d9;margin-top:2px">{{ $totalTransferred > 0 ? 'Rp '.number_format($totalTransferred) : '—' }}</div>
                <div style="font-size:10px;color:var(--text3)">avg Rp {{ number_format($summary['avgNet']) }}/hari</div>
            </div>
            <div class="card" style="padding:10px 12px">
                <div style="font-size:10px;color:var(--text3)">Surplus (tabungan)</div>
                <div style="font-size:16px;font-weight:600;color:#6d28d9;margin-top:2px">{{ $totalSurplus > 0 ? 'Rp '.number_format($totalSurplus) : '—' }}</div>
                <div style="font-size:10px;color:var(--text3)">tidak dihitung sebagai pengeluaran</div>
            </div>
        </div>

        {{-- Saldo Akhir --}}
        @include('cashflow._section-header', ['color' => '#f59e0b', 'label' => 'Saldo Akhir'])
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
            <div class="card" style="padding:10px 12px">
                <div style="font-size:10px;color:var(--text3)">Saldo KAS (fisik)</div>
                <div style="font-size:16px;font-weight:600;color:{{ $netKas >= 0 ? '#b45309' : '#dc2626' }};margin-top:2px">Rp {{ number_format($netKas) }}</div>
                <div style="font-size:10px;color:var(--text3)">avg Rp {{ number_format($summary['avgDailyCashBal']) }}/hari</div>
            </div>
            <div class="card" style="padding:10px 12px">
                <div style="font-size:10px;color:var(--text3)">Saldo BANK (penampung)</div>
                <div style="font-size:16px;font-weight:600;color:{{ $finalBankBal >= 0 ? '#4338ca' : '#dc2626' }};margin-top:2px">Rp {{ number_format($finalBankBal) }}</div>
                <div style="font-size:10px;color:var(--text3)">avg Rp {{ number_format($summary['avgDailyBankBal']) }}/hari</div>
            </div>
        </div>

        {{-- Net cashflow banner --}}
        <div style="background:var(--melon-50);border:0.5px solid var(--border);border-radius:8px;padding:12px 14px;display:flex;align-items:center;justify-content:space-between;gap:10px">
            <div>
                <div style="font-size:12px;font-weight:600;color:var(--text1)">Total KAS + Penampung</div>
                <div style="font-size:10px;color:var(--text3);margin-top:2px">saldo KAS fisik + saldo rekening penampung</div>
            </div>
            <div style="font-size:20px;font-weight:700;color:{{ $netTotal >= 0 ? 'var(--melon-dark)' : '#dc2626' }};white-space:nowrap">
                Rp {{ number_format($netTotal) }}
            </div>
        </div>

    </div>
</div>

{{-- ══ REKAP GRID ══ --}}
<div class="s-card">
    <div class="s-card-header">📊 Rekap Cashflow (Uang Keluar &amp; Masuk)</div>
    <div class="scroll-x">
        <table class="mob-table">
            <thead>
                <tr>
                    <th style="position:sticky;left:0;background:#f8faf8;z-index:2;min-width:110px">Kategori</th>
                    @for($d = 1; $d <= $daysInMonth; $d++)
                        <th style="text-align:center;width:28px;padding:6px 2px">{{ $d }}</th>
                    @endfor
                    <th class="r" style="background:var(--melon-50)">Total</th>
                    <th class="r" style="background:#fffbeb;position:sticky;right:0;z-index:2;white-space:nowrap">Avg/Hari</th>
                </tr>
            </thead>
            <tbody>
                {{-- Saldo awal --}}
                @if($openingCash > 0)
                <tr style="background:#f0fdf4">
                    <td class="bold" style="position:sticky;left:0;background:#f0fdf4;z-index:1;color:var(--melon-dark)">
                        Saldo Awal KAS
                        <div style="font-size:9px;font-weight:400;color:var(--melon)">cutoff periode lalu</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        <td style="text-align:center;padding:6px 2px;{{ $day === 1 ? 'color:var(--melon-dark);font-weight:600' : 'color:#d1d5db' }}">
                            {{ $day === 1 ? number_format($openingCash/1000).'k' : '—' }}
                        </td>
                    @endfor
                    <td class="r bold" style="color:var(--melon-dark)">Rp {{ number_format($openingCash) }}</td>
                    <td class="r" style="position:sticky;right:0;background:#f0fdf4;color:var(--text3)">—</td>
                </tr>
                @endif

                {{-- Kategori pengeluaran --}}
                @foreach($categories as $cat)
                @php $catLabel = \App\Models\DailyExpense::$categoryLabels[$cat] ?? $cat; @endphp
                <tr>
                    <td class="bold" style="position:sticky;left:0;background:#fff;z-index:1;color:var(--text2)">{{ $catLabel }}</td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php $val = $expenseGrid[$cat][$day] ?? 0; @endphp
                    <td style="text-align:center;padding:6px 2px;{{ $val > 0 ? 'color:#dc2626;font-weight:600' : 'color:#d1d5db' }}">
                        {{ $val > 0 ? number_format($val/1000).'k' : '—' }}
                    </td>
                    @endfor
                    <td class="r bold" style="color:{{ ($categoryTotals[$cat] ?? 0) > 0 ? '#dc2626' : 'var(--text3)' }}">
                        {{ ($categoryTotals[$cat] ?? 0) > 0 ? 'Rp '.number_format($categoryTotals[$cat]) : '—' }}
                    </td>
                    @php $avgCat = ($categoryTotals[$cat] ?? 0) > 0 ? round($categoryTotals[$cat] / $summary['cfActiveDays']) : 0; @endphp
                    <td class="r" style="position:sticky;right:0;background:#fff;color:{{ $avgCat > 0 ? '#ef4444' : 'var(--text3)' }};font-weight:{{ $avgCat > 0 ? '600' : '400' }}">
                        {{ $avgCat > 0 ? 'Rp '.number_format($avgCat) : '—' }}
                    </td>
                </tr>
                @endforeach

                {{-- Total pengeluaran --}}
                <tr style="background:#dc2626;color:#fff;font-weight:600">
                    <td style="position:sticky;left:0;background:#dc2626;z-index:1;padding:7px 10px">Total Pengeluaran</td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php $val = $dayTotals[$day] ?? 0; @endphp
                    <td style="text-align:center;padding:6px 2px;color:{{ $val > 0 ? '#fecaca' : '#ef9999' }}">{{ $val > 0 ? number_format($val/1000).'k' : '—' }}</td>
                    @endfor
                    <td class="r" style="padding:7px 10px">Rp {{ number_format($totalExpense) }}</td>
                    <td class="r" style="position:sticky;right:0;background:#dc2626;padding:7px 10px;color:#fecaca">Rp {{ number_format($summary['avgExpense']) }}</td>
                </tr>

                {{-- TF ke Penampung --}}
                <tr style="background:#eff6ff">
                    <td class="bold" style="position:sticky;left:0;background:#eff6ff;z-index:1;color:#1e40af">TF ke Penampung</td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php $val = $depositsByDay[$day]['total'] ?? 0; @endphp
                    <td style="text-align:center;padding:6px 2px;{{ $val > 0 ? 'color:#1d4ed8;font-weight:600' : 'color:#d1d5db' }}">{{ $val > 0 ? number_format($val/1000).'k' : '—' }}</td>
                    @endfor
                    <td class="r bold" style="color:#1e40af">Rp {{ number_format($totalDeposits) }}</td>
                    <td class="r bold" style="position:sticky;right:0;background:#eff6ff;color:#1e40af">Rp {{ number_format($summary['avgDeposit']) }}</td>
                </tr>

                {{-- Admin TF --}}
                <tr style="background:#eff6ff">
                    <td style="position:sticky;left:0;background:#eff6ff;z-index:1;color:#3b82f6;font-size:10px;padding-left:18px">└ Admin TF Penampung</td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php $val = $depositsByDay[$day]['admin'] ?? 0; @endphp
                    <td style="text-align:center;padding:6px 2px;{{ $val > 0 ? 'color:#3b82f6;font-weight:600' : 'color:#d1d5db' }}">{{ $val > 0 ? number_format($val/1000).'k' : '—' }}</td>
                    @endfor
                    <td class="r" style="color:{{ $totalAdminFees > 0 ? '#3b82f6' : 'var(--text3)' }};font-weight:600">{{ $totalAdminFees > 0 ? 'Rp '.number_format($totalAdminFees) : '—' }}</td>
                    <td class="r" style="position:sticky;right:0;background:#eff6ff;color:{{ $summary['avgAdminFee'] > 0 ? '#3b82f6' : 'var(--text3)' }};font-weight:600">{{ $summary['avgAdminFee'] > 0 ? 'Rp '.number_format($summary['avgAdminFee']) : '—' }}</td>
                </tr>

                {{-- TF ke Rek Utama --}}
                <tr style="background:#f5f3ff">
                    <td class="bold" style="position:sticky;left:0;background:#f5f3ff;z-index:1;color:#6d28d9">
                        TF ke Rek Utama
                        <div style="font-size:9px;font-weight:400;color:#a78bfa">penampung → rek utama</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php $tf = ($transfersByDay[$day]['total'] ?? 0) + ($transfersByDay[$day]['surplus'] ?? 0); @endphp
                    <td style="text-align:center;padding:6px 2px;{{ $tf > 0 ? 'color:#6d28d9;font-weight:600' : 'color:#d1d5db' }}">{{ $tf > 0 ? number_format($tf/1000).'k' : '—' }}</td>
                    @endfor
                    <td class="r bold" style="color:{{ $totalTransferred > 0 ? '#6d28d9' : 'var(--text3)' }}">{{ $totalTransferred > 0 ? 'Rp '.number_format($totalTransferred) : '—' }}</td>
                    @php $avgTf = $totalTransferred > 0 ? round($totalTransferred / $summary['cfActiveDays']) : 0; @endphp
                    <td class="r" style="position:sticky;right:0;background:#f5f3ff;color:{{ $avgTf > 0 ? '#6d28d9' : 'var(--text3)' }};font-weight:600">{{ $avgTf > 0 ? 'Rp '.number_format($avgTf) : '—' }}</td>
                </tr>

                {{-- Kas Diterima --}}
                <tr style="background:#f0fdf4">
                    <td class="bold" style="position:sticky;left:0;background:#f0fdf4;z-index:1;color:var(--melon-dark)">
                        Kas Diterima
                        <div style="font-size:9px;font-weight:400;color:var(--melon)">penjualan gas riil</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php $val = $salesByDay[$day] ?? 0; @endphp
                    <td style="text-align:center;padding:6px 2px;{{ $val > 0 ? 'color:var(--melon-dark);font-weight:600' : 'color:#d1d5db' }}">{{ $val > 0 ? number_format($val/1000).'k' : '—' }}</td>
                    @endfor
                    <td class="r bold" style="color:var(--melon-dark)">Rp {{ number_format($totalIncome) }}</td>
                    <td class="r bold" style="position:sticky;right:0;background:#f0fdf4;color:var(--melon-dark)">Rp {{ number_format($summary['avgSales']) }}</td>
                </tr>

                {{-- Saldo KAS --}}
                <tr style="background:#fffbeb">
                    <td class="bold" style="position:sticky;left:0;background:#fffbeb;z-index:1;color:#92400e">
                        Saldo KAS (Fisik)
                        <div style="font-size:9px;font-weight:400;color:#b45309">uang di tangan</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php
                        $bal    = $dailyBalance[$day];
                        $hasAny = ($salesByDay[$day] ?? 0) > 0 || ($dayTotals[$day] ?? 0) > 0
                            || ($depositsByDay[$day]['total'] ?? 0) > 0
                            || ($day === 1 && $openingCash > 0);
                    @endphp
                    <td style="text-align:center;padding:6px 2px;font-size:10px;{{ !$hasAny ? 'color:#d1d5db' : ($bal > 0 ? 'color:#92400e;font-weight:600' : ($bal < 0 ? 'color:#dc2626;font-weight:700' : 'color:var(--text3)')) }}"
                        title="{{ $hasAny ? 'KAS tgl '.$day.': Rp '.number_format($bal) : '' }}">
                        {{ $hasAny ? number_format($bal/1000).'k' : '—' }}
                    </td>
                    @endfor
                    <td class="r bold" style="color:{{ $netKas >= 0 ? '#92400e' : '#dc2626' }}">Rp {{ number_format($netKas) }}</td>
                    <td class="r" style="position:sticky;right:0;background:#fffbeb;color:var(--text3)">—</td>
                </tr>

                {{-- Saldo BANK --}}
                <tr style="background:#eff6ff">
                    <td class="bold" style="position:sticky;left:0;background:#eff6ff;z-index:1;color:#1e40af">
                        Saldo BANK (Penampung)
                        <div style="font-size:9px;font-weight:400;color:#3b82f6">rek penampung</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php
                        $bbal    = $dailyBankBalance[$day];
                        $hasBank = ($depositsByDay[$day]['total'] ?? 0) > 0
                            || ($transfersByDay[$day]['total'] ?? 0) > 0
                            || ($withdrawalsByDay[$day] ?? 0) > 0
                            || ($day === 1 && $openingPenampung > 0);
                    @endphp
                    <td style="text-align:center;padding:6px 2px;font-size:10px;{{ !$hasBank ? 'color:#d1d5db' : ($bbal > 0 ? 'color:#1e40af;font-weight:600' : ($bbal < 0 ? 'color:#dc2626;font-weight:700' : 'color:var(--text3)')) }}"
                        title="{{ $hasBank ? 'BANK tgl '.$day.': Rp '.number_format($bbal) : '' }}">
                        {{ $hasBank ? number_format($bbal/1000).'k' : '—' }}
                    </td>
                    @endfor
                    <td class="r bold" style="color:{{ $finalBankBal >= 0 ? '#1e40af' : '#dc2626' }}">Rp {{ number_format($finalBankBal) }}</td>
                    <td class="r" style="position:sticky;right:0;background:#eff6ff;color:var(--text3)">—</td>
                </tr>

                {{-- Net Harian --}}
                <tr style="background:#374151;color:#fff;font-weight:600">
                    <td style="position:sticky;left:0;background:#374151;z-index:1;padding:7px 10px">
                        Net Harian
                        <div style="font-size:9px;font-weight:400;color:#9ca3af">penjualan − pengeluaran</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php
                        $inc  = ($salesByDay[$day] ?? 0);
                        $out  = ($dayTotals[$day] ?? 0);
                        $net2 = $inc - $out;
                        $hasD = ($salesByDay[$day] ?? 0) > 0 || ($dayTotals[$day] ?? 0) > 0;
                    @endphp
                    <td style="text-align:center;padding:6px 2px;color:{{ $net2 > 0 ? '#86efac' : ($net2 < 0 ? '#fca5a5' : '#9ca3af') }}">
                        {{ $hasD ? number_format($net2/1000).'k' : '—' }}
                    </td>
                    @endfor
                    <td class="r" style="padding:7px 10px;color:{{ $netKas >= 0 ? '#86efac' : '#fca5a5' }}">Rp {{ number_format($netKas) }}</td>
                    <td class="r" style="position:sticky;right:0;background:#374151;padding:7px 10px;color:{{ $summary['avgNet'] >= 0 ? '#86efac' : '#fca5a5' }}">Rp {{ number_format($summary['avgNet']) }}</td>
                </tr>

                {{-- Rata-rata --}}
                <tr style="background:var(--surface2);border-top:2px solid var(--border)">
                    <td style="position:sticky;left:0;background:var(--surface2);z-index:1;padding:7px 10px;font-weight:600;color:var(--text2)">
                        Rata-rata/Hari
                        <div style="font-size:9px;font-weight:400;color:var(--text3)">{{ $summary['cfActiveDays'] }} hari aktif</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        <td style="text-align:center;padding:6px 2px;color:var(--text3)">—</td>
                    @endfor
                    <td class="r bold" style="color:var(--text2)">Rp {{ number_format($summary['avgNet']) }}</td>
                    <td class="r bold" style="position:sticky;right:0;background:var(--surface2);color:var(--text2)">Rp {{ number_format($summary['avgNet']) }}</td>
                </tr>

                {{-- Sub-rata-rata --}}
                @foreach([
                    ['└ Avg Kas Diterima',    $summary['avgSales'],   'var(--melon-dark)'],
                    ['└ Avg Pengeluaran',     $summary['avgExpense'], '#dc2626'],
                    ['└ Avg TF ke Penampung', $summary['avgDeposit'], '#1d4ed8'],
                ] as [$lbl, $val, $col])
                <tr style="background:var(--surface2)">
                    <td style="position:sticky;left:0;background:var(--surface2);z-index:1;color:var(--text3);padding-left:18px;font-size:10px">{{ $lbl }}</td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        <td style="text-align:center;padding:6px 2px;color:var(--border)">—</td>
                    @endfor
                    <td class="r bold" style="color:{{ $col }}">Rp {{ number_format($val) }}</td>
                    <td class="r bold" style="position:sticky;right:0;background:var(--surface2);color:{{ $col }}">Rp {{ number_format($val) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div style="padding:8px 14px;font-size:10px;color:var(--text3);border-top:0.5px solid var(--border)">
        Nilai dalam ribuan (k).
        <strong style="color:var(--melon-dark)">Kas Diterima</strong> = paid_amount riil.
        <strong style="color:#92400e">Saldo KAS</strong> = uang fisik.
        <strong style="color:#1e40af">Saldo BANK</strong> = rek penampung.
    </div>
</div>

{{-- ══ DETAIL PENGELUARAN ══ --}}
<div class="s-card">
    <div class="s-card-header">📋 Detail Pengeluaran</div>
    <div class="scroll-x">
        <table class="mob-table">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Kategori</th>
                    <th>Keterangan</th>
                    <th class="r">Nominal</th>
                    @if($period->status === 'open') <th>Aksi</th> @endif
                </tr>
            </thead>
            <tbody>
                @php
                    $totalExpense = 0;
                @endphp
                @forelse($expenses as $exp)
                @php
                    $totalExpense += $exp->amount;
                @endphp
                <tr>
                    <td>{{ $exp->expense_date->format('d/m/Y') }}</td>
                    <td><span class="badge badge-orange">{{ $exp->categoryLabel() }}</span></td>
                    <td style="color:var(--text3)">{{ $exp->description ?: '—' }}</td>
                    <td class="r bold" style="color:#dc2626">Rp {{ number_format($exp->amount) }}</td>
                    @if($period->status === 'open')
                    <td>
                        <form method="POST" action="{{ route('cashflow.destroy', $exp) }}" style="display:inline" onsubmit="return confirm('Hapus?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="link-btn" style="color:#dc2626">Hapus</button>
                        </form>
                    </td>
                    @endif
                </tr>
                @empty
                <tr><td colspan="5" style="text-align:center;padding:20px;color:var(--text3)">Belum ada pengeluaran.</td></tr>
                @endforelse
                <tr style="background:#f9fafb;font-weight:700;border-top:2px solid #e5e7eb;">
                    <td colspan="3" class="r">TOTAL</td>
                    <td class="r" style="color:#dc2626">
                        Rp {{ number_format($totalExpense) }}
                    </td>
                    @if($period->status === 'open')
                    <td></td>
                    @endif
                </tr>

            </tbody>
        </table>
    </div>
</div>

</div>{{-- end x-data --}}

@endsection
