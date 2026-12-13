<?php

namespace App\Http\Controllers\Terapis;

use App\Http\Controllers\Controller;
use App\Models\Jadwal;
// PENTING: Tambahkan ini untuk mencari Admin
use App\Models\User; 
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
// PENTING: Tambahkan ini untuk kirim notifikasi
use Illuminate\Support\Facades\Notification; 
// PENTING: Import notifikasi baru
use App\Notifications\LaporanTerapisNotification; 

class TerapisDashboardController extends Controller
{
    /**
     * Menampilkan Dashboard Terapis dengan Filter
     */
    public function index(Request $request)
    {
        $userId = Auth::id();
        $today = Carbon::today()->toDateString();

        // 1. Ambil Statistik Harian dengan 1 query agregat (index user_id + tanggal terpakai)
        $stats = Jadwal::where('user_id', $userId)
            ->where('tanggal', $today)
            ->selectRaw("
                COUNT(*) as total_hari_ini,
                SUM(status = 'selesai') as selesai,
                SUM(status IN ('terjadwal', 'pending')) as menunggu,
                SUM(status = 'ditunda') as ditunda
            ")
            ->first();

        $totalPasienHariIni = (int) ($stats->total_hari_ini ?? 0);
        $pasienSelesai = (int) ($stats->selesai ?? 0);
        $pasienMenunggu = (int) ($stats->menunggu ?? 0);
        $pasienDitunda = (int) ($stats->ditunda ?? 0);

        // 2. Logika Filter untuk Tabel Jadwal (pakai where/whereBetween agar index terpakai)
        $filter = $request->input('filter', 'today');
        $query = Jadwal::with('pasien:id,nama,no_rm')->where('user_id', $userId);
        $labelFilter = 'Hari Ini';

        switch ($filter) {
            case 'week':
                $query->whereBetween('tanggal', [
                    Carbon::now()->startOfWeek()->toDateString(),
                    Carbon::now()->endOfWeek()->toDateString(),
                ]);
                $labelFilter = 'Minggu Ini';
                break;
            case 'month':
                $query->whereBetween('tanggal', [
                    Carbon::now()->startOfMonth()->toDateString(),
                    Carbon::now()->endOfMonth()->toDateString(),
                ]);
                $labelFilter = 'Bulan Ini (' . Carbon::now()->translatedFormat('F Y') . ')';
                break;
            case '3months':
                $query->whereBetween('tanggal', [
                    $today,
                    Carbon::now()->addMonths(3)->toDateString(),
                ]);
                $labelFilter = '3 Bulan Ke Depan';
                break;
            case '6months':
                $query->whereBetween('tanggal', [
                    $today,
                    Carbon::now()->addMonths(6)->toDateString(),
                ]);
                $labelFilter = '6 Bulan Ke Depan';
                break;
            case 'today':
            default:
                $query->where('tanggal', $today);
                $labelFilter = 'Hari Ini (' . Carbon::now()->translatedFormat('d M Y') . ')';
                break;
        }

        // Ambil data tabel sesuai filter, diurutkan berdasarkan tanggal dan jam
        $jadwalList = $query->orderBy('tanggal', 'asc')
                            ->orderBy('jam_mulai', 'asc')
                            ->get();

        return view('terapis.dashboard', compact(
            'jadwalList',
            'totalPasienHariIni',
            'pasienSelesai',
            'pasienMenunggu',
            'pasienDitunda',
            'filter',
            'labelFilter'
        ));
    }

    /**
     * Menampilkan form edit untuk perbaikan data (jika salah pencet)
     */
    public function edit($id)
    {
        $jadwal = Jadwal::where('user_id', Auth::id())->findOrFail($id);
        return view('terapis.edit', compact('jadwal'));
    }

    // Method ini diperbarui dengan fitur notifikasi
    public function updateStatus(Request $request, $id)
    {
        // Pastikan jadwal yang diupdate adalah milik terapis yang login
        // Tambahkan with(['terapis', 'pasien']) agar data nama tersedia untuk pesan notifikasi
        $jadwal = Jadwal::with(['terapis', 'pasien'])->where('user_id', Auth::id())->findOrFail($id);

        $request->validate([
            // Tambahkan 'ditunda' ke dalam validasi status
            'status' => 'required|in:terjadwal,selesai,batal,pending,ditunda',
            'catatan' => 'nullable|string'
        ]);

        $jadwal->update([
            'status' => $request->status,
            'catatan' => $request->catatan 
        ]);

        // --- MULAI LOGIKA NOTIFIKASI KE ADMIN ---
        // 1. Cari semua user dengan role 'admin' (hanya kolom minimal)
        $admins = User::role('admin')->select('id', 'name', 'email')->get();

        // 2. Kirim notifikasi ke semua admin yang ditemukan
        if ($admins->count() > 0) {
            // Pastikan Anda sudah membuat file App\Notifications\LaporanTerapisNotification
            Notification::send($admins, new LaporanTerapisNotification($jadwal));
        }
        // --- SELESAI LOGIKA NOTIFIKASI KE ADMIN ---

        return redirect()->route('terapis.dashboard')->with('success', 'Status terapi berhasil diperbarui.');
    }
}