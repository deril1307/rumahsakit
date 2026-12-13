<?php

namespace App\Http\Controllers;

use App\Models\Jadwal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class NotifikasiController extends Controller
{
    /**
     * Tandai notifikasi sebagai sudah dibaca dan arahkan ke halaman tujuan.
     */
    public function baca(string $id): RedirectResponse
    {
        $notif = Auth::user()->notifications()->find($id);

        if (! $notif) {
            return back();
        }

        $notif->markAsRead();

        $jadwalId = $notif->data['jadwal_id'] ?? null;
        $urlTujuan = $notif->data['url'] ?? route('dashboard');

        if ($jadwalId && ! Jadwal::whereKey($jadwalId)->exists()) {
            return redirect()->route('dashboard')
                ->with('error', 'Maaf, Pasien tidak tersedia (Data jadwal telah dihapus oleh Admin).');
        }

        return redirect($urlTujuan);
    }
}
