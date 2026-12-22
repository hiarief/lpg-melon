@extends('layouts.app')
@section('title','Buat Periode Baru')
@section('content')

<div class="u-mt-4px u-mb-12px">
    <a href="{{ route('periods.index') }}" class="back-link-dox">← Daftar Periode</a>
    <div class="page-title">📅 Buat Periode Baru</div>
</div>

@include('periods._form')

@endsection
