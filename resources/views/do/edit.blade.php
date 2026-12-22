@extends('layouts.app')
@section('title','Edit DO')
@section('content')

    <a href="{{ route('do.index', ['period_id' => $do->period_id]) }}" class="back-link-dox">
        ← DO Agen
    </a>
    <div class="title-row-dox">
        <span class="page-title-dox">✏️ Edit DO — {{ $do->outlet->name }} {{ $do->do_date->format('d/m/Y') }}</span>
    </div>

<form method="POST" action="{{ route('do.update', $do) }}" class="form-card">
    @csrf @method('PUT')

    <div class="form-card-header">📦 Detail DO</div>
    <div class="form-card-body stack">

        <div>
            <label class="field-label-dox">Pangkalan</label>
            <select name="outlet_id" class="field-select-dox" required>
                @foreach($outlets as $o)
                <option value="{{ $o->id }}" {{ $do->outlet_id == $o->id ? 'selected' : '' }}>{{ $o->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="field-label-dox">Tanggal DO</label>
            <input type="date" name="do_date" value="{{ $do->do_date->format('Y-m-d') }}"
                @unless(str_contains($do->notes ?? '', 'Carry-over')) min="{{ $do->period->firstDate() }}" max="{{ $do->period->lastDate() }}" @endunless
                class="field-input-dox" required>
        </div>

        <div>
            <label class="field-label-dox">Jumlah (tabung)</label>
            <input type="number" name="qty" value="{{ $do->qty }}" min="1" class="field-input-dox" required>
        </div>
        <div>
            <label class="field-label-dox">Harga/Tabung (Rp)</label>
            <input type="number" name="price_per_unit" value="{{ $do->price_per_unit }}" class="field-input-dox" required>
        </div>

        <div>
            <label class="field-label-dox">Catatan</label>
            <input type="text" name="notes" value="{{ $do->notes }}" class="field-input-dox" placeholder="Opsional">
        </div>


        <div class="notice notice-warning">
        ⚠️ Status pembayaran: <strong>{{ ucfirst($do->payment_status) }}</strong> —
        Terbayar Rp {{ number_format($do->paid_amount, 0, ',', '.') }} dari Rp {{ number_format($do->qty * $do->price_per_unit, 0, ',', '.') }}
        </div>
    </div>

    <div class="form-card-footer">
        <button type="submit" class="btn-dox-primary">💾 Update DO</button>
        <a href="{{ route('do.index', ['period_id' => $do->period_id]) }}" class="btn-dox-secondary">Batal</a>
    </div>
</form>

@endsection
