@extends('layouts.app')
@section('title','Master Data')

@section('content')

<div x-data="{ tab: 'outlet' }">

<div class="page-title">⚙️ Master Data</div>

{{-- ══ TAB BAR ══ --}}
<div class="tab-bar">
    <button class="tab-btn" :class="tab==='outlet'   ? 'active' : ''" @click="tab='outlet'">🏪 Pangkalan</button>
    <button class="tab-btn" :class="tab==='customer' ? 'active' : ''" @click="tab='customer'">👥 Customer</button>
    <button class="tab-btn" :class="tab==='courier'  ? 'active' : ''" @click="tab='courier'">🚴 Kurir</button>
</div>

{{-- ══════════════════════════════════════════════════════════
     TAB: PANGKALAN
══════════════════════════════════════════════════════════ --}}
<div x-show="tab === 'outlet'" x-cloak>

    {{-- Add form --}}
    <div class="add-form">
        <div class="add-form-title">+ Tambah Pangkalan</div>
        <form method="POST" action="{{ route('master.outlets.store') }}">
            @csrf
            <div class="add-grid add-grid-4 u-mb-10px">
                <div>
                    <label class="field-label">Nama Pangkalan</label>
                    <input type="text" name="name" class="field-input" required>
                </div>
                <div>
                    <label class="field-label">Tipe Kontrak</label>
                    <select name="contract_type" class="field-select" required>
                        <option value="none">Tidak Ada</option>
                        <option value="per_do">Per DO (×tarif/tabung)</option>
                        <option value="flat_monthly">Flat Bulanan</option>
                    </select>
                </div>
                <div>
                    <label class="field-label">Tarif Kontrak (Rp)</label>
                    <input type="number" name="contract_rate" value="0" min="0" class="field-input">
                    <div class="u-fs-10px u-c-text3 u-mt-3px">Per DO: tarif/tabung · Flat: total/bulan</div>
                </div>
                <div class="u-d-flex u-ai-flex-end">
                    <button type="submit" class="btn-primary u-p-8px_12px u-fs-12px">Simpan</button>
                </div>
            </div>
        </form>
    </div>

    {{-- Table --}}
    <div class="s-card">
        <div class="scroll-x">
        <table class="mob-table">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Kontrak</th>
                    <th class="r">Tarif</th>
                    <th class="u-ta-center">Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($outlets as $o)
                <tr x-data="{ editing: false }">
                    <td class="bold">{{ $o->name }}</td>
                    <td>
                        @if($o->contract_type === 'per_do')
                            <span class="badge badge-blue">Per DO</span>
                        @elseif($o->contract_type === 'flat_monthly')
                            <span class="badge u-bg-subtle u-c-violet">Flat</span>
                        @else
                            <span class="u-c-text3 u-fs-10px">-</span>
                        @endif
                    </td>
                    <td class="r">{{ $o->contract_rate > 0 ? 'Rp '.number_format($o->contract_rate, 0, ',', '.') : '-' }}</td>
                    <td class="u-ta-center">
                        <span class="badge {{ $o->is_active ? 'badge-green' : '' }} {{ !$o->is_active ? 'u-bg-surface2 u-c-text3' : '' }}">
                            {{ $o->is_active ? 'Aktif' : 'Non-aktif' }}
                        </span>
                    </td>
                    <td>
                        <button @click="editing = !editing" class="edit-link">Edit</button>
                        <div x-show="editing" x-cloak x-transition>
                            <form method="POST" action="{{ route('master.outlets.update', $o) }}" class="inline-edit">
                                @csrf @method('PUT')
                                <input type="text" name="name" value="{{ $o->name }}"
                                       class="edit-input u-w-100px">
                                <select name="contract_type" class="edit-select">
                                    <option value="none"         {{ $o->contract_type==='none'        ?'selected':'' }}>Tidak Ada</option>
                                    <option value="per_do"       {{ $o->contract_type==='per_do'      ?'selected':'' }}>Per DO</option>
                                    <option value="flat_monthly" {{ $o->contract_type==='flat_monthly'?'selected':'' }}>Flat</option>
                                </select>
                                <input type="number" name="contract_rate" value="{{ $o->contract_rate }}"
                                       class="edit-input u-w-80px">
                                <label class="edit-check-label">
                                    <input type="checkbox" name="is_active" value="1" {{ $o->is_active ? 'checked' : '' }}>
                                    Aktif
                                </label>
                                <button type="submit" class="edit-save">Simpan</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </div>
</div>

{{-- ══════════════════════════════════════════════════════════
     TAB: CUSTOMER
══════════════════════════════════════════════════════════ --}}
<div x-show="tab === 'customer'" x-cloak>

    {{-- Add form --}}
    <div class="add-form">
        <div class="add-form-title">+ Tambah Customer</div>
        <form method="POST" action="{{ route('master.customers.store') }}">
            @csrf
            <div class="add-grid add-grid-4 u-mb-10px">
                <div>
                    <label class="field-label">Nama Customer</label>
                    <input type="text" name="name" class="field-input" required>
                </div>
                <div>
                    <label class="field-label">Tipe</label>
                    <select name="type" class="field-select">
                        <option value="regular">Regular</option>
                        <option value="contract">Kontrak ★</option>
                    </select>
                </div>
                <div>
                    <label class="field-label">Link Pangkalan (jika kontrak)</label>
                    <select name="outlet_id" class="field-select">
                        <option value="">-- Tidak Ada --</option>
                        @foreach($outlets as $o)
                        <option value="{{ $o->id }}">{{ $o->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="u-d-flex u-ai-flex-end">
                    <button type="submit" class="btn-primary u-p-8px_12px u-fs-12px">Simpan</button>
                </div>
            </div>
        </form>
    </div>

    {{-- Table --}}
    <div class="s-card">
        <div class="scroll-x">
        <table class="mob-table">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th class="u-ta-center">Tipe</th>
                    <th>Pangkalan</th>
                    <th class="u-ta-center">Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($customers as $c)
                <tr x-data="{ editing: false }"
                    class="{{ $c->type === 'contract' ? 'u-bg-warn-soft' : '' }}">
                    <td class="bold">{{ $c->name }}</td>
                    <td class="u-ta-center">
                        @if($c->type === 'contract')
                            <span class="badge badge-orange">★ Kontrak</span>
                        @else
                            <span class="u-c-text3 u-fs-10px">Regular</span>
                        @endif
                    </td>
                    <td class="u-c-text3">{{ $c->outlet?->name ?? '-' }}</td>
                    <td class="u-ta-center">
                        <span class="badge {{ $c->is_active ? 'badge-green' : '' }} {{ !$c->is_active ? 'u-bg-surface2 u-c-text3' : '' }}">
                            {{ $c->is_active ? 'Aktif' : 'Non-aktif' }}
                        </span>
                    </td>
                    <td>
                        <button @click="editing = !editing" class="edit-link">Edit</button>
                        <div x-show="editing" x-cloak x-transition>
                            <form method="POST" action="{{ route('master.customers.update', $c) }}" class="inline-edit">
                                @csrf @method('PUT')
                                <input type="text" name="name" value="{{ $c->name }}"
                                       class="edit-input u-w-100px">
                                <select name="type" class="edit-select">
                                    <option value="regular"  {{ $c->type==='regular' ?'selected':'' }}>Regular</option>
                                    <option value="contract" {{ $c->type==='contract'?'selected':'' }}>Kontrak</option>
                                </select>
                                <select name="outlet_id" class="edit-select">
                                    <option value="">-</option>
                                    @foreach($outlets as $o)
                                    <option value="{{ $o->id }}" {{ $c->outlet_id==$o->id?'selected':'' }}>{{ $o->name }}</option>
                                    @endforeach
                                </select>
                                <label class="edit-check-label">
                                    <input type="checkbox" name="is_active" value="1" {{ $c->is_active ? 'checked' : '' }}>
                                    Aktif
                                </label>
                                <button type="submit" class="edit-save">Simpan</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </div>
</div>

{{-- ══════════════════════════════════════════════════════════
     TAB: KURIR
══════════════════════════════════════════════════════════ --}}
<div x-show="tab === 'courier'" x-cloak>

    {{-- Add form --}}
    <div class="add-form">
        <div class="add-form-title">+ Tambah Kurir</div>
        <form method="POST" action="{{ route('master.couriers.store') }}">
            @csrf
            <div class="add-grid add-grid-3 u-mb-10px u-maxw-480px">
                <div>
                    <label class="field-label">Nama Kurir</label>
                    <input type="text" name="name" class="field-input" required>
                </div>
                <div>
                    <label class="field-label">Upah per Tabung (Rp)</label>
                    <input type="number" name="wage_per_unit" value="500" min="0" class="field-input">
                </div>
                <div class="u-d-flex u-ai-flex-end">
                    <button type="submit" class="btn-primary u-p-8px_12px u-fs-12px">Simpan</button>
                </div>
            </div>
        </form>
    </div>

    {{-- Table --}}
    <div class="s-card u-maxw-480px">
        <div class="scroll-x">
        <table class="mob-table">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th class="r">Upah/Tabung</th>
                    <th class="u-ta-center">Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($couriers as $c)
                <tr x-data="{ editing: false }">
                    <td class="bold">{{ $c->name }}</td>
                    <td class="r">Rp {{ number_format($c->wage_per_unit, 0, ',', '.') }}</td>
                    <td class="u-ta-center">
                        <span class="badge {{ $c->is_active ? 'badge-green' : '' }} {{ !$c->is_active ? 'u-bg-surface2 u-c-text3' : '' }}">
                            {{ $c->is_active ? 'Aktif' : 'Non-aktif' }}
                        </span>
                    </td>
                    <td>
                        <button @click="editing = !editing" class="edit-link">Edit</button>
                        <div x-show="editing" x-cloak x-transition>
                            <form method="POST" action="{{ route('master.couriers.update', $c) }}" class="inline-edit">
                                @csrf @method('PUT')
                                <input type="text" name="name" value="{{ $c->name }}"
                                       class="edit-input u-w-100px">
                                <input type="number" name="wage_per_unit" value="{{ $c->wage_per_unit }}"
                                       class="edit-input u-w-70px">
                                <label class="edit-check-label">
                                    <input type="checkbox" name="is_active" value="1" {{ $c->is_active ? 'checked' : '' }}>
                                    Aktif
                                </label>
                                <button type="submit" class="edit-save">Simpan</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    </div>
</div>

</div>{{-- end x-data --}}
@endsection