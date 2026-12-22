@extends('layouts.app')
@section('title', isset($distribution) ? 'Edit Distribusi' : 'Input Distribusi')
@section('content')

<div class="u-mt-4px u-mb-12px">
    <a href="{{ route('distributions.index', ['period_id' => isset($distribution) ? $distribution->period_id : $period->id]) }}" class="back-link-dox">← Distribusi</a>
    <div class="page-title">
        {{ isset($distribution) ? '✏️ Edit Distribusi' : '🚚 Input Distribusi' }}
    </div>
</div>

<form method="POST"
    action="{{ isset($distribution) ? route('distributions.update', $distribution) : route('distributions.store') }}"
    x-data="{
        status: '{{ isset($distribution) ? $distribution->payment_status : 'paid' }}',
        qty: {{ isset($distribution) ? $distribution->qty : (old('qty') ?: 0) }},
        price: {{ isset($distribution) ? $distribution->price_per_unit : (old('price_per_unit') ?: \App\Models\Customer::PRICE) }},
        prices: @js($prices ?? null),
        get total() { return this.qty > 0 && this.price > 0 ? this.qty * this.price : 0; },
        fmt(n) { return n > 0 ? 'Rp ' + new Intl.NumberFormat('id-ID').format(n) : '-'; }
    }">
    @csrf
    @if(isset($distribution)) @method('PUT') @endif
    @unless(isset($distribution))
        <input type="hidden" name="period_id" value="{{ $period->id }}">
    @endunless

    {{-- Kurir & Tanggal --}}
    <div class="s-card">
        <div class="s-card-header">🚚 Detail Distribusi</div>
        <div class="u-p-12px_14px u-d-flex u-fxd-column u-gap-10px">

            <div class="u-d-grid u-gtc-1fr_1fr u-gap-10px">
                <div>
                    <label class="field-label">Kurir</label>
                    <select name="courier_id" class="field-select" required>
                        @foreach($couriers as $c)
                            <option value="{{ $c->id }}"
                                {{ isset($distribution) && $distribution->courier_id == $c->id ? 'selected' : '' }}>
                                {{ $c->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="field-label">Tanggal</label>
                    <input type="date" name="dist_date"
                        value="{{ isset($distribution) ? $distribution->dist_date->format('Y-m-d') : old('dist_date', $period->defaultDate()) }}"
                        min="{{ ($distribution->period ?? $period)->firstDate() }}" max="{{ ($distribution->period ?? $period)->lastDate() }}"
                        class="field-input" required>
                </div>
            </div>

            <div>
                <label class="field-label">Customer</label>
                <select name="customer_id" class="field-select" required
                    @change="if (prices) price = prices[$event.target.value] ?? {{ \App\Models\Customer::PRICE }}">
                    <option value="">-- Pilih Customer --</option>
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}"
                            {{ isset($distribution) && $distribution->customer_id == $c->id ? 'selected' : '' }}>
                            {{ $c->name }}{{ $c->type === 'contract' ? ' ★ Kontrak' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="u-d-grid u-gtc-1fr_1fr u-gap-10px">
                <div>
                    <label class="field-label">Qty (tabung)</label>
                    <input type="number" name="qty" x-model.number="qty"
                        value="{{ isset($distribution) ? $distribution->qty : old('qty') }}"
                        min="1" class="field-input" required>
                </div>
                <div>
                    <label class="field-label">Harga/Tabung (Rp)</label>
                    <input type="number" name="price_per_unit" x-model.number="price"
                        value="{{ isset($distribution) ? $distribution->price_per_unit : old('price_per_unit', \App\Models\Customer::PRICE) }}"
                        min="0" max="25000" class="field-input" required>
                </div>
            </div>

            {{-- Live total --}}
            <div class="u-d-flex u-ai-center u-jc-space-between u-bg-melon-50 u-bd-1px_solid_border u-r-sm u-p-10px_12px">
                <span class="u-fs-12px u-c-text3">
                    <span x-text="qty || 0" class="u-fw-600 u-c-text1"></span> tabung
                    &times;
                    <span x-text="fmt(price)" class="u-fw-600 u-c-text1"></span>
                </span>
                <span class="u-fs-16px u-fw-700 u-c-melon-dark"x-text="fmt(total)">-</span>
            </div>

        </div>
    </div>

    {{-- Pembayaran --}}
    <div class="s-card">
        <div class="s-card-header">💳 Pembayaran</div>
        <div class="u-p-12px_14px u-d-flex u-fxd-column u-gap-10px">

            <div>
                <label class="field-label">Status Pembayaran</label>
                <select name="payment_status" x-model="status" class="field-select" required>
                    <option value="paid">Lunas (langsung bayar)</option>
                    <option value="deferred">Ditunda (kontrak)</option>
                    <option value="partial">Sebagian</option>
                </select>
            </div>

            <div x-show="status === 'partial'" x-cloak>
                <label class="field-label">Nominal Dibayar (Rp)</label>
                <input type="number" name="paid_amount"
                    value="{{ isset($distribution) ? $distribution->paid_amount : old('paid_amount', 0) }}"
                    min="0" class="field-input">
            </div>

            <div>
                <label class="field-label">Catatan</label>
                <input type="text" name="notes"
                    value="{{ isset($distribution) ? $distribution->notes : old('notes') }}"
                    class="field-input" placeholder="Opsional">
            </div>

        </div>
    </div>

    <div class="u-d-flex u-gap-10px">
        <button type="submit" class="btn-primary">
            {{ isset($distribution) ? '💾 Update' : '✅ Simpan' }}
        </button>
        <a href="{{ route('distributions.index', ['period_id' => isset($distribution) ? $distribution->period_id : $period->id]) }}" class="btn-secondary">Batal</a>
    </div>

</form>

@endsection