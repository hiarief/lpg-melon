@extends('layouts.app')
@section('title','Ganti Password')

@section('content')

<div class="page-title mb-10">🔒 Ganti Password</div>

<div class="s-card u-maxw-400px">
    <form method="POST" action="{{ route('password.change') }}">
        @csrf

        <div class="u-d-flex u-fxd-column u-gap-12px u-p-14px">

            <div>
                <label class="field-label">Password Saat Ini</label>
                <input type="password" name="current_password" class="field-input @error('current_password') is-error @enderror" required>
                @error('current_password')
                <div class="u-fs-11px u-c-danger u-mt-4px">{{ $message }}</div>
                @enderror
            </div>

            <div>
                <label class="field-label">Password Baru</label>
                <input type="password" name="new_password" class="field-input" placeholder="Minimal 6 karakter" required>
            </div>

            <div>
                <label class="field-label">Konfirmasi Password Baru</label>
                <input type="password" name="new_password_confirmation" class="field-input" required>
            </div>

            <div class="u-pt-4px">
                <button type="submit" class="btn-primary u-w-100pc u-p-10px u-fs-13px">
                    Simpan Password Baru
                </button>
            </div>

        </div>
    </form>
</div>
@endsection
