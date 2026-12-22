@extends('layouts.app')
@section('title','Piutang External')
@section('content')

<div x-data="{ showForm: false }">

    {{-- Header --}}
    <div class="page-header-row">
        <div class="page-header-left">
            <span class="page-title">💼 Piutang External</span>
            <form method="GET" action="{{ route('external-debt.index') }}">
                <select name="period_id" onchange="this.form.submit()" class="field-select field-select-inline">
                    @foreach($periods as $p)
                        <option value="{{ $p->id }}" {{ $p->id == $period->id ? 'selected' : '' }}>{{ $p->label }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        @if($period->status === 'open')
            <button @click="showForm = !showForm" class="btn-primary btn-sm">+ Input Piutang</button>
        @endif
    </div>

    {{-- Summary --}}
    <div class="u-d-grid u-gtc-1fr_1fr u-gap-8px u-mb-10px">
        <div class="card u-p-10px_12px u-bdl-3px_solid_faint">
            <div class="u-fs-10px u-c-text3">Saldo Awal Bulan</div>
            <div class="u-fs-16px u-fw-600 u-c-text1">Rp {{ number_format($period->opening_external_debt, 0, ',', '.') }}</div>
        </div>
        <div class="card u-p-10px_12px u-bdl-3px_solid_melon">
            <div class="u-fs-10px u-c-text3">Modal Masuk</div>
            <div class="u-fs-16px u-fw-600 u-c-melon-dark">+ Rp {{ number_format($netIn, 0, ',', '.') }}</div>
        </div>
        <div class="card u-p-10px_12px u-bdl-3px_solid_danger">
            <div class="u-fs-10px u-c-text3">Dibayar</div>
            <div class="u-fs-16px u-fw-600 u-c-danger">− Rp {{ number_format($netOut, 0, ',', '.') }}</div>
        </div>
        <div class="card u-p-10px_12px u-bdl-3px_solid_orange">
            <div class="u-fs-10px u-c-text3">Saldo Piutang</div>
            <div class="u-fs-16px u-fw-600 u-c-orange">Rp {{ number_format($balance, 0, ',', '.') }}</div>
        </div>
    </div>

    {{-- Input form --}}
    @if($period->status === 'open')
    <div x-show="showForm" x-cloak x-transition class="u-mb-10px">
        <div class="s-card">
            <div class="s-card-header">+ Input Piutang / Modal External</div>
            <div class="u-p-12px_14px">
                <form method="POST" action="{{ route('external-debt.store') }}"
                      class="u-d-flex u-fxd-column u-gap-10px">
                    @csrf
                    <input type="hidden" name="period_id" value="{{ $period->id }}">

                    <div class="u-d-grid u-gtc-1fr_1fr u-gap-10px">
                        <div>
                            <label class="field-label">Tanggal</label>
                            <input type="date" name="entry_date" value="{{ date('Y-m-d') }}" class="field-input" required>
                        </div>
                        <div>
                            <label class="field-label">Jenis</label>
                            <select name="type" class="field-select" required>
                                <option value="in">Masuk (Terima Modal)</option>
                                <option value="out">Keluar (Bayar Balik)</option>
                            </select>
                        </div>
                        <div>
                            <label class="field-label">Nama Pemberi/Penerima</label>
                            <input type="text" name="source_name" class="field-input" required>
                        </div>
                        <div>
                            <label class="field-label">Nominal (Rp)</label>
                            <input type="number" name="amount" min="1" class="field-input" required>
                        </div>
                    </div>
                    <div>
                        <label class="field-label">Keterangan</label>
                        <input type="text" name="description" class="field-input" placeholder="Opsional">
                    </div>
                    <div>
                        <button type="submit" class="btn-primary">✅ Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    {{-- Table --}}
    <div class="s-card">
        <div class="s-card-header">📋 Riwayat Piutang External</div>
        <div class="scroll-x">
            <table class="mob-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Jenis</th>
                        <th>Pihak</th>
                        <th class="r">Nominal</th>
                        <th>Keterangan</th>
                        @if($period->status === 'open') <th>Aksi</th> @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($debts as $debt)
                    <tr>
                        <td>{{ $debt->entry_date->format('d/m/Y') }}</td>
                        <td>
                            @if($debt->type === 'in')
                                <span class="badge badge-green">↓ Masuk</span>
                            @else
                                <span class="badge badge-red">↑ Keluar</span>
                            @endif
                        </td>
                        <td class="bold">{{ $debt->source_name }}</td>
                        <td class="r bold {{ $debt->type === 'in' ? 'u-c-melon-dark' : 'u-c-danger' }}">
                            {{ $debt->type === 'in' ? '+' : '−' }} Rp {{ number_format($debt->amount, 0, ',', '.') }}
                        </td>
                        <td class="u-c-text3">{{ $debt->description ?: '—' }}</td>
                        @if($period->status === 'open')
                        <td>
                            <form method="POST" action="{{ route('external-debt.destroy', $debt) }}" class="u-d-inline"onsubmit="return confirm('Hapus?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="link-btn u-c-danger">Hapus</button>
                            </form>
                        </td>
                        @endif
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="u-ta-center u-p-20px u-c-text3">Belum ada data piutang external.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection