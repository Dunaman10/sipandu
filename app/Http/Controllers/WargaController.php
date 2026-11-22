<?php

namespace App\Http\Controllers;

use App\Models\Warga;
use App\Services\SimpleXlsxExporter;
use App\Services\SimpleXlsxImporter;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WargaController extends Controller
{
    public function index(Request $request)
    {
        $query = Warga::query();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%")
                    ->orWhere('no_kk', 'like', "%{$search}%")
                    ->orWhere('alamat_blok', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status_ktp')) {
            $query->where('status_ktp', $request->input('status_ktp'));
        }

        if ($request->filled('jenis_kelamin')) {
            $query->where('jenis_kelamin', $request->input('jenis_kelamin'));
        }

        if ($request->filled('agama')) {
            $query->where('agama', $request->input('agama'));
        }

        if ($request->filled('status_dalam_keluarga')) {
            $query->where('status_dalam_keluarga', $request->input('status_dalam_keluarga'));
        }

        $wargas = $query->latest('id')->paginate(10)->withQueryString();

        return view('warga.index', compact('wargas'));
    }

    public function create()
    {
        return view('warga.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'size:16', 'unique:wargas,nik'],
            'no_kk' => ['required', 'string', 'size:16'],
            'status_dalam_keluarga' => ['required', 'in:kepala_keluarga,istri,anak,lainnya'],
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'jenis_kelamin' => ['required', 'in:L,P'],
            'agama' => ['required', 'in:Islam,Kristen Protestan,Katolik,Hindu,Buddha,Konghucu'],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['required', 'date'],
            'alamat_blok' => ['required', 'string', 'max:255'],
            'status_ktp' => ['nullable', 'in:ada,belum'],
            'pekerjaan' => ['required_if:status_dalam_keluarga,kepala_keluarga', 'nullable', 'string', 'max:100'],
            'penghasilan_bulanan' => ['required_if:status_dalam_keluarga,kepala_keluarga', 'nullable', 'numeric', 'min:0'],
            'status_kepemilikan_rumah' => ['required_if:status_dalam_keluarga,kepala_keluarga', 'nullable', 'in:milik_sendiri,sewa_kontrak,menumpang'],
            'keterangan' => ['nullable', 'string'],
        ]);

        if ($validated['status_dalam_keluarga'] === 'kepala_keluarga') {
            $existsHead = Warga::where('no_kk', $validated['no_kk'])
                ->where('status_dalam_keluarga', 'kepala_keluarga')
                ->exists();

            if ($existsHead) {
                return back()->withErrors([
                    'status_dalam_keluarga' => 'Nomor KK ini sudah memiliki Kepala Keluarga. Pilih status hubungan keluarga lainnya (Istri/Anak/Anggota Lainnya).',
                ])->withInput();
            }
        }

        $birthDate = Carbon::parse($validated['tanggal_lahir']);
        $validated['usia'] = $birthDate->age;

        // Jika bukan kepala keluarga, isi nilai default & ikuti Kepala Keluarga pada No. KK yang sama
        if ($validated['status_dalam_keluarga'] !== 'kepala_keluarga') {
            $kepalaKk = Warga::where('no_kk', $validated['no_kk'])
                ->where('status_dalam_keluarga', 'kepala_keluarga')
                ->first();

            $validated['status_ktp'] = $validated['status_ktp'] ?? ($validated['usia'] >= 17 ? 'ada' : 'belum');
            $validated['pekerjaan'] = $validated['pekerjaan'] ?: match ($validated['status_dalam_keluarga']) {
                'istri' => 'Ibu Rumah Tangga',
                'anak' => $validated['usia'] < 6 ? 'Belum Sekolah' : 'Pelajar / Mahasiswa',
                default => '-',
            };
            $validated['penghasilan_bulanan'] = 0;
            $validated['status_kepemilikan_rumah'] = $kepalaKk ? $kepalaKk->status_kepemilikan_rumah : 'milik_sendiri';
            $validated['skor_ekonomi'] = $kepalaKk ? $kepalaKk->skor_ekonomi : 1;

            // Buat otomatis keterangan keterkaitan dengan Kepala Keluarga jika dikosongkan
            if (empty($validated['keterangan']) && $kepalaKk) {
                $validated['keterangan'] = match ($validated['status_dalam_keluarga']) {
                    'istri' => 'Istri dari ' . $kepalaKk->nama_lengkap,
                    'anak' => 'Anak dari ' . $kepalaKk->nama_lengkap,
                    default => 'Anggota keluarga dari ' . $kepalaKk->nama_lengkap,
                };
            }
        } else {
            $validated['status_ktp'] = $validated['status_ktp'] ?? 'ada';
            $validated['penghasilan_bulanan'] = (float) ($validated['penghasilan_bulanan'] ?? 0);
            $validated['status_kepemilikan_rumah'] = $validated['status_kepemilikan_rumah'] ?? 'milik_sendiri';

            // Hitung skor ekonomi otomatis untuk Kepala Keluarga
            $income = (float) $validated['penghasilan_bulanan'];
            if ($income <= 2000000) {
                $validated['skor_ekonomi'] = 1;
            } elseif ($income <= 4000000) {
                $validated['skor_ekonomi'] = 2;
            } elseif ($income <= 7000000) {
                $validated['skor_ekonomi'] = 3;
            } elseif ($income <= 10000000) {
                $validated['skor_ekonomi'] = 4;
            } else {
                $validated['skor_ekonomi'] = 5;
            }
        }

        $validated['created_by'] = auth()->id();
        $validated['updated_by'] = auth()->id();

        $warga = Warga::create($validated);

        // Jika yang ditambahkan adalah Kepala Keluarga, sinkronkan skor_ekonomi & kepemilikan rumah anggota keluarga dengan No. KK yang sama
        if ($warga->status_dalam_keluarga === 'kepala_keluarga') {
            Warga::where('no_kk', $warga->no_kk)
                ->where('id', '!=', $warga->id)
                ->update([
                    'skor_ekonomi' => $warga->skor_ekonomi,
                    'status_kepemilikan_rumah' => $warga->status_kepemilikan_rumah,
                ]);
        }

        return redirect()->route('warga.index')->with('success', 'Data warga berhasil ditambahkan.');
    }

    public function show(Warga $warga)
    {
        $warga->load(['createdBy', 'updatedBy', 'rondaParticipants.schedule', 'clusteringResults.session', 'anggotaKeluarga']);
        return view('warga.show', compact('warga'));
    }

    public function edit(Warga $warga)
    {
        return view('warga.edit', compact('warga'));
    }

    public function update(Request $request, Warga $warga)
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'size:16', 'unique:wargas,nik,' . $warga->id],
            'no_kk' => ['required', 'string', 'size:16'],
            'status_dalam_keluarga' => ['required', 'in:kepala_keluarga,istri,anak,lainnya'],
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'jenis_kelamin' => ['required', 'in:L,P'],
            'agama' => ['required', 'in:Islam,Kristen Protestan,Katolik,Hindu,Buddha,Konghucu'],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['required', 'date'],
            'alamat_blok' => ['required', 'string', 'max:255'],
            'status_ktp' => ['nullable', 'in:ada,belum'],
            'pekerjaan' => ['required_if:status_dalam_keluarga,kepala_keluarga', 'nullable', 'string', 'max:100'],
            'penghasilan_bulanan' => ['required_if:status_dalam_keluarga,kepala_keluarga', 'nullable', 'numeric', 'min:0'],
            'status_kepemilikan_rumah' => ['required_if:status_dalam_keluarga,kepala_keluarga', 'nullable', 'in:milik_sendiri,sewa_kontrak,menumpang'],
            'keterangan' => ['nullable', 'string'],
        ]);

        if ($validated['status_dalam_keluarga'] === 'kepala_keluarga') {
            $existsHead = Warga::where('no_kk', $validated['no_kk'])
                ->where('status_dalam_keluarga', 'kepala_keluarga')
                ->where('id', '!=', $warga->id)
                ->exists();

            if ($existsHead) {
                return back()->withErrors([
                    'status_dalam_keluarga' => 'Nomor KK ini sudah memiliki Kepala Keluarga. Pilih status hubungan keluarga lainnya (Istri/Anak/Anggota Lainnya).',
                ])->withInput();
            }
        }

        $birthDate = Carbon::parse($validated['tanggal_lahir']);
        $validated['usia'] = $birthDate->age;

        if ($validated['status_dalam_keluarga'] !== 'kepala_keluarga') {
            $kepalaKk = Warga::where('no_kk', $validated['no_kk'])
                ->where('status_dalam_keluarga', 'kepala_keluarga')
                ->where('id', '!=', $warga->id)
                ->first();

            $validated['status_ktp'] = $validated['status_ktp'] ?? ($validated['usia'] >= 17 ? 'ada' : 'belum');
            $validated['pekerjaan'] = $validated['pekerjaan'] ?: match ($validated['status_dalam_keluarga']) {
                'istri' => 'Ibu Rumah Tangga',
                'anak' => $validated['usia'] < 6 ? 'Belum Sekolah' : 'Pelajar / Mahasiswa',
                default => '-',
            };
            $validated['penghasilan_bulanan'] = 0;
            $validated['status_kepemilikan_rumah'] = $kepalaKk ? $kepalaKk->status_kepemilikan_rumah : 'milik_sendiri';
            $validated['skor_ekonomi'] = $kepalaKk ? $kepalaKk->skor_ekonomi : 1;

            if (empty($validated['keterangan']) && $kepalaKk) {
                $validated['keterangan'] = match ($validated['status_dalam_keluarga']) {
                    'istri' => 'Istri dari ' . $kepalaKk->nama_lengkap,
                    'anak' => 'Anak dari ' . $kepalaKk->nama_lengkap,
                    default => 'Anggota keluarga dari ' . $kepalaKk->nama_lengkap,
                };
            }
        } else {
            $validated['status_ktp'] = $validated['status_ktp'] ?? 'ada';
            $validated['penghasilan_bulanan'] = (float) ($validated['penghasilan_bulanan'] ?? 0);
            $validated['status_kepemilikan_rumah'] = $validated['status_kepemilikan_rumah'] ?? 'milik_sendiri';

            $income = (float) $validated['penghasilan_bulanan'];
            if ($income <= 2000000) {
                $validated['skor_ekonomi'] = 1;
            } elseif ($income <= 4000000) {
                $validated['skor_ekonomi'] = 2;
            } elseif ($income <= 7000000) {
                $validated['skor_ekonomi'] = 3;
            } elseif ($income <= 10000000) {
                $validated['skor_ekonomi'] = 4;
            } else {
                $validated['skor_ekonomi'] = 5;
            }
        }

        $validated['updated_by'] = auth()->id();

        $warga->update($validated);

        if ($warga->status_dalam_keluarga === 'kepala_keluarga') {
            Warga::where('no_kk', $warga->no_kk)
                ->where('id', '!=', $warga->id)
                ->update([
                    'skor_ekonomi' => $warga->skor_ekonomi,
                    'status_kepemilikan_rumah' => $warga->status_kepemilikan_rumah,
                ]);
        }

        return redirect()->route('warga.index')->with('success', 'Data warga berhasil diperbarui.');
    }

    public function destroy(Warga $warga)
    {
        $warga->delete();
        return redirect()->route('warga.index')->with('success', 'Data warga berhasil dihapus.');
    }

    public function exportPdf(Request $request)
    {
        $query = Warga::query();

        if ($request->filled('status_ktp')) {
            $query->where('status_ktp', $request->input('status_ktp'));
        }

        if ($request->filled('agama')) {
            $query->where('agama', $request->input('agama'));
        }

        if ($request->filled('status_dalam_keluarga')) {
            $query->where('status_dalam_keluarga', $request->input('status_dalam_keluarga'));
        }

        $wargas = $query->orderBy('nama_lengkap', 'asc')->get();

        $pdf = Pdf::loadView('reports.warga_pdf', compact('wargas'))
            ->setPaper('a4', 'landscape');

        return $pdf->stream('Laporan_Data_Warga_RT03_' . date('Ymd_His') . '.pdf');
    }

    public function exportExcel(Request $request)
    {
        $query = Warga::query();

        if ($request->filled('status_ktp')) {
            $query->where('status_ktp', $request->input('status_ktp'));
        }

        if ($request->filled('agama')) {
            $query->where('agama', $request->input('agama'));
        }

        if ($request->filled('status_dalam_keluarga')) {
            $query->where('status_dalam_keluarga', $request->input('status_dalam_keluarga'));
        }

        $wargas = $query->orderBy('nama_lengkap', 'asc')->get();

        $headers = [
            'No',
            'Nama Lengkap',
            'NIK',
            'No. KK',
            'Status Hubungan Keluarga',
            'Jenis Kelamin',
            'Agama',
            'Tempat Lahir',
            'Tanggal Lahir',
            'Usia (Tahun)',
            'Alamat Blok',
            'Status KTP',
            'Pekerjaan',
            'Penghasilan Bulanan (Rp)',
            'Skor Ekonomi',
            'Status Kepemilikan Rumah',
            'Keterangan Khusus',
        ];

        $rows = [];
        foreach ($wargas as $index => $w) {
            $rows[] = [
                $index + 1,
                $w->nama_lengkap,
                (string) $w->nik,
                (string) $w->no_kk,
                $w->status_keluarga_label,
                $w->jenis_kelamin_label,
                $w->agama ?? 'Islam',
                $w->tempat_lahir ?? '-',
                $w->tanggal_lahir ? $w->tanggal_lahir->format('d/m/Y') : '-',
                (int) $w->usia,
                $w->alamat_blok,
                $w->status_ktp === 'ada' ? 'Ada' : 'Belum Ada',
                $w->pekerjaan,
                (float) $w->penghasilan_bulanan,
                (int) $w->skor_ekonomi,
                ucwords(str_replace('_', ' ', $w->status_kepemilikan_rumah)),
                $w->keterangan ?? '-',
            ];
        }

        $filename = 'Laporan_Data_Warga_RT03_' . date('Ymd_His') . '.xlsx';

        return SimpleXlsxExporter::download($filename, 'Data Warga RT03', $headers, $rows);
    }

    public function downloadTemplate()
    {
        $filename = 'Template_Import_Data_Warga_RT03.xlsx';

        return SimpleXlsxExporter::downloadTemplateWarga($filename);
    }

    public function importExcel(Request $request)
    {
        $request->validate([
            'file_excel' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120'],
        ], [
            'file_excel.required' => 'Silakan pilih file Excel (.xlsx) yang ingin diimport.',
            'file_excel.mimes' => 'Format file harus berupa Excel (.xlsx) atau CSV (.csv).',
            'file_excel.max' => 'Ukuran file maksimal 5 MB.',
        ]);

        try {
            $file = $request->file('file_excel');
            $rows = SimpleXlsxImporter::parse($file->getRealPath(), $file->getClientOriginalExtension());
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membaca file Excel: ' . $e->getMessage());
        }

        if (count($rows) <= 1) {
            return back()->with('error', 'File Excel kosong atau tidak memiliki baris data warga.');
        }

        $importedCount = 0;
        $updatedCount = 0;
        $skippedExamples = 0;
        $errors = [];
        $affectedKks = [];

        DB::beginTransaction();
        try {
            foreach ($rows as $rowIndex => $row) {
                $excelRowNumber = $rowIndex + 1;

                $rawNik = trim((string) ($row[0] ?? ''));
                $rawKk = trim((string) ($row[1] ?? ''));
                $nama = trim((string) ($row[2] ?? ''));

                // Skip header row, hint row, or completely empty rows
                if (
                    $rawNik === '' && $rawKk === '' && $nama === ''
                    || stripos($rawNik, 'NIK') !== false
                    || stripos($rawNik, 'Wajib') !== false
                ) {
                    continue;
                }

                // Skip the built-in template example rows if the user forgot to delete them
                if (stripos($nama, 'CONTOH:') === 0 || in_array($rawNik, ['3274011504850091', '3274015008880092', '3274011201150093'], true)) {
                    $skippedExamples++;
                    continue;
                }

                // Clean non-digit characters (like apostrophe ' or spaces) from NIK & KK
                $nik = preg_replace('/[^0-9]/', '', $rawNik);
                $noKk = preg_replace('/[^0-9]/', '', $rawKk);

                if (strlen($nik) !== 16) {
                    $errors[] = "Baris {$excelRowNumber} ({$nama}): NIK harus 16 digit angka (ditemukan: '{$rawNik}').";
                    continue;
                }

                if (strlen($noKk) !== 16) {
                    $errors[] = "Baris {$excelRowNumber} ({$nama}): No. KK harus 16 digit angka (ditemukan: '{$rawKk}').";
                    continue;
                }

                if ($nama === '') {
                    $errors[] = "Baris {$excelRowNumber}: Nama Lengkap wajib diisi.";
                    continue;
                }

                // 4. Hubungan Keluarga
                $rawStatus = strtolower(trim((string) ($row[3] ?? 'kepala_keluarga')));
                $statusKeluarga = match (true) {
                    str_contains($rawStatus, 'kepala') || $rawStatus === 'kk' => 'kepala_keluarga',
                    str_contains($rawStatus, 'istri') => 'istri',
                    str_contains($rawStatus, 'anak') => 'anak',
                    str_contains($rawStatus, 'lain') || str_contains($rawStatus, 'orang tua') || str_contains($rawStatus, 'saudara') || str_contains($rawStatus, 'famili') => 'lainnya',
                    default => 'kepala_keluarga',
                };

                // 5. Jenis Kelamin
                $rawJk = strtolower(trim((string) ($row[4] ?? 'L')));
                $jenisKelamin = (str_starts_with($rawJk, 'p') || str_contains($rawJk, 'perempuan') || str_contains($rawJk, 'wanita')) ? 'P' : 'L';

                // 6. Agama
                $rawAgama = strtolower(trim((string) ($row[5] ?? 'Islam')));
                $agama = match (true) {
                    str_contains($rawAgama, 'protestan') || $rawAgama === 'kristen' => 'Kristen Protestan',
                    str_contains($rawAgama, 'katolik') => 'Katolik',
                    str_contains($rawAgama, 'hindu') => 'Hindu',
                    str_contains($rawAgama, 'buddha') || str_contains($rawAgama, 'budha') => 'Buddha',
                    str_contains($rawAgama, 'konghucu') => 'Konghucu',
                    default => 'Islam',
                };

                // 7. Tempat Lahir & 8. Tanggal Lahir
                $tempatLahir = trim((string) ($row[6] ?? '')) ?: '-';
                $rawTgl = trim((string) ($row[7] ?? ''));
                $birthDate = $this->parseExcelDate($rawTgl);
                if (! $birthDate) {
                    $errors[] = "Baris {$excelRowNumber} ({$nama}): Format Tanggal Lahir '{$rawTgl}' tidak valid (Gunakan YYYY-MM-DD atau DD/MM/YYYY).";
                    continue;
                }
                $usia = $birthDate->age;

                // 9. Alamat Blok
                $alamatBlok = trim((string) ($row[8] ?? '')) ?: 'RT 03';

                // 10. Status KTP
                $rawKtp = strtolower(trim((string) ($row[9] ?? '')));
                if ($rawKtp === '') {
                    $statusKtp = $usia >= 17 ? 'ada' : 'belum';
                } else {
                    $statusKtp = (str_contains($rawKtp, 'belum') || str_contains($rawKtp, 'tidak')) ? 'belum' : 'ada';
                }

                // 11. Pekerjaan, 12. Penghasilan, 13. Status Rumah, 14. Keterangan
                $rawPekerjaan = trim((string) ($row[10] ?? ''));
                $rawPenghasilan = preg_replace('/[^0-9]/', '', (string) ($row[11] ?? '0'));
                $rawRumah = strtolower(trim((string) ($row[12] ?? '')));
                $keterangan = trim((string) ($row[13] ?? ''));

                if ($statusKeluarga === 'kepala_keluarga') {
                    // Pastikan tidak ada Kepala Keluarga ganda dengan NIK berbeda di No. KK yang sama
                    $existingHead = Warga::where('no_kk', $noKk)
                        ->where('status_dalam_keluarga', 'kepala_keluarga')
                        ->where('nik', '!=', $nik)
                        ->first();

                    if ($existingHead) {
                        $errors[] = "Baris {$excelRowNumber} ({$nama}): No. KK {$noKk} sudah memiliki Kepala Keluarga ({$existingHead->nama_lengkap}).";
                        continue;
                    }

                    $pekerjaan = $rawPekerjaan ?: 'Wiraswasta';
                    $penghasilan = (float) ($rawPenghasilan ?: 0);

                    if ($penghasilan <= 2000000) {
                        $skorEkonomi = 1;
                    } elseif ($penghasilan <= 4000000) {
                        $skorEkonomi = 2;
                    } elseif ($penghasilan <= 7000000) {
                        $skorEkonomi = 3;
                    } elseif ($penghasilan <= 10000000) {
                        $skorEkonomi = 4;
                    } else {
                        $skorEkonomi = 5;
                    }

                    $statusRumah = match (true) {
                        str_contains($rawRumah, 'sewa') || str_contains($rawRumah, 'kontrak') => 'sewa_kontrak',
                        str_contains($rawRumah, 'numpang') || str_contains($rawRumah, 'menumpang') => 'menumpang',
                        default => 'milik_sendiri',
                    };
                } else {
                    $kepalaKk = Warga::where('no_kk', $noKk)
                        ->where('status_dalam_keluarga', 'kepala_keluarga')
                        ->first();

                    $pekerjaan = $rawPekerjaan ?: match ($statusKeluarga) {
                        'istri' => 'Ibu Rumah Tangga',
                        'anak' => $usia < 6 ? 'Belum Sekolah' : 'Pelajar / Mahasiswa',
                        default => '-',
                    };
                    $penghasilan = 0;
                    $skorEkonomi = $kepalaKk ? $kepalaKk->skor_ekonomi : 1;
                    $statusRumah = $kepalaKk ? $kepalaKk->status_kepemilikan_rumah : 'milik_sendiri';

                    if ($keterangan === '' && $kepalaKk) {
                        $keterangan = match ($statusKeluarga) {
                            'istri' => 'Istri dari ' . $kepalaKk->nama_lengkap,
                            'anak' => 'Anak dari ' . $kepalaKk->nama_lengkap,
                            default => 'Anggota keluarga dari ' . $kepalaKk->nama_lengkap,
                        };
                    }
                }

                $existingWarga = Warga::where('nik', $nik)->first();
                $payload = [
                    'nik' => $nik,
                    'no_kk' => $noKk,
                    'status_dalam_keluarga' => $statusKeluarga,
                    'nama_lengkap' => $nama,
                    'jenis_kelamin' => $jenisKelamin,
                    'agama' => $agama,
                    'tempat_lahir' => $tempatLahir,
                    'tanggal_lahir' => $birthDate->format('Y-m-d'),
                    'alamat_blok' => $alamatBlok,
                    'status_ktp' => $statusKtp,
                    'pekerjaan' => $pekerjaan,
                    'usia' => $usia,
                    'penghasilan_bulanan' => $penghasilan,
                    'skor_ekonomi' => $skorEkonomi,
                    'status_kepemilikan_rumah' => $statusRumah,
                    'keterangan' => $keterangan ?: null,
                    'updated_by' => auth()->id(),
                ];

                if ($existingWarga) {
                    $existingWarga->update($payload);
                    $updatedCount++;
                } else {
                    $payload['created_by'] = auth()->id();
                    Warga::create($payload);
                    $importedCount++;
                }

                $affectedKks[$noKk] = true;
            }

            // Sinkronkan skor_ekonomi, status_kepemilikan_rumah, dan keterangan anggota keluarga untuk setiap KK yang terpengaruh
            foreach (array_keys($affectedKks) as $kkNumber) {
                $head = Warga::where('no_kk', $kkNumber)
                    ->where('status_dalam_keluarga', 'kepala_keluarga')
                    ->first();

                if ($head) {
                    $members = Warga::where('no_kk', $kkNumber)
                        ->where('id', '!=', $head->id)
                        ->get();

                    foreach ($members as $member) {
                        $autoKeterangan = $member->keterangan;
                        if (empty($autoKeterangan)) {
                            $autoKeterangan = match ($member->status_dalam_keluarga) {
                                'istri' => 'Istri dari ' . $head->nama_lengkap,
                                'anak' => 'Anak dari ' . $head->nama_lengkap,
                                default => 'Anggota keluarga dari ' . $head->nama_lengkap,
                            };
                        }

                        $member->update([
                            'skor_ekonomi' => $head->skor_ekonomi,
                            'status_kepemilikan_rumah' => $head->status_kepemilikan_rumah,
                            'keterangan' => $autoKeterangan,
                        ]);
                    }
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Terjadi kesalahan saat menyimpan data import: ' . $e->getMessage());
        }

        if ($importedCount === 0 && $updatedCount === 0) {
            $errMsg = ! empty($errors)
                ? 'Tidak ada data yang berhasil diimport. Detail: ' . implode(' | ', array_slice($errors, 0, 3))
                : 'Tidak ada data baru yang diimport (Pastikan Anda sudah mengisi data warga di bawah baris contoh).';
            return back()->with('error', $errMsg);
        }

        $msg = "Import Excel selesai! {$importedCount} warga baru ditambahkan, {$updatedCount} data warga diperbarui.";
        if (! empty($errors)) {
            $msg .= ' (' . count($errors) . ' baris dilewati karena tidak valid: ' . implode('; ', array_slice($errors, 0, 2)) . ')';
        }

        return redirect()->route('warga.index')->with('success', $msg);
    }

    private function parseExcelDate(string $raw): ?Carbon
    {
        if ($raw === '') {
            return null;
        }

        // Jika Excel menyimpan tanggal sebagai angka serial (misal 31152 untuk 1985-04-15)
        if (is_numeric($raw) && (float) $raw > 1000 && (float) $raw < 100000) {
            $unixTimestamp = ((int) $raw - 25569) * 86400;
            return Carbon::createFromTimestampUTC($unixTimestamp);
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d', 'j/n/Y', 'j-n-Y'] as $fmt) {
            try {
                return Carbon::createFromFormat($fmt, $raw);
            } catch (\Throwable $e) {
                // try next format
            }
        }

        try {
            return Carbon::parse($raw);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
