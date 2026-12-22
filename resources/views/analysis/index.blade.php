@extends('layouts.app')
@section('title','Analisa Bisnis')
@section('content')
<div x-data="analysisApp({{ $period->id }})">

    {{-- ── HEADER ─────────────────────────────────────────────────────── --}}
    <div class="page-header-row">
        <div>
            <h1 class="page-title">🔬 Analisa Bisnis</h1>
            <p class="page-sub">Deep analysis &amp; actionable insights dari data operasional</p>
        </div>
        <div class="header-acts">
            <form method="GET" action="{{ route('analysis.index') }}">
                <select name="period_id" onchange="this.form.submit()" class="field-select field-select-inline">
                    @foreach($periods as $p)
                    <option value="{{ $p->id }}" {{ $p->id == $period->id ? 'selected' : '' }}>{{ $p->label }}</option>
                    @endforeach
                </select>
            </form>
            <button type="button" @click="loadAnalysis(true)" :disabled="loading" class="btn-primary btn-sm">
                <span x-text="loading ? '⏳ Menganalisa...' : '🤖 Generate AI Analysis'">🤖 Generate AI Analysis</span>
            </button>
        </div>
    </div>

    {{-- ── METRICS SNAPSHOT (selalu tampil dari PHP) ──────────────────── --}}
    <div class="kpi-grid">
        @php
        $m = $metrics;
        $snapCards = [
            ['Gross Margin', 'Rp '.number_format($m['gross_margin'], 0, ',', '.'), $m['margin_pct'].'% dari bruto', $m['gross_margin']>=0?'rk-green':'rk-red'],
            ['Kas Riil Diterima', 'Rp '.number_format($m['total_kas_riil'], 0, ',', '.'), 'dari bruto Rp '.number_format($m['total_bruto'], 0, ',', '.'), 'text-blue'],
            ['Net Cashflow', 'Rp '.number_format($m['net_cashflow'], 0, ',', '.'), 'saldo kas akhir', $m['net_cashflow']>=0?'rk-green':'rk-red'],
            ['Piutang Customer', 'Rp '.number_format($m['piutang_customer'], 0, ',', '.'), 'belum dibayar', $m['piutang_customer']>0?'text-orange':'rk-green'],
        ];
        @endphp
        @foreach($snapCards as [$label, $value, $sub, $tone])
        <div class="kpi-card">
            <div class="kpi-label">{{ $label }}</div>
            <div class="kpi-value {{ $tone }}">{{ $value }}</div>
            <div class="kpi-sub">{{ $sub }}</div>
        </div>
        @endforeach
    </div>

    {{-- ── QUICK STATS ─────────────────────────────────────────────────── --}}
    <div class="auto-grid">
        @php
        $stats = [
            ['Hari Aktif', $m['hari_distribusi'].'/'.$m['hari_dalam_bulan']],
            ['Tabung/Hari', $m['tabung_per_hari']],
            ['Harga Jual Rata', 'Rp '.number_format($m['harga_jual_rata'], 0, ',', '.')],
            ['Margin/Tab', 'Rp '.number_format($m['margin_per_tabung'], 0, ',', '.')],
            ['Efisiensi DO', $m['do_efficiency_pct'].'%'],
            ['Stok Sisa', $m['stok_sisa'].' tab'],
        ];
        @endphp
        @foreach($stats as [$label, $value])
        <div class="stat-tile">
            <div class="kpi-label">{{ $label }}</div>
            <div class="kpi-value">{{ $value }}</div>
        </div>
        @endforeach
    </div>

    {{-- ── AI ANALYSIS AREA ───────────────────────────────────────────── --}}
    <div x-show="!loaded && !loading" class="hero">
        <div class="hero-icon">🤖</div>
        <h2>AI Business Analyst</h2>
        <p>
            Klik tombol di bawah untuk generate analisa mendalam dari data {{ $period->label }}.
            AI akan menganalisa pemborosan, potensi surplus, dan strategi terbaik.
        </p>
        <button type="button" @click="loadAnalysis(false)" class="btn-secondary">🚀 Mulai Analisa Sekarang</button>
    </div>

    <div x-show="error" x-cloak class="notice notice-danger mb-10">
        ❌ <span x-text="error"></span>
        <button type="button" @click="loadAnalysis(true)" class="link-btn">Coba lagi</button>
    </div>

    {{-- Loading state --}}
    <div x-show="loading" x-cloak class="card panel stack mb-10">
        <div class="skeleton"></div>
        <div class="skeleton"></div>
        <div class="skeleton skeleton-lg"></div>
        <p class="item-meta text-center">⏳ AI sedang menganalisa {{ $period->label }}... biasanya 5-10 detik</p>
    </div>

    {{-- ── HASIL ANALISA ──────────────────────────────────────────────── --}}
    <div x-show="loaded" x-cloak>

        {{-- Skor Kesehatan --}}
        <div class="card panel score mb-10">
            <div class="score-ring">
                <svg width="120" height="120">
                    <circle cx="60" cy="60" r="52" fill="none" stroke="var(--border)" stroke-width="10" />
                    <circle cx="60" cy="60" r="52" fill="none" :stroke="scoreColor(analysis.skor_kesehatan?.warna)" stroke-width="10" stroke-linecap="round" stroke-dasharray="326.7" :stroke-dashoffset="326.7 - (326.7 * (analysis.skor_kesehatan?.nilai || 0) / 100)" />
                </svg>
                <div class="score-num">
                    <span x-text="analysis.skor_kesehatan?.nilai || 0"></span>
                    <span class="item-meta">/ 100</span>
                </div>
            </div>
            <div class="item-title" x-text="analysis.skor_kesehatan?.label"></div>
            <div class="item-meta" x-text="analysis.skor_kesehatan?.ringkasan"></div>
        </div>

        {{-- KPI --}}
        <div class="s-card">
            <div class="s-card-header">📊 KPI Utama</div>
            <div class="panel stack">
                <template x-for="kpi in analysis.kpi_utama" :key="kpi.nama">
                    <div class="row-between">
                        <div>
                            <span class="item-text" x-text="kpi.nama"></span>
                            <span class="badge" :class="statusTone(kpi.status)" x-text="kpi.catatan"></span>
                        </div>
                        <div class="text-right">
                            <div class="item-title" x-text="kpi.nilai"></div>
                            <div class="item-meta" x-text="'Target: '+kpi.target"></div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        {{-- TABS --}}
        <div class="tab-bar">
            @foreach([
                'masalah' => '⚠️ Masalah Utama',
                'pemborosan' => '🔥 Pemborosan',
                'surplus' => '📈 Naikkan Surplus',
                'revenue' => '💰 Naikkan Revenue',
                'cost' => '✂️ Kurangi Cost',
                'struktur' => '🏗 Struktur',
                'prediksi' => '🔮 Prediksi',
            ] as $id => $label)
            <button type="button" class="tab-btn" @click="activeTab = '{{ $id }}'" :class="{ active: activeTab === '{{ $id }}' }">{{ $label }}</button>
            @endforeach
        </div>

        <div class="card panel">

            {{-- TAB: MASALAH UTAMA --}}
            <div x-show="activeTab === 'masalah'" class="stack">
                <template x-if="!analysis.masalah_utama?.length">
                    <p class="item-meta">Tidak ada masalah kritis terdeteksi.</p>
                </template>
                <template x-for="m in analysis.masalah_utama" :key="m.prioritas">
                    <div class="item-box">
                        <div class="item-head">
                            <span class="item-title" x-text="'#'+m.prioritas+' '+m.judul"></span>
                            <span class="badge" :class="statusTone(m.urgensi)" x-text="m.urgensi?.toUpperCase()"></span>
                        </div>
                        <div class="item-text" x-text="m.akar_masalah"></div>
                        <div class="item-meta" x-text="'💸 Dampak: '+m.dampak"></div>
                    </div>
                </template>
            </div>

            {{-- TAB: PEMBOROSAN --}}
            <div x-show="activeTab === 'pemborosan'" x-cloak class="stack">
                <template x-if="!analysis.pemborosan?.length">
                    <p class="item-meta">Tidak ada pemborosan signifikan terdeteksi.</p>
                </template>
                <template x-for="p in analysis.pemborosan" :key="p.kategori">
                    <div class="item-box">
                        <div class="item-head">
                            <div>
                                <div class="item-title" x-text="p.kategori"></div>
                                <div class="item-meta" x-text="p.persen_dari_revenue+' dari revenue'"></div>
                            </div>
                            <span class="badge badge-red" x-text="p.selisih+' boros'"></span>
                        </div>
                        <div class="chip-row">
                            <span>Aktual: <b class="rk-red" x-text="p.nilai_aktual"></b></span>
                            <span>Ideal: <b class="rk-green" x-text="p.nilai_ideal"></b></span>
                        </div>
                        <div class="notice notice-warning" x-text="'💡 '+p.rekomendasi"></div>
                    </div>
                </template>
            </div>

            {{-- TAB: NAIKKAN SURPLUS --}}
            <div x-show="activeTab === 'surplus'" x-cloak class="stack">
                <template x-for="s in analysis.cara_naikkan_surplus" :key="s.strategi">
                    <div class="item-box">
                        <div class="item-head">
                            <span class="item-title" x-text="s.strategi"></span>
                            <span class="badge badge-green" x-text="s.potensi_tambahan"></span>
                        </div>
                        <div class="item-text" x-text="s.cara"></div>
                        <div class="chip-row">
                            <span class="badge" x-text="'⏱ '+s.timeframe"></span>
                            <span class="badge" :class="statusTone(s.kesulitan)" x-text="s.kesulitan"></span>
                        </div>
                    </div>
                </template>
            </div>

            {{-- TAB: NAIKKAN REVENUE --}}
            <div x-show="activeTab === 'revenue'" x-cloak class="stack">
                <template x-for="r in analysis.cara_naikkan_revenue" :key="r.aksi">
                    <div class="item-box">
                        <div class="item-head">
                            <span class="item-title" x-text="r.aksi"></span>
                            <span class="badge badge-blue" x-text="r.potensi"></span>
                        </div>
                        <div class="item-text" x-text="r.detail"></div>
                        <div class="item-meta" x-text="'📋 Syarat: '+r.syarat"></div>
                    </div>
                </template>
            </div>

            {{-- TAB: KURANGI COST --}}
            <div x-show="activeTab === 'cost'" x-cloak class="stack">
                <template x-for="c in analysis.cost_yang_bisa_dikurangi" :key="c.pos">
                    <div class="item-box">
                        <div class="item-head">
                            <span class="item-title" x-text="c.pos"></span>
                            <span class="badge badge-green" x-text="'Hemat '+c.potensi_hemat"></span>
                        </div>
                        <div class="chip-row">
                            <span>Sekarang: <b class="rk-red" x-text="c.nilai_sekarang"></b></span>
                            <span>Target: <b class="rk-green" x-text="c.target_ideal"></b></span>
                        </div>
                        <div class="item-text" x-text="c.cara"></div>
                    </div>
                </template>
            </div>

            {{-- TAB: STRUKTUR --}}
            <div x-show="activeTab === 'struktur'" x-cloak class="stack">
                <div x-show="analysis.struktur_penting">
                    <div class="auto-grid">
                        @foreach(['cash_flow_health' => '💵 Cash Flow', 'piutang_risk' => '📋 Risiko Piutang', 'do_risk' => '📦 Risiko DO'] as $key => $label)
                        <div class="stat-tile" :class="statusTone(analysis.struktur_penting?.{{ $key }})">
                            <div class="kpi-label">{{ $label }}</div>
                            <div class="kpi-value" x-text="analysis.struktur_penting?.{{ $key }}"></div>
                        </div>
                        @endforeach
                    </div>
                    <div class="item-text" x-text="analysis.struktur_penting?.analisa"></div>
                </div>

                {{-- Strategi Paling Efektif --}}
                <div x-show="analysis.strategi_paling_efektif?.judul !== '-'" class="item-box">
                    <div class="item-head">
                        <span class="item-title" x-text="'🎯 '+analysis.strategi_paling_efektif?.judul"></span>
                        <span class="badge badge-green" x-text="analysis.strategi_paling_efektif?.estimasi_dampak"></span>
                    </div>
                    <p class="item-text" x-text="analysis.strategi_paling_efektif?.kenapa_ini"></p>
                    <div class="item-meta">Langkah Eksekusi</div>
                    <template x-for="(step, i) in analysis.strategi_paling_efektif?.langkah || []" :key="i">
                        <div class="item-text" x-text="(i+1)+'. '+step"></div>
                    </template>
                </div>
            </div>

            {{-- TAB: PREDIKSI --}}
            <div x-show="activeTab === 'prediksi'" x-cloak>
                <div x-show="analysis.prediksi_bulan_depan" class="stack">
                    <div class="auto-grid">
                        <div class="stat-tile tone-info">
                            <div class="kpi-label">Proyeksi Revenue</div>
                            <div class="kpi-value" x-text="analysis.prediksi_bulan_depan?.proyeksi_revenue"></div>
                        </div>
                        <div class="stat-tile tone-ok">
                            <div class="kpi-label">Proyeksi Surplus</div>
                            <div class="kpi-value" x-text="analysis.prediksi_bulan_depan?.proyeksi_surplus"></div>
                        </div>
                    </div>
                    <div class="item-box">
                        <div class="item-meta">Asumsi</div>
                        <p class="item-text" x-text="analysis.prediksi_bulan_depan?.asumsi"></p>
                    </div>
                    <div class="notice notice-danger">
                        <b>⚠️ Risiko yang Perlu Diwaspadai</b>
                        <p x-text="analysis.prediksi_bulan_depan?.risiko"></p>
                    </div>
                </div>
            </div>

        </div>
    </div>

</div>

@push('scripts')
<script>
    function analysisApp(periodId) {
        return {
            loading: false
            , loaded: false
            , error: null
            , analysis: {}
            , activeTab: 'masalah'
            , periodId: periodId,

            init() {
                this.loadAnalysis(false, true);
            },

            async loadAnalysis(forceRefresh = false, silent = false) {
                if (this.loading) return;
                this.loading = true;
                this.error = null;
                if (!silent) this.loaded = false;

                try {
                    const url = `{{ route('analysis.analyze') }}?period_id=${this.periodId}${forceRefresh ? '&refresh=1' : ''}`;
                    const res = await fetch(url, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    if (!res.ok) throw new Error('Server error: ' + res.status);

                    const data = await res.json();
                    this.analysis = data.analysis;
                    this.loaded = true;

                } catch (e) {
                    if (!silent) {
                        this.error = 'Gagal memuat analisa: ' + e.message;
                    }
                } finally {
                    this.loading = false;
                }
            },

            scoreColor(warna) {
                return {
                    green: 'var(--c-ok)'
                    , yellow: 'var(--c-warn)'
                    , red: 'var(--c-danger)'
                    , blue: 'var(--c-info)'
                } [warna] || 'var(--text3)';
            },

            // status/urgensi/kesulitan dari AI -> kelas warna di app.css
            statusTone(status) {
                return {
                    good: 'tone-ok', baik: 'tone-ok', sehat: 'tone-ok', rendah: 'tone-ok', mudah: 'tone-ok'
                    , warning: 'tone-warn', perhatian: 'tone-warn', sedang: 'tone-warn'
                    , danger: 'tone-danger', bad: 'tone-danger', kritis: 'tone-danger', tinggi: 'tone-danger', sulit: 'tone-danger'
                } [status] || 'tone-muted';
            }
        }
    }

</script>
@endpush
@endsection
