<?php

namespace App\Http\Controllers\Kepala;

use App\Http\Controllers\Controller;
use App\Models\Jadwal;
use App\Models\User;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;

class KepalaLaporanController extends Controller
{
    /**
     * Halaman Utama Laporan
     */
    public function index(Request $request)
    {
        [$query, $startDate, $endDate, $terapisId, $status] = $this->buildLaporanQuery($request);

        // Ringkasan statistik dihitung via 1 query agregat di DB (tanpa memuat semua baris ke RAM)
        $summary = (clone $query)
            ->selectRaw("
                COUNT(*) as total_sesi,
                SUM(status = 'selesai') as total_selesai,
                SUM(status = 'batal') as total_batal
            ")
            ->first();

        $totalSesi = (int) ($summary->total_sesi ?? 0);
        $totalSelesai = (int) ($summary->total_selesai ?? 0);
        $totalBatal = (int) ($summary->total_batal ?? 0);

        // Tabel dipaginasi agar tetap ringan saat data banyak
        $laporan = $query->orderBy('tanggal', 'asc')
                         ->paginate(25)
                         ->withQueryString();

        // Data Pendukung untuk Dropdown Filter
        $listTerapis = User::role('terapis')->select('id', 'name')->orderBy('name')->get();

        return view('kepala.laporan', compact(
            'laporan',
            'listTerapis',
            'startDate',
            'endDate',
            'terapisId',
            'status',
            'totalSesi',
            'totalSelesai',
            'totalBatal'
        ));
    }

    /**
     * Cetak Laporan ke PDF
     */
    public function cetakPdf(Request $request)
    {
        [$query, $startDate, $endDate] = $this->buildLaporanQuery($request);

        $laporan = $query->orderBy('tanggal', 'asc')->get();

        $data = [
            'laporan' => $laporan,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'totalSesi' => $laporan->count(),
            'totalSelesai' => $laporan->where('status', 'selesai')->count(),
        ];

        $pdf = Pdf::loadView('kepala.laporan_pdf', $data);
        $pdf->setPaper('a4', 'landscape');

        return $pdf->stream('Laporan-Rehab-Medik.pdf');
    }

    /**
     * Query dasar bersama untuk halaman laporan & cetak PDF Kepala.
     */
    private function buildLaporanQuery(Request $request): array
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $endDate = $request->input('end_date', Carbon::now()->endOfMonth()->format('Y-m-d'));
        $terapisId = $request->input('terapis_id');
        $status = $request->input('status');

        $query = Jadwal::with(['pasien:id,nama,no_rm', 'terapis:id,name'])
            ->whereBetween('tanggal', [$startDate, $endDate]);

        if ($terapisId) {
            $query->where('user_id', $terapisId);
        }

        if ($status) {
            $query->where('status', $status);
        }

        return [$query, $startDate, $endDate, $terapisId, $status];
    }
}