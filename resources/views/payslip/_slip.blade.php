<div class="slip">

    {{-- ── HEADER ──────────────────────────────────────────────────── --}}
    <div class="slip-head">
        <div class="row-between">
            <div>
                <div class="slip-title">⛽ REKAP GAS LPG 3KG</div>
                <div class="slip-muted">Slip Gaji Kurir — {{ $period->label }}</div>
            </div>
            <div class="text-right">
                <div class="slip-muted">Diterbitkan</div>
                <div>{{ now()->format('d/m/Y') }}</div>
            </div>
        </div>
        <div class="slip-who">
            <div><small>Nama</small>{{ $courier->name }}</div>
            <div><small>Jabatan</small>Kurir Distribusi Gas</div>
            <div><small>Periode</small>{{ $period->label }}</div>
        </div>
    </div>

    {{-- ── SECTION: PENDAPATAN KOTOR ───────────────────────────────── --}}
    <div class="slip-band">PENDAPATAN KOTOR (Sebelum Potongan)</div>

    <div class="scroll-x">
        <table class="slip-table">
            <thead>
                <tr>
                    <th>Komponen</th>
                    <th>Satuan / Volume</th>
                    <th>Rate / Unit</th>
                    <th class="r">Jumlah (Rp)</th>
                </tr>
            </thead>
            <tbody>
                {{-- Upah distribusi tabung --}}
                <tr>
                    <td>Upah Distribusi Tabung</td>
                    <td>{{ number_format($totalTabung, 0, ',', '.') }} Tabung</td>
                    <td>Rp {{ number_format($courier->wage_per_unit, 0, ',', '.') }}/tabung</td>
                    <td class="r">{{ number_format($upahTabung, 0, ',', '.') }}</td>
                </tr>
                {{-- Tunjangan transportasi --}}
                <tr>
                    <td>Tunjangan Transportasi</td>
                    <td>{{ $hariDistribusi }} Hari</td>
                    <td>Rp {{ number_format(10000, 0, ',', '.') }}/hari</td>
                    <td class="r">{{ number_format($tunjanganTransportasi, 0, ',', '.') }}</td>
                </tr>
                {{-- Tunjangan perawatan kendaraan (hanya jika ada) --}}
                @if($tunjanganKendaraan > 0)
                <tr>
                    <td>Tunjangan Perawatan Kendaraan</td>
                    <td>1</td>
                    <td>{{ number_format($tunjanganKendaraan, 0, ',', '.') }}</td>
                    <td class="r">{{ number_format($tunjanganKendaraan, 0, ',', '.') }}</td>
                </tr>
                @endif
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">TOTAL PENDAPATAN KOTOR</td>
                    <td class="r">{{ number_format($totalPendapatanKotor, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    {{-- ── SECTION: POTONGAN ───────────────────────────────────────── --}}
    <div class="slip-band slip-band-danger">POTONGAN (Pengurang Gaji Bersih)</div>

    <div class="scroll-x">
        <table class="slip-table">
            <thead>
                <tr>
                    <th>Komponen Potongan</th>
                    <th>Keterangan</th>
                    <th class="r">Jumlah (Rp)</th>
                </tr>
            </thead>
            <tbody>
                {{-- Potongan bensin --}}
                <tr>
                    <td>Reimbursement Bensin (Terpakai)</td>
                    <td class="slip-note">
                        Jatah Rp{{ number_format($jatahBensin, 0, ',', '.') }} | Terpakai Rp{{ number_format($bensinTerpakai, 0, ',', '.') }}<br>
                        @if($potonganBensin > 0)
                            Selisih dipotong
                        @else
                            <span class="text-green">Dalam batas jatah ✓</span>
                        @endif
                    </td>
                    <td class="r {{ $potonganBensin > 0 ? 'rk-red' : 'rk-green' }}">
                        {{ $potonganBensin > 0 ? number_format($potonganBensin, 0, ',', '.') : '0' }}
                    </td>
                </tr>
                {{-- Potongan makan & rokok --}}
                <tr>
                    <td>Makan &amp; Rokok (Terpakai)</td>
                    <td class="slip-note">
                        Reimbursement digunakan
                        @if($rokokTotal > 0 || $makanTotal > 0)
                            (Rokok: Rp{{ number_format($rokokTotal, 0, ',', '.') }} | Makan: Rp{{ number_format($makanTotal, 0, ',', '.') }})
                        @endif
                        <br>Dipotong dari gaji
                    </td>
                    <td class="r {{ $potonganMakanRokok > 0 ? 'rk-red' : 'text-muted' }}">
                        {{ number_format($potonganMakanRokok, 0, ',', '.') }}
                    </td>
                </tr>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2">TOTAL POTONGAN</td>
                    <td class="r">{{ number_format($totalPotongan, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    {{-- ── GAJI BERSIH ─────────────────────────────────────────────── --}}
    <div class="slip-net {{ $gajiBersih >= 0 ? '' : 'is-negative' }}">
        <div>
            <div class="item-title">{{ $gajiBersih >= 0 ? '✓' : '✗' }} GAJI BERSIH DITERIMA</div>
            <div class="slip-muted">Sudah dikurangi semua potongan dari pendapatan kotor</div>
        </div>
        <strong>{{ number_format($gajiBersih, 0, ',', '.') }}</strong>
    </div>

    {{-- ── RINGKASAN ───────────────────────────────────────────────── --}}
    <div class="slip-section">
        <h3>RINGKASAN</h3>
        <div class="slip-line"><span>🚛 Total Tabung Terkirim</span><b>{{ number_format($totalTabung, 0, ',', '.') }} tabung</b></div>
        <div class="slip-line"><span>📅 Hari Distribusi Aktif</span><b>{{ $hariDistribusi }} hari</b></div>
        <div class="slip-line text-blue-dark"><span>💰 Pendapatan Kotor</span><b>{{ number_format($totalPendapatanKotor, 0, ',', '.') }}</b></div>
        <div class="slip-line rk-red"><span>✂️ Total Potongan</span><b>({{ number_format($totalPotongan, 0, ',', '.') }})</b></div>
        <div class="slip-line bold {{ $gajiBersih >= 0 ? 'rk-green' : 'rk-red' }}"><span>💵 Gaji Bersih Diterima</span><b>{{ number_format($gajiBersih, 0, ',', '.') }}</b></div>
    </div>

    {{-- ── DETAIL DISTRIBUSI PER HARI ──────────────────────────────── --}}
    @if($distByDay->count() > 0)
    <div class="slip-section">
        <h3>RINCIAN DISTRIBUSI HARIAN</h3>
        <div class="slip-days">
            @foreach($distByDay as $tgl => $qty)
            <div class="slip-day">
                {{ \Carbon\Carbon::parse($tgl)->format('d/m') }}
                <b>{{ number_format($qty, 0, ',', '.') }} tab</b>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- ── FOOTER ──────────────────────────────────────────────────── --}}
    <div class="slip-foot">
        Dokumen ini diterbitkan secara otomatis oleh Sistem Rekap Gas LPG 3KG.
        Pertanyaan hubungi Admin.
    </div>

</div>
