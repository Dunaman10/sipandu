<?php

namespace App\Http\Controllers;

use App\Models\ClusteringResult;
use App\Models\ClusteringSession;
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

    public function index(Request $request)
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

        $prioritasBansosCount = $desilCounts[1] + $desilCounts[2] + $desilCounts[3] + $desilCounts[4];
        $menengahCount = $desilCounts[5] + $desilCounts[6] + $desilCounts[7];
        $mampuCount = $desilCounts[8] + $desilCounts[9] + $desilCounts[10];
        $totalWarga = array_sum($desilCounts);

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
            'sessions' => $sessions,
            'session' => $session,
            'results' => $paginatedResults,
            'desilCounts' => $desilCounts,
            'desilLabels' => self::DESIL_LABELS,
            'prioritasBansosCount' => $prioritasBansosCount,
            'menengahCount' => $menengahCount,
            'mampuCount' => $mampuCount,
            'totalWarga' => $totalWarga,
        ]);
    }
}
