<?php

namespace App\Http\Controllers\Kepala;

use App\Http\Controllers\Controller;
use App\Models\Jadwal;
use App\Models\Pasien;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class KepalaDashboardController extends Controller
{
    public function index()
    {
        // Statistik untuk BULAN INI dalam 1 query agregat
        $startOfMonth = Carbon::now()->startOfMonth()->toDateString();
        $endOfMonth = Carbon::now()->endOfMonth()->toDateString();

        $stats = Jadwal::whereBetween('tanggal', [$startOfMonth, $endOfMonth])
            ->selectRaw("
                COUNT(*) as total_sesi,
                SUM(status = 'selesai') as sesi_selesai,
                SUM(status = 'batal') as sesi_batal,
                SUM(status IN ('terjadwal', 'pending')) as sesi_pending,
                COUNT(DISTINCT pasien_id) as total_pasien
            ")
            ->first();

        $totalSesi = (int) ($stats->total_sesi ?? 0);
        $sesiSelesai = (int) ($stats->sesi_selesai ?? 0);
        $sesiBatal = (int) ($stats->sesi_batal ?? 0);
        $sesiPending = (int) ($stats->sesi_pending ?? 0);
        $totalPasien = (int) ($stats->total_pasien ?? 0);

        return view('kepala.dashboard', compact(
            'totalSesi',
            'sesiSelesai',
            'sesiBatal',
            'sesiPending',
            'totalPasien'
        ));
    }
}