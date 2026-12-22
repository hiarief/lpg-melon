@php
$monthNames = [
1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',
5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',
9=>'September',10=>'Oktober',11=>'November',12=>'Desember',
];
$isEdit = isset($period);
$action = $isEdit ? route('periods.update', $period) : route('periods.store');
@endphp

<form method="POST" action="{{ $action }}" x-data="{
    hasCarryover: false,
    rows: {{ json_encode($carryoverRows) }},
    addRow() { this.rows.push({ outlet_id: '', qty: 0, price_per_unit: {{ $carryoverRows[0]['price_per_unit'] }} }) },
    removeRow(i) { if (this.rows.length > 1) this.rows.splice(i, 1) },
    totalCarryover() { return this.rows.reduce((s, r) => s + (parseInt(r.qty) || 0), 0) }
}">
    @csrf
    @if($isEdit) @method('PUT') @endif

    {{-- Bulan & Tahun --}}
    <div class="s-card">
        <div class="s-card-header">🗓 Bulan & Tahun</div>
        <div class="u-p-12px_14px u-d-grid u-gtc-1fr_1fr u-gap-10px">
            <div>
                <label class="field-label">Bulan</label>
                @if($isEdit)
                <input type="text" value="{{ $monthNames[$period->month] }}" class="field-input u-bg-surface2 u-c-text3 u-cursor-not-allowed" readonly>
                <span class="u-fs-10px u-c-text3 u-d-block u-mt-3px">Tidak bisa diubah</span>
                @else
                <select name="month" class="field-select" required>
                    @foreach($monthNames as $num => $name)
                    <option value="{{ $num }}" {{ $suggested->month == $num ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
                @endif
            </div>
            <div>
                <label class="field-label">Tahun</label>
                @if($isEdit)
                <input type="text" value="{{ $period->year }}" class="field-input u-bg-surface2 u-c-text3 u-cursor-not-allowed" readonly>
                <span class="u-fs-10px u-c-text3 u-d-block u-mt-3px">Tidak bisa diubah</span>
                @else
                <input type="number" name="year" value="{{ $suggested->year }}" min="2020" max="2100" class="field-input" required>
                @endif
            </div>
        </div>
    </div>

    {{-- Saldo Awal --}}
    <div class="s-card">
        <div class="s-card-header">💰 Saldo Awal</div>
        @if(!$isEdit && $latest)
        <div class="u-p-10px_14px_0 u-fs-11px u-c-text3">
            Terisi otomatis dari saldo akhir {{ $latest->label }}. Bisa diubah kalau uang aslinya berbeda.
        </div>
        @endif
        <div class="u-p-12px_14px u-d-grid u-gtc-1fr_1fr u-gap-10px">
            <div>
                <label class="field-label">Stok Tabung Sisa (tabung)</label>
                <input type="number" name="opening_stock" value="{{ old('opening_stock', $isEdit ? $period->opening_stock : $prevStockSisa) }}" min="0" class="field-input" required>
                @if(!$isEdit && $latest)
                <span class="u-fs-10px u-c-text3 u-d-block u-mt-3px">Sisa stok dari {{ $latest->label }}</span>
                @endif
            </div>
            <div>
                <label class="field-label">Saldo Kas Fisik Awal (Rp)</label>
                <input type="number" name="opening_cash" value="{{ old('opening_cash', $isEdit ? $period->opening_cash : $saldoAwal['opening_cash']) }}" class="field-input" required>
            </div>
            <div>
                <label class="field-label">Saldo Rek. Penampung Awal (Rp)</label>
                <input type="number" name="opening_penampung" value="{{ old('opening_penampung', $isEdit ? $period->opening_penampung : $saldoAwal['opening_penampung']) }}" class="field-input" required>
            </div>
            <div>
                <label class="field-label">Tabungan / Surplus Dibawa (Rp)</label>
                <input type="number" name="opening_surplus" value="{{ old('opening_surplus', $isEdit ? ($period->opening_surplus ?? 0) : $saldoAwal['opening_surplus']) }}" min="0" class="field-input">
                <span class="u-fs-10px u-c-text3 u-d-block u-mt-3px">Surplus transfer bulan lalu yang tersimpan di rek utama</span>
            </div>
            <div class="u-gc-1_-1">
                <label class="field-label">Harga Modal per Tabung (Rp)</label>
                <input type="number" name="cost_price" value="{{ old('cost_price', $isEdit ? $period->cost_price : $costPrice) }}" min="1000" max="100000" class="field-input" required>
                <span class="u-fs-10px u-c-text3 u-d-block u-mt-3px">Dipakai menghitung laba periode ini saja, bulan lain tidak berubah</span>
            </div>
        </div>
    </div>

    {{-- DO Carry-Over --}}
    <div class="s-card">
        <div class="s-card-header u-d-flex u-ai-center u-jc-space-between">
            <span>⚠️ DO Belum Lunas dari Bulan Lalu</span>
            <label class="u-d-flex u-ai-center u-gap-6px u-fs-11px u-fw-500 u-c-text2 u-cursor-pointer">
                <input type="checkbox" x-model="hasCarryover" class="u-accent-color-melon">
                Tambah DO lama manual
            </label>
        </div>
        <div class="u-p-12px_14px">

            {{-- Existing carry-over (edit mode) --}}
            @if($isEdit && $existingCarryoverDOs->count() > 0)
            <div class="u-bg-warn-soft u-bd-1px_solid_warn-line u-r-sm u-p-10px_12px u-mb-10px u-fs-11px">
                <div class="u-fw-600 u-c-orange-ink u-mb-6px">📦 DO Carry-Over yang sudah tercatat:</div>
                @foreach($existingCarryoverDOs as $udo)
                <div class="u-d-flex u-jc-space-between u-p-3px_0 u-c-text2">
                    <span>{{ $udo->outlet->name }} — {{ $udo->do_date->format('d/m/Y') }} ({{ $udo->qty }} tab × Rp {{ number_format($udo->price_per_unit, 0, ',', '.') }})</span>
                    <span class="u-fw-600 {{ $udo->payment_status === 'paid' ? 'u-c-melon-dark' : 'u-c-orange' }}">
                        {{ $udo->payment_status === 'paid' ? '✓ Lunas' : 'Sisa: Rp ' . number_format($udo->remainingAmount(), 0, ',', '.') }}
                    </span>
                </div>
                @endforeach
                <div class="u-mt-6px u-fs-10px u-c-orange">
                    Untuk mengubah, hapus di <a href="{{ route('do.index', ['period_id' => $period->id]) }}" class="u-c-orange-ink u-td-underline">DO Agen</a> lalu tambah ulang di sini.
                </div>
            </div>
            @endif

            {{-- Prev unpaid DO (create mode) --}}
            @if(!$isEdit && $prevUnpaidDOs->count() > 0)
            <div class="u-bg-subtle u-bd-1px_solid_danger-line u-r-sm u-p-10px_12px u-mb-10px u-fs-11px">
                <div class="u-fw-600 u-c-danger u-mb-6px">📋 DO yang masih belum lunas:</div>
                @foreach($prevUnpaidDOs as $udo)
                <div class="u-d-flex u-jc-space-between u-p-3px_0 u-c-text2">
                    <span>{{ $udo->outlet->name }} — {{ $udo->do_date->format('d/m/Y') }} ({{ $udo->qty }} tab)</span>
                    <span class="u-fw-600 u-c-danger">Sisa: Rp {{ number_format($udo->remainingAmount(), 0, ',', '.') }}</span>
                </div>
                @endforeach
                <div class="u-mt-6px u-fs-10px u-c-danger">
                    ⚡ DO ini sudah tercatat dan otomatis muncul di Transfer. Tidak perlu input ulang.
                </div>
            </div>
            @endif

            {{-- Carry-over rows input --}}
            <div x-show="hasCarryover" x-cloak x-transition>
            <fieldset :disabled="!hasCarryover" class="u-bd-0 u-p-0 u-m-0 u-minw-0">
                <div class="u-fs-11px u-c-text3 u-mb-8px">
                    Isi hanya jika ada DO lama yang <strong>belum pernah diinput</strong> ke sistem sama sekali.
                    @if($isEdit) Baris baru di sini akan ditambahkan ke carry-over yang ada. @endif
                </div>
                <div class="s-card u-mb-0">
                    <div class="scroll-x">
                        <table class="mob-table">
                            <thead>
                                <tr>
                                    <th>Pangkalan</th>
                                    <th class="r u-w-80px">Qty</th>
                                    <th class="r u-w-110px">Harga/tab</th>
                                    <th class="u-w-32px"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(row, i) in rows" :key="i">
                                    <tr>
                                        <td>
                                            <select :name="'carryover[' + i + '][outlet_id]'" x-model="row.outlet_id" class="field-select field-sm">
                                                <option value="">-- Pangkalan --</option>
                                                @foreach($outlets as $o)
                                                <option value="{{ $o->id }}">{{ $o->name }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="r">
                                            <input type="number" :name="'carryover[' + i + '][qty]'" x-model.number="row.qty" min="1" class="field-input u-p-6px_8px u-fs-11px u-ta-right">
                                        </td>
                                        <td class="r">
                                            <input type="number" :name="'carryover[' + i + '][price_per_unit]'" x-model.number="row.price_per_unit" min="1000" class="field-input u-p-6px_8px u-fs-11px u-ta-right">
                                        </td>
                                        <td class="u-ta-center">
                                            <button type="button" @click="removeRow(i)" class="u-bg-none u-bd-none u-fs-18px u-c-danger u-lh-1 u-cursor-pointer u-p-0">×</button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="4" class="u-p-8px_10px">
                                        <div class="u-d-flex u-ai-center u-jc-space-between">
                                            <button type="button" @click="addRow()" class="link-btn u-c-melon-dark">+ Tambah Baris</button>
                                            <span class="u-fs-10px u-c-text3">Total baru: <strong x-text="totalCarryover()"></strong> tabung</span>
                                        </div>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </fieldset>
            </div>

        </div>
    </div>

    {{-- Actions --}}
    <div class="u-d-flex u-gap-10px u-pt-4px">
        <button type="submit" class="btn-primary">
            {{ $isEdit ? '💾 Simpan Perubahan' : '✅ Buat Periode' }}
        </button>
        <a href="{{ $isEdit ? route('periods.show', $period) : route('periods.index') }}" class="btn-secondary">Batal</a>
    </div>

</form>
