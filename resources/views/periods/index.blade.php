@extends('layouts.app')
@section('title','Daftar Periode')
@section('content')

<div class="page-header-row">
    <span class="page-title">📅 Daftar Periode</span>
    <a href="{{ route('periods.create') }}" class="btn-primary btn-sm">+ Buat Baru</a>
</div>

<div class="s-card">
    <div class="scroll-x">
        <table class="mob-table">
            <thead>
                <tr>
                    <th>Periode</th>
                    <th>Status</th>
                    <th class="r">Stok Awal</th>
                    <th class="r">Saldo Kas</th>
                    <th class="r">Saldo Penampung</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($periods as $p)
                <tr>
                    <td class="bold">{{ $p->label }}</td>
                    <td>
                        @if($p->status === 'open')
                        <span class="badge badge-green">BUKA</span>
                        @else
                        <span class="badge u-bg-subtle u-c-text2">Tutup</span>
                        @endif
                    </td>
                    <td class="r">{{ number_format($p->opening_stock, 0, ',', '.') }} tab</td>
                    <td class="r">Rp {{ number_format($p->opening_cash, 0, ',', '.') }}</td>
                    <td class="r">Rp {{ number_format($p->opening_penampung, 0, ',', '.') }}</td>
                    <td>
                        <div class="u-d-flex u-gap-8px u-fxw-wrap u-ai-center">
                            <a href="{{ route('periods.show', $p) }}" class="link-btn">Detail</a>
                            @if($p->status === 'open')
                            <a href="{{ route('periods.edit', $p) }}" class="link-btn">Edit</a>
                            <form method="POST" action="{{ route('periods.close', $p) }}" class="u-d-inline"onsubmit="return confirm('Tutup periode {{ $p->label }}? Tidak bisa dibuka kembali.')">
                                @csrf
                                <button type="submit" class="link-btn u-c-danger">Tutup</button>
                            </form>
                            @endif
                            @php $latest = \App\Models\Period::orderByDesc('year')->orderByDesc('month')->first(); @endphp
                            @if($latest && $latest->id === $p->id)
                            <form method="POST" action="{{ route('periods.destroy', $p) }}" class="u-d-inline"onsubmit="return confirm('⚠️ HAPUS periode {{ $p->label }}?\n\nSEMUA data DO, distribusi, cashflow, transfer, dll akan ikut terhapus permanen.\n\nYakin lanjutkan?')">
                                @csrf @method('DELETE')
                                <button type="submit" class="link-btn u-c-faint">Hapus</button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="u-ta-center u-p-24px u-c-text3">
                        Belum ada periode. Buat periode pertama.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection
