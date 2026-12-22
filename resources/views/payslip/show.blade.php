@extends('layouts.app')
@section('title','Slip Gaji — '.$courier->name.' — '.$period->label)
@section('content')
<div class="payslip-page">
    <a href="{{ route('payslip.index', ['period_id' => $period->id]) }}" class="back-link-dox">← Slip Gaji</a>

    <div class="page-header-row">
        <form method="GET" action="{{ route('payslip.show', $courier) }}">
            <select name="period_id" onchange="this.form.submit()" class="field-select field-select-inline">
                @foreach($periods as $p)
                    <option value="{{ $p->id }}" {{ $p->id == $period->id ? 'selected' : '' }}>{{ $p->label }}</option>
                @endforeach
            </select>
        </form>
    </div>

    @include('payslip._slip')
</div>
@endsection
