@extends('layouts.app')
@section('title', 'Pelanggan')
@section('content')

<div class="page-header-row">
    <h1 class="page-title">👥 Pelanggan</h1>
    <a href="{{ route('master.index') }}" class="btn-secondary btn-sm">⚙️ Data Master</a>
</div>

<div class="rk-sum">
    <div class="rk-box"><small>Total utang pelanggan (semua bulan)</small><b class="{{ $debts->sum() > 0 ? 'rk-red' : 'rk-green' }}">Rp {{ number_format($debts->sum(), 0, ',', '.') }}</b></div>
    <div class="rk-box"><small>Pelanggan yang masih berutang</small><b>{{ $debts->count() }}</b></div>
</div>

<div x-data="{ q: '' }">
    <input type="search" class="field-input u-mb-10px" placeholder="Cari nama pelanggan…" aria-label="Cari nama pelanggan" x-model="q">

    <div class="rk-card">
        <div class="rk-scroll">
            <table class="rk-table">
                <thead><tr><th>Nama</th><th>Utang</th><th>Total tabung</th><th>Terakhir beli</th></tr></thead>
                <tbody>
                    @foreach ($customers as $c)
                        <tr data-name="{{ mb_strtolower($c->name) }}" x-show="$el.dataset.name.includes(q.trim().toLowerCase())">
                            <td>
                                <a href="{{ route('customers.show', $c) }}" class="section-link">{{ $c->name }}</a>
                                @unless ($c->is_active)<small>(nonaktif)</small>@endunless
                            </td>
                            <td class="{{ $debts->has($c->id) ? 'rk-red' : '' }}">{{ $debts->has($c->id) ? 'Rp '.number_format($debts[$c->id], 0, ',', '.') : '-' }}</td>
                            <td>{{ number_format($c->total_qty ?? 0, 0, ',', '.') }}</td>
                            <td>{{ $c->last_date ? \Carbon\Carbon::parse($c->last_date)->format('d/m/Y') : 'Belum pernah' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="rk-note">
            Tabung bocor, pemakaian rumah, dan piutang Sukmedi s/d Agustus 2026 (dipotong dari kontraknya) tidak dihitung sebagai utang.
        </div>
    </div>
</div>
@endsection
