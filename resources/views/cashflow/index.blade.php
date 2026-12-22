@extends('layouts.app')
@section('title','Cashflow Harian')
@section('content')

<div x-data="{ showForm: false, showBulk: false }">

{{-- ══ HEADER ══ --}}
<div class="page-header-row">
    <div class="page-header-left">
        <span class="page-title">💸 Cashflow Harian</span>
        <form method="GET" action="{{ route('cashflow.index') }}">
            <select name="period_id" onchange="this.form.submit()" class="field-select field-select-inline">
                @foreach($periods as $periodItem)
                    <option value="{{ $periodItem->id }}" {{ $periodItem->id == $period->id ? 'selected' : '' }}>
                        {{ $periodItem->label }}
                    </option>
                @endforeach
            </select>
        </form>
        <span class="u-fs-10px u-c-text3">{{ $summary['cfActiveDays'] }} hari aktif</span>
    </div>
    @if($period->status === 'open')
        <div class="u-d-flex u-gap-6px u-fxw-wrap">
            <button @click="showForm = !showForm; showBulk = false" class="btn-secondary btn-sm u-bg-warn-soft u-c-orange u-bdc-orange-line">+ Input 1 Baris</button>
            <button @click="showBulk = !showBulk; showForm = false" class="btn-primary btn-sm">+ Input Bulk</button>
        </div>
    @endif
</div>

{{-- ══ FORM INPUT ══ --}}
@if($period->status === 'open')
<div x-show="showForm" x-cloak x-transition class="u-mb-10px">
    <div class="s-card">
        <div class="s-card-header">+ Input Pengeluaran</div>
        <div class="u-p-12px_14px">
            <form method="POST" action="{{ route('cashflow.store') }}" class="u-d-flex u-fxd-column u-gap-10px">
                @csrf
                <input type="hidden" name="period_id" value="{{ $period->id }}">
                <div class="u-d-grid u-gtc-1fr_1fr u-gap-10px">
                    <div>
                        <label class="field-label">Tanggal</label>
                        <input type="date" name="expense_date" value="{{ $period->defaultDate() }}" min="{{ $period->firstDate() }}" max="{{ $period->lastDate() }}" class="field-input" required>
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
                        <input type="number" name="amount" min="1" max="100000000" class="field-input" required>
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
<div x-show="showBulk" x-cloak x-transition class="u-mb-10px"x-data="{
        rows: [{ category: '{{ array_key_first(\App\Models\DailyExpense::$categoryLabels) }}', amount: '', description: '' }],
        addRow()    { this.rows.push({ category: '{{ array_key_first(\App\Models\DailyExpense::$categoryLabels) }}', amount: '', description: '' }) },
        removeRow(i){ if (this.rows.length > 1) this.rows.splice(i, 1) },
        totalAmount() { return this.rows.reduce((s, r) => s + (parseInt(r.amount) || 0), 0) },
        totalBaris()  { return this.rows.filter(r => (parseInt(r.amount) || 0) > 0).length }
     }">
    <div class="s-card">
        <div class="s-card-header">📋 Input Pengeluaran Bulk</div>
        <div class="u-p-12px_14px">
            <form method="POST" action="{{ route('cashflow.bulk-store') }}">
                @csrf
                <input type="hidden" name="period_id" value="{{ $period->id }}">

                <div class="u-mb-12px u-maxw-240px">
                    <label class="field-label">Tanggal (berlaku untuk semua baris)</label>
                    <input type="date" name="expense_date" value="{{ $period->defaultDate() }}" min="{{ $period->firstDate() }}" max="{{ $period->lastDate() }}" class="field-input" required>
                </div>

                <div class="scroll-x u-mb-10px">
                    <table class="mob-table u-fs-12px">
                        <thead>
                            <tr>
                                <th class="u-minw-140px">Kategori</th>
                                <th class="u-minw-120px u-ta-center">Nominal (Rp)</th>
                                <th class="u-minw-160px">Keterangan</th>
                                <th class="u-w-28px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(row, i) in rows" :key="i">
                                <tr>
                                    <td class="u-p-4px_4px">
                                        <select :name="'rows['+i+'][category]'" x-model="row.category"
                                                class="field-select u-p-6px_8px u-fs-12px" required>
                                            @foreach(\App\Models\DailyExpense::$categoryLabels as $key => $label)
                                                <option value="{{ $key }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="u-p-4px_4px">
                                        <input type="number" :name="'rows['+i+'][amount]'" x-model="row.amount" min="1" max="100000000"
                                               class="field-input u-p-6px_8px u-fs-12px u-ta-right" required>
                                    </td>
                                    <td class="u-p-4px_4px">
                                        <input type="text" :name="'rows['+i+'][description]'" x-model="row.description"
                                               placeholder="Opsional" class="field-input u-p-6px_8px u-fs-12px">
                                    </td>
                                    <td class="u-ta-center u-p-4px_4px">
                                        <button type="button" @click="removeRow(i)"
                                                class="u-bg-none u-bd-none u-c-danger u-fs-18px u-lh-1 u-cursor-pointer u-p-0">×</button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                {{-- Total sebelum simpan --}}
                <div class="u-bg-surface2 u-bd-1px_solid_border u-r-sm u-p-10px_12px u-mb-10px u-d-flex u-ai-center u-jc-space-between u-gap-10px u-fxw-wrap">
                    <div>
                        <div class="u-fs-10px u-c-text3">Total pengeluaran yang akan disimpan</div>
                        <div class="u-fs-10px u-c-text3"x-text="totalBaris() + ' baris terisi'"></div>
                    </div>
                    <div class="u-fs-20px u-fw-700 u-c-danger u-ws-nowrap"x-text="'Rp ' + totalAmount().toLocaleString('id')"></div>
                </div>

                <div class="u-d-flex u-ai-center u-jc-space-between u-gap-8px">
                    <button type="button" @click="addRow()"
                            class="u-bg-none u-bd-none u-fs-12px u-c-violet u-cursor-pointer u-fw-500">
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
    <div class="u-p-12px_14px u-d-flex u-fxd-column u-gap-14px">

        {{-- Pemasukan --}}
        @include('cashflow._section-header', ['color' => 'var(--melon)', 'label' => 'Pemasukan'])
        <div class="u-d-grid u-gtc-1fr_1fr u-gap-8px">
            <div class="card u-p-10px_12px">
                <div class="u-fs-10px u-c-text3">Penjualan gas (kas diterima)</div>
                <div class="u-fs-16px u-fw-600 u-c-melon-dark u-mt-2px">Rp {{ number_format($totalIncome, 0, ',', '.') }}</div>
                <div class="u-fs-10px u-c-text3">avg Rp {{ number_format($summary['avgSales'], 0, ',', '.') }}/hari</div>
            </div>
            <div class="card u-p-10px_12px">
                <div class="u-fs-10px u-c-text3">Margin Kotor (setelah HPP)</div>
                <div class="u-fs-16px u-fw-600 u-c-info-ink u-mt-2px">Rp {{ number_format($totalMargin, 0, ',', '.') }}</div>
                <div class="u-fs-10px u-c-text3">avg Rp {{ number_format($totalMargin > 0 ? round($totalMargin / $summary['cfActiveDays']) : 0, 0, ',', '.') }}/hari</div>
            </div>
            @if($openingCash != 0)
            <div class="card u-p-10px_12px">
                <div class="u-fs-10px u-c-text3">Saldo awal KAS</div>
                <div class="u-fs-16px u-fw-600 u-c-orange u-mt-2px">Rp {{ number_format($openingCash, 0, ',', '.') }}</div>
                <div class="u-fs-10px u-c-text3">cutoff periode lalu</div>
            </div>
            @endif
            <div class="card u-p-10px_12px">
                <div class="u-fs-10px u-c-text3">Total kas tersedia</div>
                <div class="u-fs-16px u-fw-600 u-c-text1 u-mt-2px">Rp {{ number_format($summary['totalAvailable'], 0, ',', '.') }}</div>
                <div class="u-fs-10px u-c-text3">saldo awal + penjualan riil</div>
            </div>
        </div>

        {{-- Pengeluaran Operasional --}}
        @include('cashflow._section-header', ['color' => 'var(--c-danger)', 'label' => 'Pengeluaran Operasional'])
        <div class="u-d-grid u-gtc-1fr_1fr u-gap-8px">
            <div class="card u-p-10px_12px">
                <div class="u-fs-10px u-c-text3">Total pengeluaran</div>
                <div class="u-fs-16px u-fw-600 u-c-danger u-mt-2px">Rp {{ number_format($totalExpense, 0, ',', '.') }}</div>
                <div class="u-fs-10px u-c-text3">avg Rp {{ number_format($summary['avgExpense'], 0, ',', '.') }}/hari</div>
            </div>
        </div>

        {{-- Transfer ke Penampung --}}
        @include('cashflow._section-header', ['color' => 'var(--c-info)', 'label' => 'Transfer ke Penampung'])
        <div class="u-d-grid u-gtc-1fr_1fr u-gap-8px">
            <div class="card u-p-10px_12px">
                <div class="u-fs-10px u-c-text3">TF ke rekening penampung</div>
                <div class="u-fs-16px u-fw-600 u-c-info u-mt-2px">Rp {{ number_format($totalDeposits, 0, ',', '.') }}</div>
                <div class="u-fs-10px u-c-text3">avg Rp {{ number_format($summary['avgDeposit'], 0, ',', '.') }}/hari</div>
            </div>
            <div class="card u-p-10px_12px">
                <div class="u-fs-10px u-c-text3">Admin TF penampung</div>
                <div class="u-fs-16px u-fw-600 u-c-info u-mt-2px">{{ $totalAdminFees > 0 ? 'Rp '.number_format($totalAdminFees, 0, ',', '.') : '—' }}</div>
                <div class="u-fs-10px u-c-text3">avg Rp {{ number_format($summary['avgAdminFee'], 0, ',', '.') }}/hari</div>
            </div>
        </div>

        {{-- Transfer ke Rekening Utama --}}
        @include('cashflow._section-header', ['color' => 'var(--c-violet)', 'label' => 'Transfer ke Rekening Utama'])
        <div class="u-d-grid u-gtc-1fr_1fr u-gap-8px">
            <div class="card u-p-10px_12px">
                <div class="u-fs-10px u-c-text3">TF ke rekening utama</div>
                <div class="u-fs-16px u-fw-600 u-c-violet u-mt-2px">{{ $totalTransferred > 0 ? 'Rp '.number_format($totalTransferred, 0, ',', '.') : '—' }}</div>
                <div class="u-fs-10px u-c-text3">avg Rp {{ number_format($summary['avgNet'], 0, ',', '.') }}/hari</div>
            </div>
            <div class="card u-p-10px_12px">
                <div class="u-fs-10px u-c-text3">Surplus (tabungan)</div>
                <div class="u-fs-16px u-fw-600 u-c-violet u-mt-2px">{{ $totalSurplus > 0 ? 'Rp '.number_format($totalSurplus, 0, ',', '.') : '—' }}</div>
                <div class="u-fs-10px u-c-text3">tidak dihitung sebagai pengeluaran</div>
            </div>
        </div>

        {{-- Saldo Akhir --}}
        @include('cashflow._section-header', ['color' => 'var(--c-warn)', 'label' => 'Saldo Akhir'])
        <div class="u-d-grid u-gtc-1fr_1fr u-gap-8px">
            <div class="card u-p-10px_12px">
                <div class="u-fs-10px u-c-text3">Saldo KAS (fisik)</div>
                <div class="u-fs-16px u-fw-600 {{ $netKas >= 0 ? 'u-c-orange' : 'u-c-danger' }} u-mt-2px">Rp {{ number_format($netKas, 0, ',', '.') }}</div>
                <div class="u-fs-10px u-c-text3">avg Rp {{ number_format($summary['avgDailyCashBal'], 0, ',', '.') }}/hari</div>
            </div>
            <div class="card u-p-10px_12px">
                <div class="u-fs-10px u-c-text3">Saldo BANK (penampung)</div>
                <div class="u-fs-16px u-fw-600 {{ $finalBankBal >= 0 ? 'u-c-violet' : 'u-c-danger' }} u-mt-2px">Rp {{ number_format($finalBankBal, 0, ',', '.') }}</div>
                <div class="u-fs-10px u-c-text3">avg Rp {{ number_format($summary['avgDailyBankBal'], 0, ',', '.') }}/hari</div>
            </div>
        </div>

        {{-- Net cashflow banner --}}
        <div class="u-bg-melon-50 u-bd-1px_solid_border u-r-sm u-p-12px_14px u-d-flex u-ai-center u-jc-space-between u-gap-10px">
            <div>
                <div class="u-fs-12px u-fw-600 u-c-text1">Total KAS + Penampung</div>
                <div class="u-fs-10px u-c-text3 u-mt-2px">saldo KAS fisik + saldo rekening penampung</div>
            </div>
            <div class="u-fs-20px u-fw-700 {{ $netTotal >= 0 ? 'u-c-melon-dark' : 'u-c-danger' }} u-ws-nowrap">
                Rp {{ number_format($netTotal, 0, ',', '.') }}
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
                    <th class="u-pos-sticky u-left-0 u-bg-subtle u-z-index-2 u-minw-110px">Kategori</th>
                    @for($d = 1; $d <= $daysInMonth; $d++)
                        <th class="u-ta-center u-w-28px u-p-6px_2px">{{ $d }}</th>
                    @endfor
                    <th class="r u-bg-melon-50">Total</th>
                    <th class="r u-bg-warn-soft u-pos-sticky u-right-0 u-z-index-2 u-ws-nowrap">Avg/Hari</th>
                </tr>
            </thead>
            <tbody>
                {{-- Saldo awal --}}
                @if($openingCash != 0)
                <tr class="u-bg-subtle">
                    <td class="bold u-pos-sticky u-left-0 u-bg-subtle u-z-index-1 u-c-melon-dark">
                        Saldo Awal KAS
                        <div class="u-fs-10px u-fw-400 u-c-melon">cutoff periode lalu</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        <td class="u-ta-center u-p-6px_2px {{ $day === 1 ? 'u-c-melon-dark u-fw-600' : 'u-c-line' }}">
                            {{ $day === 1 ? number_format($openingCash/1000, 0, ',', '.').'k' : '—' }}
                        </td>
                    @endfor
                    <td class="r bold u-c-melon-dark">Rp {{ number_format($openingCash, 0, ',', '.') }}</td>
                    <td class="r u-pos-sticky u-right-0 u-bg-subtle u-c-text3">—</td>
                </tr>
                @endif

                {{-- Kategori pengeluaran --}}
                @foreach($categories as $cat)
                @php $catLabel = \App\Models\DailyExpense::$categoryLabels[$cat] ?? $cat; @endphp
                <tr>
                    <td class="bold u-pos-sticky u-left-0 u-bg-white u-z-index-1 u-c-text2">{{ $catLabel }}</td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php $val = $expenseGrid[$cat][$day] ?? 0; @endphp
                    <td class="u-ta-center u-p-6px_2px {{ $val > 0 ? 'u-c-danger u-fw-600' : 'u-c-line' }}">
                        {{ $val > 0 ? number_format($val/1000, 0, ',', '.').'k' : '—' }}
                    </td>
                    @endfor
                    <td class="r bold {{ ($categoryTotals[$cat] ?? 0) > 0 ? 'u-c-danger' : 'u-c-text3' }}">
                        {{ ($categoryTotals[$cat] ?? 0) > 0 ? 'Rp '.number_format($categoryTotals[$cat], 0, ',', '.') : '—' }}
                    </td>
                    @php $avgCat = ($categoryTotals[$cat] ?? 0) > 0 ? round($categoryTotals[$cat] / $summary['cfActiveDays']) : 0; @endphp
                    <td class="r u-pos-sticky u-right-0 u-bg-white {{ $avgCat > 0 ? 'u-c-danger' : 'u-c-text3' }} {{ $avgCat > 0 ? 'u-fw-600' : 'u-fw-400' }}">
                        {{ $avgCat > 0 ? 'Rp '.number_format($avgCat, 0, ',', '.') : '—' }}
                    </td>
                </tr>
                @endforeach

                {{-- Total pengeluaran --}}
                <tr class="u-bg-danger u-c-white u-fw-600">
                    <td class="u-pos-sticky u-left-0 u-bg-danger u-z-index-1 u-p-6px_10px">Total Pengeluaran</td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php $val = $dayTotals[$day] ?? 0; @endphp
                    <td class="u-ta-center u-p-6px_2px {{ $val > 0 ? 'u-c-danger-soft' : 'u-c-danger-line' }}">{{ $val > 0 ? number_format($val/1000, 0, ',', '.').'k' : '—' }}</td>
                    @endfor
                    <td class="r u-p-6px_10px">Rp {{ number_format($totalExpense, 0, ',', '.') }}</td>
                    <td class="r u-pos-sticky u-right-0 u-bg-danger u-p-6px_10px u-c-danger-soft">Rp {{ number_format($summary['avgExpense'], 0, ',', '.') }}</td>
                </tr>

                {{-- TF ke Penampung --}}
                <tr class="u-bg-info-soft">
                    <td class="bold u-pos-sticky u-left-0 u-bg-info-soft u-z-index-1 u-c-violet">TF ke Penampung</td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php $val = $depositsByDay[$day]['total'] ?? 0; @endphp
                    <td class="u-ta-center u-p-6px_2px {{ $val > 0 ? 'u-c-info u-fw-600' : 'u-c-line' }}">{{ $val > 0 ? number_format($val/1000, 0, ',', '.').'k' : '—' }}</td>
                    @endfor
                    <td class="r bold u-c-violet">Rp {{ number_format($totalDeposits, 0, ',', '.') }}</td>
                    <td class="r bold u-pos-sticky u-right-0 u-bg-info-soft u-c-violet">Rp {{ number_format($summary['avgDeposit'], 0, ',', '.') }}</td>
                </tr>

                {{-- Admin TF --}}
                <tr class="u-bg-info-soft">
                    <td class="u-pos-sticky u-left-0 u-bg-info-soft u-z-index-1 u-c-info u-fs-10px u-pl-18px">└ Admin TF Penampung</td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php $val = $depositsByDay[$day]['admin'] ?? 0; @endphp
                    <td class="u-ta-center u-p-6px_2px {{ $val > 0 ? 'u-c-info u-fw-600' : 'u-c-line' }}">{{ $val > 0 ? number_format($val/1000, 0, ',', '.').'k' : '—' }}</td>
                    @endfor
                    <td class="r {{ $totalAdminFees > 0 ? 'u-c-info' : 'u-c-text3' }} u-fw-600">{{ $totalAdminFees > 0 ? 'Rp '.number_format($totalAdminFees, 0, ',', '.') : '—' }}</td>
                    <td class="r u-pos-sticky u-right-0 u-bg-info-soft {{ $summary['avgAdminFee'] > 0 ? 'u-c-info' : 'u-c-text3' }} u-fw-600">{{ $summary['avgAdminFee'] > 0 ? 'Rp '.number_format($summary['avgAdminFee'], 0, ',', '.') : '—' }}</td>
                </tr>

                {{-- TF ke Rek Utama --}}
                <tr class="u-bg-subtle">
                    <td class="bold u-pos-sticky u-left-0 u-bg-subtle u-z-index-1 u-c-violet">
                        TF ke Rek Utama
                        <div class="u-fs-10px u-fw-400 u-c-violet">penampung → rek utama</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php $tf = $transfersByDay[$day]['total'] ?? 0; @endphp
                    <td class="u-ta-center u-p-6px_2px {{ $tf > 0 ? 'u-c-violet u-fw-600' : 'u-c-line' }}">{{ $tf > 0 ? number_format($tf/1000, 0, ',', '.').'k' : '—' }}</td>
                    @endfor
                    <td class="r bold {{ $totalTransferred > 0 ? 'u-c-violet' : 'u-c-text3' }}">{{ $totalTransferred > 0 ? 'Rp '.number_format($totalTransferred, 0, ',', '.') : '—' }}</td>
                    @php $avgTf = $totalTransferred > 0 ? round($totalTransferred / $summary['cfActiveDays']) : 0; @endphp
                    <td class="r u-pos-sticky u-right-0 u-bg-subtle {{ $avgTf > 0 ? 'u-c-violet' : 'u-c-text3' }} u-fw-600">{{ $avgTf > 0 ? 'Rp '.number_format($avgTf, 0, ',', '.') : '—' }}</td>
                </tr>

                {{-- Kas Diterima --}}
                <tr class="u-bg-subtle">
                    <td class="bold u-pos-sticky u-left-0 u-bg-subtle u-z-index-1 u-c-melon-dark">
                        Kas Diterima
                        <div class="u-fs-10px u-fw-400 u-c-melon">penjualan gas riil</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php $val = $salesByDay[$day] ?? 0; @endphp
                    <td class="u-ta-center u-p-6px_2px {{ $val > 0 ? 'u-c-melon-dark u-fw-600' : 'u-c-line' }}">{{ $val > 0 ? number_format($val/1000, 0, ',', '.').'k' : '—' }}</td>
                    @endfor
                    <td class="r bold u-c-melon-dark">Rp {{ number_format($totalIncome, 0, ',', '.') }}</td>
                    <td class="r bold u-pos-sticky u-right-0 u-bg-subtle u-c-melon-dark">Rp {{ number_format($summary['avgSales'], 0, ',', '.') }}</td>
                </tr>

                {{-- Saldo KAS --}}
                <tr class="u-bg-warn-soft">
                    <td class="bold u-pos-sticky u-left-0 u-bg-warn-soft u-z-index-1 u-c-orange-ink">
                        Saldo KAS (Fisik)
                        <div class="u-fs-10px u-fw-400 u-c-orange">uang di tangan</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php
                        $bal    = $dailyBalance[$day];
                        $hasAny = ($salesByDay[$day] ?? 0) > 0 || ($dayTotals[$day] ?? 0) > 0
                            || ($depositsByDay[$day]['total'] ?? 0) > 0
                            || ($day === 1 && $openingCash != 0);
                    @endphp
                    <td class="u-ta-center u-p-6px_2px u-fs-10px {{ !$hasAny ? 'u-c-line' : ($bal > 0 ? 'u-c-orange-ink u-fw-600' : ($bal < 0 ? 'u-c-danger u-fw-700' : 'u-c-text3')) }}"title="{{ $hasAny ? 'KAS tgl '.$day.': Rp '.number_format($bal, 0, ',', '.') : '' }}">
                        {{ $hasAny ? number_format($bal/1000, 0, ',', '.').'k' : '—' }}
                    </td>
                    @endfor
                    <td class="r bold {{ $netKas >= 0 ? 'u-c-orange-ink' : 'u-c-danger' }}">Rp {{ number_format($netKas, 0, ',', '.') }}</td>
                    <td class="r u-pos-sticky u-right-0 u-bg-warn-soft u-c-text3">—</td>
                </tr>

                {{-- Saldo BANK --}}
                <tr class="u-bg-info-soft">
                    <td class="bold u-pos-sticky u-left-0 u-bg-info-soft u-z-index-1 u-c-violet">
                        Saldo BANK (Penampung)
                        <div class="u-fs-10px u-fw-400 u-c-info">rek penampung</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php
                        $bbal    = $dailyBankBalance[$day];
                        $hasBank = ($depositsByDay[$day]['total'] ?? 0) > 0
                            || ($transfersByDay[$day]['total'] ?? 0) > 0
                            || ($withdrawalsByDay[$day] ?? 0) > 0
                            || ($day === 1 && $openingPenampung != 0);
                    @endphp
                    <td class="u-ta-center u-p-6px_2px u-fs-10px {{ !$hasBank ? 'u-c-line' : ($bbal > 0 ? 'u-c-violet u-fw-600' : ($bbal < 0 ? 'u-c-danger u-fw-700' : 'u-c-text3')) }}"title="{{ $hasBank ? 'BANK tgl '.$day.': Rp '.number_format($bbal, 0, ',', '.') : '' }}">
                        {{ $hasBank ? number_format($bbal/1000, 0, ',', '.').'k' : '—' }}
                    </td>
                    @endfor
                    <td class="r bold {{ $finalBankBal >= 0 ? 'u-c-violet' : 'u-c-danger' }}">Rp {{ number_format($finalBankBal, 0, ',', '.') }}</td>
                    <td class="r u-pos-sticky u-right-0 u-bg-info-soft u-c-text3">—</td>
                </tr>

                {{-- Net Harian --}}
                <tr class="u-bg-text1 u-c-white u-fw-600">
                    <td class="u-pos-sticky u-left-0 u-bg-text1 u-z-index-1 u-p-6px_10px">
                        Net Harian
                        <div class="u-fs-10px u-fw-400 u-c-faint">penjualan − pengeluaran</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                    @php
                        $inc  = ($salesByDay[$day] ?? 0);
                        $out  = ($dayTotals[$day] ?? 0);
                        $net2 = $inc - $out;
                        $hasD = ($salesByDay[$day] ?? 0) > 0 || ($dayTotals[$day] ?? 0) > 0;
                    @endphp
                    <td class="u-ta-center u-p-6px_2px {{ $net2 > 0 ? 'u-c-ok-line' : ($net2 < 0 ? 'u-c-danger-line' : 'u-c-faint') }}">
                        {{ $hasD ? number_format($net2/1000, 0, ',', '.').'k' : '—' }}
                    </td>
                    @endfor
                    <td class="r u-p-6px_10px {{ $netKas >= 0 ? 'u-c-ok-line' : 'u-c-danger-line' }}">Rp {{ number_format($netKas, 0, ',', '.') }}</td>
                    <td class="r u-pos-sticky u-right-0 u-bg-text1 u-p-6px_10px {{ $summary['avgNet'] >= 0 ? 'u-c-ok-line' : 'u-c-danger-line' }}">Rp {{ number_format($summary['avgNet'], 0, ',', '.') }}</td>
                </tr>

                {{-- Rata-rata --}}
                <tr class="u-bg-surface2 u-bdt-2px_solid_border">
                    <td class="u-pos-sticky u-left-0 u-bg-surface2 u-z-index-1 u-p-6px_10px u-fw-600 u-c-text2">
                        Rata-rata/Hari
                        <div class="u-fs-10px u-fw-400 u-c-text3">{{ $summary['cfActiveDays'] }} hari aktif</div>
                    </td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        <td class="u-ta-center u-p-6px_2px u-c-text3">—</td>
                    @endfor
                    <td class="r bold u-c-text2">Rp {{ number_format($summary['avgNet'], 0, ',', '.') }}</td>
                    <td class="r bold u-pos-sticky u-right-0 u-bg-surface2 u-c-text2">Rp {{ number_format($summary['avgNet'], 0, ',', '.') }}</td>
                </tr>

                {{-- Sub-rata-rata --}}
                @foreach([
                    ['└ Avg Kas Diterima',    $summary['avgSales'],   'var(--melon-dark)'],
                    ['└ Avg Pengeluaran',     $summary['avgExpense'], 'var(--c-danger)'],
                    ['└ Avg TF ke Penampung', $summary['avgDeposit'], 'var(--c-info)'],
                ] as [$lbl, $val, $col])
                <tr class="u-bg-surface2">
                    <td class="u-pos-sticky u-left-0 u-bg-surface2 u-z-index-1 u-c-text3 u-pl-18px u-fs-10px">{{ $lbl }}</td>
                    @for($day = 1; $day <= $daysInMonth; $day++)
                        <td class="u-ta-center u-p-6px_2px u-c-border">—</td>
                    @endfor
                    <td class="r bold v-c" style="--v-c:{{ $col }}">Rp {{ number_format($val, 0, ',', '.') }}</td>
                    <td class="r bold u-pos-sticky u-right-0 u-bg-surface2 v-c" style="--v-c:{{ $col }}">Rp {{ number_format($val, 0, ',', '.') }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="u-p-8px_14px u-fs-10px u-c-text3 u-bdt-1px_solid_border">
        Nilai dalam ribuan (k).
        <strong class="u-c-melon-dark">Kas Diterima</strong> = paid_amount riil.
        <strong class="u-c-orange-ink">Saldo KAS</strong> = uang fisik.
        <strong class="u-c-violet">Saldo BANK</strong> = rek penampung.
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
                <tr class="{{ ($prevDay ?? null) !== ($prevDay = $exp->expense_date->format('Y-m-d')) ? 'day-start' : '' }}">
                    <td>{{ $exp->expense_date->format('d/m/Y') }}</td>
                    <td><span class="badge badge-orange">{{ $exp->categoryLabel() }}</span></td>
                    <td class="u-c-text3">{{ $exp->description ?: '—' }}</td>
                    <td class="r bold u-c-danger">Rp {{ number_format($exp->amount, 0, ',', '.') }}</td>
                    @if($period->status === 'open')
                    <td>
                        <form method="POST" action="{{ route('cashflow.destroy', $exp) }}" class="u-d-inline"onsubmit="return confirm('Hapus?')">
                            @csrf @method('DELETE')
                            <button type="submit" class="link-btn u-c-danger">Hapus</button>
                        </form>
                    </td>
                    @endif
                </tr>
                @empty
                <tr><td colspan="5" class="u-ta-center u-p-20px u-c-text3">Belum ada pengeluaran.</td></tr>
                @endforelse
                <tr class="u-bg-subtle u-fw-700 u-bdt-2px_solid_line">
                    <td colspan="3" class="r">TOTAL</td>
                    <td class="r u-c-danger">
                        Rp {{ number_format($totalExpense, 0, ',', '.') }}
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
