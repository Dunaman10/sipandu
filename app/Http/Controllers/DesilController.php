<?php

namespace App\Http\Controllers;

use App\Models\ClusteringResult;
use App\Models\ClusteringSession;
use App\Services\SimpleXlsxExporter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class DesilController extends Controller
{
    public const DESIL_LABELS = [
        1 => 'Sangat Miskin (Ekstrem)',
        2 => 'Miskin',
        3 => 'Hampir Miskin',
        4 => 'Rentan Miskin',
        5 => 'Menengah Bawah',
        6 => 'Menengah',
        7 => 'Menengah Atas',
        8 => 'Cukup Mampu',
        9 => 'Mampu',
        10 => 'Sangat Mampu',
    ];

    public static function determineDesil(float $penghasilan): int
    {
        return match (true) {
            $penghasilan < 1000000 => 1,
            $penghasilan < 1500000 => 2,
            $penghasilan < 2200000 => 3,
            $penghasilan < 3000000 => 4,
            $penghasilan < 4000000 => 5,
            $penghasilan < 5000000 => 6,
            $penghasilan < 6500000 => 7,
            $penghasilan < 8500000 => 8,
            $penghasilan < 11500000 => 9,
            default => 10,
        };
    }

    public static function getDesilCountsForSession(?ClusteringSession $session): array
    {
        $desilCounts = array_fill(1, 10, 0);
        if (! $session) {
            return $desilCounts;
        }

        $results = ClusteringResult::with('warga')
            ->where('clustering_session_id', $session->id)
            ->get()
            ->filter(fn ($r) => $r->warga !== null);

        foreach ($results as $item) {
            $desil = self::determineDesil((float) ($item->warga->penghasilan_bulanan ?? 0));
            $desilCounts[$desil]++;
        }

        return $desilCounts;
    }

    private function buildDesilData(Request $request): array
    {
        $sessions = ClusteringSession::latest('id')->get();
        $selectedSessionId = $request->input('session_id');

        $session = $selectedSessionId
            ? $sessions->firstWhere('id', (int) $selectedSessionId)
            : $sessions->first();

        $desilCounts = array_fill(1, 10, 0);
        $mappedResults = collect();

        if ($session) {
            $results = ClusteringResult::with('warga')
                ->where('clustering_session_id', $session->id)
                ->get()
                ->filter(fn ($r) => $r->warga !== null);

            $clusterOrder = [
                'cluster_1' => 1,
                'cluster_2' => 2,
                'cluster_3' => 3,
            ];

            $sorted = $results->sort(function ($a, $b) use ($clusterOrder) {
                $ca = $clusterOrder[$a->cluster_terpilih] ?? 99;
                $cb = $clusterOrder[$b->cluster_terpilih] ?? 99;
                if ($ca !== $cb) {
                    return $ca <=> $cb;
                }

                $pa = (float) ($a->warga->penghasilan_bulanan ?? 0);
                $pb = (float) ($b->warga->penghasilan_bulanan ?? 0);
                if ($pa !== $pb) {
                    return $pa <=> $pb;
                }

                $ta = (int) ($a->warga->jumlah_tanggungan ?? 0);
                $tb = (int) ($b->warga->jumlah_tanggungan ?? 0);
                return $tb <=> $ta;
            })->values();

            $mappedResults = $sorted->map(function ($item) use (&$desilCounts) {
                $desil = self::determineDesil((float) ($item->warga->penghasilan_bulanan ?? 0));
                $desilCounts[$desil]++;

                $item->desil = $desil;
                $item->desil_label = self::DESIL_LABELS[$desil] ?? '-';
                return $item;
            });

            if ($request->filled('desil') && is_numeric($request->desil)) {
                $filterDesil = (int) $request->desil;
                $mappedResults = $mappedResults->where('desil', $filterDesil)->values();
            }

            if ($request->filled('search')) {
                $search = mb_strtolower($request->search);
                $mappedResults = $mappedResults->filter(function ($item) use ($search) {
                    return str_contains(mb_strtolower($item->warga->nama_lengkap ?? ''), $search)
                        || str_contains(mb_strtolower($item->warga->nik ?? ''), $search)
                        || str_contains(mb_strtolower($item->warga->no_kk ?? ''), $search);
                })->values();
            }
        }

        return [
            'sessions' => $sessions,
            'session' => $session,
            'mappedResults' => $mappedResults,
            'desilCounts' => $desilCounts,
            'prioritasBansosCount' => $desilCounts[1] + $desilCounts[2] + $desilCounts[3] + $desilCounts[4],
            'menengahCount' => $desilCounts[5] + $desilCounts[6] + $desilCounts[7],
            'mampuCount' => $desilCounts[8] + $desilCounts[9] + $desilCounts[10],
            'totalWarga' => array_sum($desilCounts),
        ];
    }

    public function index(Request $request)
    {
        $data = $this->buildDesilData($request);
        $mappedResults = $data['mappedResults'];

        $perPage = 10;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $paginatedResults = new LengthAwarePaginator(
            $mappedResults->forPage($currentPage, $perPage)->values(),
            $mappedResults->count(),
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('desil.index', [
            'sessions' => $data['sessions'],
            'session' => $data['session'],
            'results' => $paginatedResults,
            'desilCounts' => $data['desilCounts'],
            'desilLabels' => self::DESIL_LABELS,
            'prioritasBansosCount' => $data['prioritasBansosCount'],
            'menengahCount' => $data['menengahCount'],
            'mampuCount' => $data['mampuCount'],
            'totalWarga' => $data['totalWarga'],
        ]);
    }

    public function exportPdf(Request $request)
    {
        $data = $this->buildDesilData($request);
        $kodeSesi = $data['session'] ? $data['session']->kode_sesi : 'kosong';

        $pdf = Pdf::loadView('reports.desil_pdf', [
            'session' => $data['session'],
            'results' => $data['mappedResults'],
            'desilCounts' => $data['desilCounts'],
            'prioritasBansosCount' => $data['prioritasBansosCount'],
            'menengahCount' => $data['menengahCount'],
            'mampuCount' => $data['mampuCount'],
            'totalWarga' => $data['totalWarga'],
        ])->setPaper('a4', 'portrait');

        return $pdf->stream('Laporan_Desil_RT03_' . $kodeSesi . '.pdf');
    }

    public function exportExcel(Request $request)
    {
        $data = $this->buildDesilData($request);
        $kodeSesi = $data['session'] ? $data['session']->kode_sesi : 'kosong';

        $headers = [
            'No',
            'NIK',
            'No. KK',
            'Nama Warga',
            'Penghasilan Bulanan (Rp)',
            'Jumlah Tanggungan',
            'Cluster',
            'Desil',
            'Kategori Kesejahteraan',
        ];

        $rows = [];
        foreach ($data['mappedResults'] as $index => $item) {
            $rows[] = [
                $index + 1,
                (string) ($item->warga->nik ?? '-'),
                (string) ($item->warga->no_kk ?? '-'),
                $item->warga->nama_lengkap ?? '-',
                (float) ($item->warga->penghasilan_bulanan ?? 0),
                (int) ($item->warga->jumlah_tanggungan ?? 0),
                strtoupper(str_replace('_', ' ', $item->cluster_terpilih)),
                'Desil ' . $item->desil,
                $item->desil_label,
            ];
        }

        return SimpleXlsxExporter::download('Laporan_Desil_RT03_' . $kodeSesi . '.xlsx', 'Pemetaan Desil', $headers, $rows);
    }
}
