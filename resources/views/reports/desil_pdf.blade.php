<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Pemetaan Desil Kesejahteraan RT 03</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; margin: 20px; }
        .header { text-align: center; border-bottom: 2px solid #1e3a8a; padding-bottom: 10px; margin-bottom: 16px; }
        .header h1 { font-size: 16px; margin: 0 0 4px 0; color: #1e3a8a; }
        .header p { font-size: 10px; margin: 0; color: #4b5563; }
        .summary-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        .summary-table td { width: 25%; border: 1px solid #e5e7eb; padding: 8px; text-align: center; background: #f9fafb; }
        .summary-label { font-size: 9px; color: #6b7280; display: block; margin-bottom: 3px; }
        .summary-val { font-size: 14px; font-weight: bold; color: #111827; }
        .chart-box { border: 1px solid #e5e7eb; padding: 12px; margin-bottom: 16px; background: #ffffff; }
        .chart-title { font-size: 12px; font-weight: bold; margin: 0 0 10px 0; color: #111827; }
        .bar-table { width: 100%; border-collapse: collapse; }
        .bar-table td { width: 10%; text-align: center; vertical-align: bottom; padding: 0 4px; }
        .bar-wrap { height: 110px; vertical-align: bottom; }
        .bar { display: inline-block; width: 22px; border-radius: 3px 3px 0 0; }
        .bar-count { font-size: 9px; font-weight: bold; margin-bottom: 3px; color: #374151; }
        .bar-label { font-size: 9px; color: #4b5563; padding-top: 4px; border-top: 1px solid #d1d5db; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #e5e7eb; padding: 6px 8px; text-align: left; }
        table.data th { background: #1e3a8a; color: #ffffff; font-size: 10px; }
        table.data tr:nth-child(even) td { background: #f9fafb; }
    </style>
</head>
<body>
    <div class="header">
        <h1>LAPORAN PEMETAAN DESIL KESEJAHTERAAN (DESIL 1–10)</h1>
        <p>SIPANDU RT 03 Kelurahan Kedaung &bull; Sesi Clustering: {{ $session ? $session->kode_sesi : '-' }} &bull; Dicetak: {{ now()->format('d/m/Y H:i') }}</p>
    </div>

    <table class="summary-table">
        <tr>
            <td>
                <span class="summary-label">Total Warga Terpetakan</span>
                <span class="summary-val">{{ $totalWarga }} Warga</span>
            </td>
            <td>
                <span class="summary-label">Desil 1–4 (Prioritas Bansos)</span>
                <span class="summary-val" style="color: #dc2626;">{{ $prioritasBansosCount }} Warga</span>
            </td>
            <td>
                <span class="summary-label">Desil 5–7 (Menengah)</span>
                <span class="summary-val" style="color: #d97706;">{{ $menengahCount }} Warga</span>
            </td>
            <td>
                <span class="summary-label">Desil 8–10 (Mampu)</span>
                <span class="summary-val" style="color: #059669;">{{ $mampuCount }} Warga</span>
            </td>
        </tr>
    </table>

    @php
        $maxCount = max(1, max($desilCounts));
        $barColors = [
            1 => '#ef4444', 2 => '#ef4444', 3 => '#f97316', 4 => '#f97316',
            5 => '#eab308', 6 => '#3b82f6', 7 => '#3b82f6',
            8 => '#22c55e', 9 => '#10b981', 10 => '#059669',
        ];
    @endphp

    <div class="chart-box">
        <p class="chart-title">Diagram Sebaran Warga per Desil (1–10)</p>
        <table class="bar-table">
            <tr>
                @for($d = 1; $d <= 10; $d++)
                    @php
                        $count = $desilCounts[$d] ?? 0;
                        $height = $count > 0 ? max(8, (int) round(($count / $maxCount) * 95)) : 2;
                    @endphp
                    <td class="bar-wrap">
                        <div class="bar-count">{{ $count }}</div>
                        <div class="bar" style="height: {{ $height }}px; background-color: {{ $barColors[$d] }};"></div>
                    </td>
                @endfor
            </tr>
            <tr>
                @for($d = 1; $d <= 10; $d++)
                    <td class="bar-label">D{{ $d }}</td>
                @endfor
            </tr>
        </table>
    </div>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 5%;">No</th>
                <th style="width: 24%;">Nama Warga</th>
                <th style="width: 17%;">NIK</th>
                <th style="width: 16%;">Penghasilan</th>
                <th style="width: 12%;">Cluster</th>
                <th style="width: 10%;">Desil</th>
                <th style="width: 16%;">Kategori</th>
            </tr>
        </thead>
        <tbody>
            @forelse($results as $idx => $item)
            <tr>
                <td>{{ $idx + 1 }}</td>
                <td>{{ $item->warga->nama_lengkap ?? '-' }}</td>
                <td>{{ $item->warga->nik ?? '-' }}</td>
                <td>Rp {{ number_format($item->warga->penghasilan_bulanan ?? 0, 0, ',', '.') }}</td>
                <td>{{ strtoupper(str_replace('_', ' ', $item->cluster_terpilih)) }}</td>
                <td><strong>Desil {{ $item->desil }}</strong></td>
                <td>{{ $item->desil_label }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="7" style="text-align: center; padding: 14px;">Tidak ada data pemetaan desil.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
