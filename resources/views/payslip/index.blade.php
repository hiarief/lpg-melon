@extends('layouts.app')
@section('title','Slip Gaji Kurir')
@section('content')

    <div class="page-header-row">
        <h1 class="page-title">🧾 Slip Gaji Kurir</h1>
        <form method="GET" action="{{ route('payslip.index') }}">
            <select name="period_id" onchange="this.form.submit()" class="field-select field-select-inline">
                @foreach($periods as $p)
                    <option value="{{ $p->id }}" {{ $p->id == $period->id ? 'selected' : '' }}>{{ $p->label }}</option>
                @endforeach
            </select>
        </form>
    </div>

    <div class="courier-grid">
        @forelse($couriers as $c)
        <div class="card courier-card">
            <div class="courier-id">
                <div class="courier-avatar">{{ strtoupper(substr($c->name, 0, 1)) }}</div>
                <div>
                    <div class="item-title">{{ $c->name }}</div>
                    <div class="item-meta">Kurir — Rp {{ number_format($c->wage_per_unit, 0, ',', '.') }}/tabung</div>
                </div>
            </div>
            <div class="button-row">
                <a href="{{ route('payslip.show', [$c, 'period_id' => $period->id]) }}" class="btn-primary">📄 Lihat Slip</a>
            </div>
        </div>
        @empty
        <div class="card empty-box">Belum ada kurir aktif.</div>
        @endforelse
    </div>
@endsection
