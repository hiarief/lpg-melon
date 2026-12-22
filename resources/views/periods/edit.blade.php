@extends('layouts.app')
@section('title','Edit Periode — ' . $period->label)
@section('content')

<div class="u-mt-4px u-mb-12px">
    <a href="{{ route('periods.show', $period) }}" class="back-link-dox">← Kembali ke {{ $period->label }}</a>
    <div class="page-title">✏️ Edit Periode — {{ $period->label }}</div>
</div>

<div class="s-card u-p-12px_14px u-mb-12px u-bg-warn-soft u-bdc-warn-line">
    <span class="u-fs-12px u-c-orange-ink u-lh-1p5">
        ⚠️ Bulan dan tahun tidak bisa diubah karena sudah ada data yang terkait.
        Periode hanya bisa diedit selama masih <strong>berstatus Buka</strong>.
    </span>
</div>

@include('periods._form')

@endsection
