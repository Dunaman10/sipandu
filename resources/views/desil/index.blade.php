@extends('layouts.app')

@section('title', 'Pemetaan Desil Kesejahteraan')

@section('content')
<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <h2 class="text-title-md2 font-bold text-gray-800 dark:text-white/90">
            Pemetaan Desil Kesejahteraan (Desil 1–10)
        </h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Klasifikasi tingkat kesejahteraan warga ke dalam 10 kelompok desil berdasarkan hasil K-Means Clustering.
        </p>
    </div>

    <nav>
        <ol class="flex items-center gap-2 text-sm">
            <li><a class="font-medium text-gray-500 hover:text-brand-500 dark:text-gray-400" href="{{ route('dashboard') }}">Beranda</a></li>
            <li class="text-gray-400">/</li>
            <li class="font-medium text-brand-500">Pemetaan Desil</li>
        </ol>
    </nav>
</div>

@if(!$session)
<div class="rounded-2xl border border-gray-200 bg-white p-8 text-center dark:border-gray-800 dark:bg-white/3">
    <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Belum Ada Hasil Clustering</h3>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
        Silakan jalankan proses K-Means Clustering terlebih dahulu agar sistem dapat memetakan warga ke dalam Desil 1–10.
    </p>
    @if(auth()->user()->isKetuaRt())
    <a href="{{ route('clustering.index') }}" class="mt-4 inline-flex items-center rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600 transition">
        Buka K-Means Clustering
    </a>
    @endif
</div>
@else
<!-- Info Desil -->
<div class="mb-6 rounded-2xl border border-brand-200 bg-brand-50/60 p-4 dark:border-brand-500/30 dark:bg-brand-500/10">
    <p class="text-xs leading-relaxed text-brand-800 dark:text-brand-200">
        <strong>Apa itu Desil?</strong> Desil membagi warga menjadi 10 kelompok (masing-masing 10%) dari tingkat kesejahteraan terendah hingga tertinggi:
        <strong>Desil 1–4</strong> (Sangat Miskin s.d. Rentan Miskin / Prioritas Bansos),
        <strong>Desil 5–7</strong> (Menengah Bawah s.d. Menengah Atas), dan
        <strong>Desil 8–10</strong> (Cukup Mampu s.d. Sangat Mampu).
        Sesi aktif: <strong>{{ $session->kode_sesi }}</strong> ({{ $session->created_at->format('d M Y H:i') }}).
    </p>
</div>

<!-- Summary Cards -->
<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
        <span class="text-xs font-medium text-gray-500 dark:text-gray-400">Total Warga Terpetakan</span>
        <h4 class="mt-2 text-2xl font-bold text-gray-800 dark:text-white/90">{{ $totalWarga }} <span class="text-xs font-normal text-gray-400">Warga</span></h4>
    </div>
    <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
        <span class="text-xs font-medium text-error-600 dark:text-error-400">Desil 1–4 (Prioritas Bansos)</span>
        <h4 class="mt-2 text-2xl font-bold text-gray-800 dark:text-white/90">{{ $prioritasBansosCount }} <span class="text-xs font-normal text-gray-400">Warga</span></h4>
    </div>
    <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
        <span class="text-xs font-medium text-warning-600 dark:text-warning-400">Desil 5–7 (Menengah)</span>
        <h4 class="mt-2 text-2xl font-bold text-gray-800 dark:text-white/90">{{ $menengahCount }} <span class="text-xs font-normal text-gray-400">Warga</span></h4>
    </div>
    <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
        <span class="text-xs font-medium text-success-600 dark:text-success-400">Desil 8–10 (Mampu)</span>
        <h4 class="mt-2 text-2xl font-bold text-gray-800 dark:text-white/90">{{ $mampuCount }} <span class="text-xs font-normal text-gray-400">Warga</span></h4>
    </div>
</div>

<!-- Diagram Sebaran Desil 1-10 -->
<div class="mb-6 rounded-2xl border border-gray-200 bg-white p-5 md:p-6 dark:border-gray-800 dark:bg-white/3">
    <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Diagram Sebaran Warga per Desil (1–10)</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400">Distribusi jumlah warga pada setiap tingkat desil kesejahteraan</p>
        </div>
    </div>
    <div id="desilChart" class="min-h-[300px]"></div>
</div>

<!-- Tabel Daftar Warga & Desil -->
<div class="rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
    <div class="flex flex-col gap-3 border-b border-gray-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6 dark:border-gray-800">
        <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">
            Daftar Pemetaan Desil Warga
        </h3>

        <form method="GET" action="{{ route('desil.index') }}" class="flex flex-wrap items-center gap-2.5">
            @if($sessions->count() > 1)
            <select name="session_id" onchange="this.form.submit()" class="h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-xs font-medium text-gray-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
                @foreach($sessions as $s)
                    <option value="{{ $s->id }}" {{ $session->id === $s->id ? 'selected' : '' }}>
                        {{ $s->kode_sesi }} ({{ $s->created_at->format('d/m/Y') }})
                    </option>
                @endforeach
            </select>
            @endif

            <select name="desil" onchange="this.form.submit()" class="h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-xs font-medium text-gray-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
                <option value="">Semua Desil (1–10)</option>
                @for($d = 1; $d <= 10; $d++)
                    <option value="{{ $d }}" {{ (string) request('desil') === (string) $d ? 'selected' : '' }}>
                        Desil {{ $d }} - {{ $desilLabels[$d] }}
                    </option>
                @endfor
            </select>

            <input
                type="text"
                name="search"
                value="{{ request('search') }}"
                placeholder="Cari nama, NIK, No KK..."
                class="h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-xs text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90"
            />
            <button type="submit" class="h-10 rounded-lg bg-brand-500 px-4 text-xs font-medium text-white hover:bg-brand-600 transition cursor-pointer">
                Filter
            </button>
            <a
                href="{{ route('desil.exportPdf', request()->only(['session_id', 'desil', 'search'])) }}"
                target="_blank"
                class="inline-flex h-10 items-center rounded-lg border border-error-200 bg-error-50 px-3.5 text-xs font-medium text-error-600 hover:bg-error-100 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400 transition"
            >
                Export PDF
            </a>
            <a
                href="{{ route('desil.exportExcel', request()->only(['session_id', 'desil', 'search'])) }}"
                class="inline-flex h-10 items-center rounded-lg border border-success-200 bg-success-50 px-3.5 text-xs font-medium text-success-600 hover:bg-success-100 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400 transition"
            >
                Export Excel
            </a>
        </form>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full">
            <thead>
                <tr class="border-b border-gray-100 dark:border-gray-800">
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Nama Warga</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Penghasilan</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Tanggungan</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Cluster</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Desil</th>
                    <th class="px-5 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400">Kategori Kesejahteraan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @forelse($results as $item)
                <tr>
                    <td class="px-5 py-3.5">
                        <p class="text-sm font-medium text-gray-800 dark:text-white/90">{{ $item->warga->nama_lengkap }}</p>
                        <p class="text-xs text-gray-400">NIK: {{ $item->warga->nik }}</p>
                    </td>
                    <td class="px-5 py-3.5 text-sm text-gray-700 dark:text-gray-300">
                        Rp {{ number_format($item->warga->penghasilan_bulanan, 0, ',', '.') }}
                    </td>
                    <td class="px-5 py-3.5 text-sm text-gray-700 dark:text-gray-300">
                        {{ $item->warga->jumlah_tanggungan }} Orang
                    </td>
                    <td class="px-5 py-3.5 text-xs font-medium text-gray-600 dark:text-gray-300">
                        {{ strtoupper(str_replace('_', ' ', $item->cluster_terpilih)) }}
                    </td>
                    <td class="px-5 py-3.5">
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold
                            @if($item->desil <= 4) bg-error-50 text-error-600 dark:bg-error-500/15 dark:text-error-400
                            @elseif($item->desil <= 7) bg-warning-50 text-warning-600 dark:bg-warning-500/15 dark:text-warning-400
                            @else bg-success-50 text-success-600 dark:bg-success-500/15 dark:text-success-400 @endif">
                            Desil {{ $item->desil }}
                        </span>
                    </td>
                    <td class="px-5 py-3.5 text-sm text-gray-700 dark:text-gray-300">
                        {{ $item->desil_label }}
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-5 py-8 text-center text-sm text-gray-400">
                        Tidak ada data warga yang sesuai dengan filter.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($results->hasPages())
    <div class="border-t border-gray-100 px-5 py-4 sm:px-6 dark:border-gray-800">
        {{ $results->links() }}
    </div>
    @endif
</div>
@endif
@endsection

@push('scripts')
@if($session)
<script>
document.addEventListener('DOMContentLoaded', function () {
    const el = document.querySelector('#desilChart');
    if (!el || typeof ApexCharts === 'undefined') return;

    const counts = @json(array_values($desilCounts));
    const labels = ['Desil 1', 'Desil 2', 'Desil 3', 'Desil 4', 'Desil 5', 'Desil 6', 'Desil 7', 'Desil 8', 'Desil 9', 'Desil 10'];
    const colors = [
        '#ef4444', '#ef4444', '#f97316', '#f97316',
        '#eab308', '#3b82f6', '#3b82f6',
        '#22c55e', '#10b981', '#059669'
    ];

    const chart = new ApexCharts(el, {
        series: [{
            name: 'Jumlah Warga',
            data: counts
        }],
        chart: {
            type: 'bar',
            height: 300,
            toolbar: { show: false },
            fontFamily: 'Outfit, sans-serif'
        },
        plotOptions: {
            bar: {
                distributed: true,
                borderRadius: 6,
                columnWidth: '55%'
            }
        },
        colors: colors,
        dataLabels: { enabled: true },
        legend: { show: false },
        xaxis: {
            categories: labels,
            labels: { style: { colors: '#9ca3af', fontSize: '12px' } }
        },
        yaxis: {
            labels: {
                style: { colors: '#9ca3af', fontSize: '12px' },
                formatter: (val) => Math.round(val)
            }
        },
        grid: {
            borderColor: 'rgba(156, 163, 175, 0.15)'
        },
        tooltip: {
            y: {
                formatter: (val) => val + ' Warga'
            }
        }
    });

    chart.render();
});
</script>
@endif
@endpush
