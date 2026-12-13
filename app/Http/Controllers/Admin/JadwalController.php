<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Jadwal;
use App\Models\Pasien;
use App\Models\User;
use App\Models\JenisTerapi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;
// PENTING: Import Kedua Class Notifikasi
use App\Notifications\JadwalBaruNotification;
use App\Notifications\JadwalUpdateNotification;

class JadwalController extends Controller
{
    /**
     * Menampilkan daftar jadwal 
     */
    public function index(Request $request)
    {
        // Ambil input pencarian dan filter
        $search = $request->input('search');
        $filter = $request->input('filter'); 

        // Query Dasar
        $query = Jadwal::with(['pasien:id,nama,no_rm', 'terapis:id,name']);

        // 1. LOGIKA PENCARIAN
        if ($search) {
            $query->where(function($q) use ($search) {
                $q->whereHas('pasien', function ($subQ) use ($search) {
                    $subQ->where('nama', 'like', "%{$search}%");
                })
                ->orWhere('jenis_terapi', 'like', "%{$search}%");
            });
        }

        // 2. Logika Filter Waktu (gunakan where/whereBetween langsung agar index tanggal terpakai)
        switch ($filter) {
            case 'hari_ini':
                $query->where('tanggal', Carbon::today()->toDateString());
                break;
            case 'minggu_ini': // Seminggu ke belakang (Last 7 Days)
                $query->whereBetween('tanggal', [
                    Carbon::today()->subDays(7)->toDateString(),
                    Carbon::today()->toDateString(),
                ]);
                break;
            case 'bulan_ini': // Bulan ini (Current Month)
                $query->whereBetween('tanggal', [
                    Carbon::now()->startOfMonth()->toDateString(),
                    Carbon::now()->endOfMonth()->toDateString(),
                ]);
                break;
            case 'bulan_lalu': // Bulan kemarin (Last Month)
                $lastMonth = Carbon::now()->subMonth();
                $query->whereBetween('tanggal', [
                    $lastMonth->copy()->startOfMonth()->toDateString(),
                    $lastMonth->copy()->endOfMonth()->toDateString(),
                ]);
                break;
            case '6_bulan': // 6 Bulan terakhir
                $query->whereBetween('tanggal', [
                    Carbon::today()->subMonths(6)->toDateString(),
                    Carbon::today()->toDateString(),
                ]);
                break;
        }

        // 3. Logika Pengurutan (Sorting)
        if ($filter == 'terlama') {
            $query->orderBy('tanggal', 'asc')->orderBy('jam_mulai', 'asc');
        } else {
            $query->orderBy('tanggal', 'desc')->orderBy('jam_mulai', 'asc');
        }

        // Eksekusi Pagination
        $jadwals = $query->paginate(10)->withQueryString();

        return view('admin.jadwal.index', compact('jadwals'));
    }

    public function create()
    {
        return view('admin.jadwal.create', $this->getFormOptions());
    }

   public function store(Request $request)
    {
        $request->validate([
            'pasien_id' => 'required|exists:pasiens,id',
            'user_id' => 'required|exists:users,id',
            'jenis_terapi' => 'required|string',
            'tanggal' => 'required|date',
            'jam_mulai' => 'required|date_format:H:i',
            'jam_selesai' => 'required|date_format:H:i|after:jam_mulai',
            'ruangan' => 'nullable|string', 
            'generate_bulan' => 'nullable|boolean',
        ]);

        try {
            $tanggal = Carbon::parse($request->tanggal);
            $jamMulai = $request->jam_mulai;
            $jamSelesai = $request->jam_selesai;
            $totalPertemuan = $request->generate_bulan ? 8 : 1;

            // Susun seluruh tanggal pertemuan terlebih dahulu agar cek bentrok cukup 1-2 query
            $dateStrings = [];
            for ($i = 0; $i < $totalPertemuan; $i++) {
                $dateStrings[] = $tanggal->toDateString();
                if ($request->generate_bulan) {
                    $tanggal->addDays(3);
                    if ($tanggal->isSunday()) {
                        $tanggal->addDay();
                    }
                }
            }

            // 1. CEK BENTROK TERAPIS (1 query untuk semua tanggal)
            $bentrokTerapisDate = Jadwal::where('user_id', $request->user_id)
                ->whereIn('tanggal', $dateStrings)
                ->where('status', '!=', 'batal')
                ->where('jam_mulai', '<', $jamSelesai)
                ->where('jam_selesai', '>', $jamMulai)
                ->orderBy('tanggal')
                ->value('tanggal');

            if ($bentrokTerapisDate) {
                return back()->withInput()->withErrors([
                    'user_id' => 'Terapis sudah ada jadwal lain pada tanggal ' . Carbon::parse($bentrokTerapisDate)->format('d-m-Y') . ' di jam tersebut.',
                ]);
            }

            // 2. CEK BENTROK RUANGAN (1 query untuk semua tanggal)
            if ($request->filled('ruangan')) {
                $bentrokRuanganDate = Jadwal::where('ruangan', $request->ruangan)
                    ->whereIn('tanggal', $dateStrings)
                    ->where('status', '!=', 'batal')
                    ->where('jam_mulai', '<', $jamSelesai)
                    ->where('jam_selesai', '>', $jamMulai)
                    ->orderBy('tanggal')
                    ->value('tanggal');

                if ($bentrokRuanganDate) {
                    return back()->withInput()->withErrors([
                        'ruangan' => "Ruangan '$request->ruangan' sudah terpakai pada tanggal " . Carbon::parse($bentrokRuanganDate)->format('d-m-Y') . ' jam segitu. Harap pilih ruangan lain.',
                    ]);
                }
            }

            // Ambil data terapis & pasien sekali saja di luar loop
            $terapis = User::select('id', 'name')->find($request->user_id);
            $pasien = Pasien::select('id', 'nama')->find($request->pasien_id);

            DB::beginTransaction();

            foreach ($dateStrings as $tanggalFormat) {
                $jadwalBaru = Jadwal::create([
                    'pasien_id' => $request->pasien_id,
                    'user_id' => $request->user_id,
                    'jenis_terapi' => $request->jenis_terapi,
                    'tanggal' => $tanggalFormat,
                    'jam_mulai' => $jamMulai,
                    'jam_selesai' => $jamSelesai,
                    'ruangan' => $request->ruangan,
                    'status' => 'terjadwal',
                ]);

                if ($terapis) {
                    // Tempel relasi pasien yang sudah diambil agar Notification tidak memicu query lazy-load
                    $jadwalBaru->setRelation('pasien', $pasien);
                    $terapis->notify(new JadwalBaruNotification($jadwalBaru));
                }
            }

            DB::commit();
            return redirect()->route('admin.jadwal.index')->with('success', 'Jadwal berhasil dibuat (' . $totalPertemuan . ' sesi).');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withErrors(['error' => 'Terjadi kesalahan sistem: ' . $e->getMessage()]);
        }
    }


    public function edit($id)
    {
        $jadwal = Jadwal::findOrFail($id);

        return view('admin.jadwal.edit', array_merge(
            ['jadwal' => $jadwal],
            $this->getFormOptions()
        ));
    }

    /**
     * Memperbarui jadwal dengan validasi bentrok & waktu yang ketat
     */
    public function update(Request $request, $id)
    {
        $jadwal = Jadwal::findOrFail($id);

        $request->validate([
            'pasien_id' => 'required|exists:pasiens,id',
            'user_id' => 'required|exists:users,id',
            'jenis_terapi' => 'required|string',
            'tanggal' => 'required|date',
            'jam_mulai' => 'required|date_format:H:i',
            'jam_selesai' => 'required|date_format:H:i|after:jam_mulai',
            'ruangan' => 'nullable|string',
            'status' => 'required|in:terjadwal,selesai,batal,pending',
        ]);

        $waktuJadwal = Carbon::parse($request->tanggal . ' ' . $request->jam_mulai);
        
        // 1. Cek Masa Lalu
        if ($waktuJadwal->isPast() && $request->status == 'terjadwal') {
             // Izinkan edit jika hanya mengubah status (bukan mengubah jam jadi masa lalu)
        }

        // ---------------------------------------------------------
        // 2. CEK BENTROK TERAPIS
        // ---------------------------------------------------------
        $bentrokTerapis = Jadwal::where('user_id', $request->user_id)
            ->where('tanggal', $request->tanggal)
            ->where('id', '!=', $id)            // Abaikan diri sendiri
            ->where('status', '!=', 'batal')    // Abaikan jadwal batal
            ->where(function ($query) use ($request) {
                $query->where('jam_mulai', '<', $request->jam_selesai)
                      ->where('jam_selesai', '>', $request->jam_mulai);
            })
            ->exists();

        if ($bentrokTerapis) {
            return back()->withInput()->withErrors(['user_id' => "Jadwal bentrok! Terapis ini sibuk di jam tersebut."]);
        }

        // ---------------------------------------------------------
        // 3. CEK BENTROK RUANGAN (BARU)
        // ---------------------------------------------------------
        if ($request->filled('ruangan')) {
            $bentrokRuangan = Jadwal::where('ruangan', $request->ruangan)
                ->where('tanggal', $request->tanggal)
                ->where('id', '!=', $id)            // Abaikan diri sendiri
                ->where('status', '!=', 'batal')
                ->where(function ($query) use ($request) {
                    $query->where('jam_mulai', '<', $request->jam_selesai)
                          ->where('jam_selesai', '>', $request->jam_mulai);
                })
                ->exists();

            if ($bentrokRuangan) {
                return back()->withInput()->withErrors(['ruangan' => "Ruangan '$request->ruangan' sudah dipakai oleh sesi lain di jam tersebut."]);
            }
        }

        // Update
        $jadwal->update([
            'pasien_id' => $request->pasien_id,
            'user_id' => $request->user_id,
            'jenis_terapi' => $request->jenis_terapi,
            'tanggal' => $request->tanggal,
            'jam_mulai' => $request->jam_mulai,
            'jam_selesai' => $request->jam_selesai,
            'ruangan' => $request->ruangan,
            'status' => $request->status,
        ]);

        // Notifikasi Update
        $terapis = User::select('id', 'name')->find($request->user_id);
        if ($terapis) {
            $jadwal->loadMissing('pasien:id,nama');
            $terapis->notify(new JadwalUpdateNotification($jadwal));
        }

        return redirect()->route('admin.jadwal.index')->with('success', 'Jadwal berhasil diperbarui.');
    }


    public function destroy($id)
    {
        $jadwal = Jadwal::findOrFail($id);
        $jadwal->delete();

        return redirect()->back()->with('success', 'Jadwal berhasil dihapus.');
    }

   public function cetak($id)
    {
        // 1. Ambil jadwal yang diklik sebagai acuan
        $jadwalDipilih = Jadwal::with(['pasien', 'terapis'])->findOrFail($id);
        
        $tanggalAcuan = \Carbon\Carbon::parse($jadwalDipilih->tanggal);

        // 2. LOGIKA BARU: SMART RANGE
        $startDate = $tanggalAcuan->copy()->subMonth()->startOfMonth(); // Awal bulan lalu
        $endDate   = $tanggalAcuan->copy()->addMonth()->endOfMonth();   // Akhir bulan depan

        $listJadwal = Jadwal::with(['pasien', 'terapis'])
            ->where('pasien_id', $jadwalDipilih->pasien_id) // Hanya pasien ini
            ->where('jenis_terapi', $jadwalDipilih->jenis_terapi) // Hanya jenis terapi ini
            ->whereBetween('tanggal', [$startDate, $endDate]) // Rentang waktu fleksibel
            ->where('status', '!=', 'batal') // Opsional: Jangan cetak yang batal
            ->orderBy('tanggal', 'asc')
            ->get();

        // 3. GENERATE LABEL PERIODE DINAMIS
        if ($listJadwal->count() > 0) {
            $firstDate = \Carbon\Carbon::parse($listJadwal->first()->tanggal);
            $lastDate  = \Carbon\Carbon::parse($listJadwal->last()->tanggal);

            if ($firstDate->format('F Y') == $lastDate->format('F Y')) {
                // Jika bulan dan tahun sama: "Januari 2026"
                $periodeLabel = $firstDate->translatedFormat('F Y');
            } elseif ($firstDate->year == $lastDate->year) {
                // Jika tahun sama beda bulan: "Januari - Februari 2026"
                $periodeLabel = $firstDate->translatedFormat('F') . ' - ' . $lastDate->translatedFormat('F Y');
            } else {
                // Jika beda tahun: "Desember 2025 - Januari 2026"
                $periodeLabel = $firstDate->translatedFormat('F Y') . ' - ' . $lastDate->translatedFormat('F Y');
            }
        } else {
            $periodeLabel = $tanggalAcuan->translatedFormat('F Y');
        }

        // 4. Siapkan data
        $data = [
            'pasien' => $jadwalDipilih->pasien,
            'terapis' => $jadwalDipilih->terapis,
            'jenis_terapi' => $jadwalDipilih->jenis_terapi,
            'periode' => $periodeLabel, // Label periode otomatis
            'listJadwal' => $listJadwal
        ];

        $pdf = Pdf::loadView('admin.jadwal.pdf', $data);
        $pdf->setPaper('a4', 'portrait'); 
        return $pdf->stream('Jadwal-Terapi-' . $jadwalDipilih->pasien->no_rm . '.pdf');
    }

    /**
     * Ambil opsi dropdown form jadwal dengan kolom minimal saja.
     */
    private function getFormOptions(): array
    {
        return [
            'pasiens' => Pasien::select('id', 'nama', 'no_rm')->orderBy('nama')->get(),
            'terapis' => User::role('terapis')->select('id', 'name', 'spesialisasi')->orderBy('name')->get(),
            'jenisTerapis' => JenisTerapi::select('id', 'nama_terapi')->orderBy('nama_terapi')->get(),
        ];
    }

    
}