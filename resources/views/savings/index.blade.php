@extends('layouts.app')
@section('title','Tabungan / Surplus Rek Utama')
@section('content')

<div x-data="{ showForm: false }">

    {{-- Header --}}
    <div class="page-header-row">
        <div class="page-header-left">
            <span class="page-title">💰 Tabungan / Surplus</span>
            <form method="GET" action="{{ route('savings.index') }}">
                <select name="period_id" onchange="this.form.submit()" class="field-select field-select-inline">
                    @foreach($periods as $p)
                        <option value="{{ $p->id }}" {{ $p->id == $period->id ? 'selected' : '' }}>{{ $p->label }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        @if($period->status === 'open')
            <button @click="showForm = !showForm" class="btn-primary btn-sm">+ Input Manual</button>
        @endif
        <form method="GET" action="{{ route('savings.export-year') }}" class="u-d-inline-flex u-ai-center u-gap-6px">
            <select name="year" class="field-select field-select-inline">
                @for($y = date('Y'); $y >= 2020; $y--)
                    <option value="{{ $y }}" {{ $y == date('Y') ? 'selected' : '' }}>{{ $y }}</option>
                @endfor
            </select>
            <button type="submit" class="btn-primary btn-sm">📥 Export Excel</button>
        </form>
    </div>

    {{-- Summary --}}
    <div class="u-d-grid u-gtc-1fr_1fr u-gap-8px u-mb-10px">
        <div class="card u-p-10px_12px u-bdl-3px_solid_faint">
            <div class="u-fs-10px u-c-text3">Saldo Awal (Cutoff Lalu)</div>
            <div class="u-fs-16px u-fw-600 u-c-text1">Rp {{ number_format($period->opening_surplus, 0, ',', '.') }}</div>
            <div class="u-fs-10px u-c-text3">surplus dari bulan lalu</div>
        </div>
        <div class="card u-p-10px_12px u-bdl-3px_solid_melon">
            <div class="u-fs-10px u-c-text3">Masuk Bulan Ini</div>
            <div class="u-fs-16px u-fw-600 u-c-melon-dark">+ Rp {{ number_format($totalIn, 0, ',', '.') }}</div>
            <div class="u-fs-10px u-c-text3">surplus transfer + manual</div>
        </div>
        <div class="card u-p-10px_12px u-bdl-3px_solid_danger">
            <div class="u-fs-10px u-c-text3">Keluar Bulan Ini</div>
            <div class="u-fs-16px u-fw-600 u-c-danger">− Rp {{ number_format($totalOut, 0, ',', '.') }}</div>
            <div class="u-fs-10px u-c-text3">diambil / dipakai</div>
        </div>
        <div class="card u-p-10px_12px u-bdl-3px_solid_warn">
            <div class="u-fs-10px u-c-text3">Saldo Tabungan Sekarang</div>
            <div class="u-fs-18px u-fw-600 {{ $balance >= 0 ? 'u-c-orange-ink' : 'u-c-danger' }}">Rp {{ number_format($balance, 0, ',', '.') }}</div>
            <div class="u-fs-10px u-c-text3">{{ number_format($period->opening_surplus, 0, ',', '.') }} + {{ number_format($totalIn, 0, ',', '.') }} − {{ number_format($totalOut, 0, ',', '.') }}</div>
        </div>
    </div>

    {{-- Input manual --}}
    @if($period->status === 'open')
    <div x-show="showForm" x-cloak x-transition class="u-mb-10px">
        <div class="s-card">
            <div class="s-card-header">+ Input Manual Tabungan</div>
            <div class="u-p-12px_14px">
                <form method="POST" action="{{ route('savings.store') }}"
                      class="u-d-flex u-fxd-column u-gap-10px">
                    @csrf
                    <input type="hidden" name="period_id" value="{{ $period->id }}">
                    <div class="u-d-grid u-gtc-1fr_1fr u-gap-10px">
                        <div>
                            <label class="field-label">Tanggal</label>
                            <input type="date" name="entry_date" value="{{ $period->defaultDate() }}" min="{{ $period->firstDate() }}" max="{{ $period->lastDate() }}" class="field-input" required>
                        </div>
                        <div>
                            <label class="field-label">Jenis</label>
                            <select name="type" class="field-select" required>
                                <option value="in">Masuk (Surplus / Tambah)</option>
                                <option value="out">Keluar (Diambil / Dipakai)</option>
                            </select>
                        </div>
                        <div>
                            <label class="field-label">Nominal (Rp)</label>
                            <input type="number" name="amount" min="1" max="100000000" class="field-input" required>
                        </div>
                        <div>
                            <label class="field-label">Keterangan</label>
                            <input type="text" name="description" class="field-input" placeholder="Opsional">
                        </div>
                    </div>
                    <div>
                        <button type="submit" class="btn-primary">✅ Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    {{-- Riwayat --}}
    <div class="s-card">
        <div class="s-card-header">📋 Riwayat Tabungan — {{ $period->label }}</div>
        <div class="scroll-x">
            <table class="mob-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Keterangan</th>
                        <th class="r">Masuk</th>
                        <th class="r">Keluar</th>
                        <th class="r">Saldo</th>
                        @if($period->status === 'open') <th>Aksi</th> @endif
                    </tr>
                </thead>
                <tbody>
                    @if($period->opening_surplus > 0)
                    <tr class="u-bg-surface2">
                        <td class="u-c-text3">—</td>
                        <td class="u-c-text3 u-font-style-italic">Saldo awal (dari bulan lalu)</td>
                        <td class="r bold">Rp {{ number_format($period->opening_surplus, 0, ',', '.') }}</td>
                        <td class="r u-c-text3">—</td>
                        <td class="r bold u-c-orange-ink">Rp {{ number_format($period->opening_surplus, 0, ',', '.') }}</td>
                        @if($period->status === 'open') <td></td> @endif
                    </tr>
                    @endif

                    @forelse($rows as $r)
                    @php $s = $r['saving']; @endphp
                    <tr class="{{ $s->type === 'out' ? 'u-bg-subtle' : '' }} {{ ($prevDay ?? null) !== ($prevDay = $s->entry_date->format('Y-m-d')) ? 'day-start' : '' }}">
                        <td class="u-ws-nowrap">{{ $s->entry_date->format('d/m/Y') }}</td>
                        <td class="u-fs-11px u-minw-140px">
                            @foreach($s->accountTransfer?->deliveryOrders ?? [] as $do)
                                <div class="u-mb-2px">
                                    <span class="badge badge-blue u-fs-10px">{{ $do->outlet->name }}</span>
                                    <span class="u-c-text3 u-fs-10px">DO {{ $do->do_date->format('d/m') }}</span>
                                </div>
                            @endforeach
                            <div class="u-c-text3">{{ $s->description ?: '—' }}</div>
                        </td>
                        <td class="r {{ $s->type === 'in' ? 'u-c-melon-dark' : 'u-c-text3' }}">
                            {{ $s->type === 'in' ? 'Rp '.number_format($s->amount, 0, ',', '.') : '—' }}
                        </td>
                        <td class="r {{ $s->type === 'out' ? 'u-c-danger' : 'u-c-text3' }}">
                            {{ $s->type === 'out' ? 'Rp '.number_format($s->amount, 0, ',', '.') : '—' }}
                        </td>
                        <td class="r bold {{ $r['balance'] >= 0 ? 'u-c-orange-ink' : 'u-c-danger' }}">
                            Rp {{ number_format($r['balance'], 0, ',', '.') }}
                        </td>
                        @if($period->status === 'open')
                        <td>
                            @if($s->account_transfer_id)
                                <span class="u-fs-10px u-c-text3"title="Hapus lewat halaman Transfer">dari Transfer</span>
                            @else
                                <form method="POST" action="{{ route('savings.destroy', $s) }}"
                                    class="u-d-inline"onsubmit="return confirm('Hapus entri tabungan ini?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="link-btn u-c-danger">Hapus</button>
                                </form>
                            @endif
                        </td>
                        @endif
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="u-ta-center u-p-20px u-c-text3">Belum ada riwayat tabungan bulan ini.</td>
                    </tr>
                    @endforelse
                </tbody>

                @if(count($rows) > 0 || $period->opening_surplus > 0)
                <tfoot>
                    <tr class="total-row">
                        <td colspan="2" class="bold">TOTAL</td>
                        <td class="r">Rp {{ number_format($period->opening_surplus + $totalIn, 0, ',', '.') }}</td>
                        <td class="r">Rp {{ number_format($totalOut, 0, ',', '.') }}</td>
                        <td class="r">Rp {{ number_format($balance, 0, ',', '.') }}</td>
                        @if($period->status === 'open') <td></td> @endif
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </div>

</div>
@endsection
