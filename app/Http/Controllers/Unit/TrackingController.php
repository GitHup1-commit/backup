<?php

namespace App\Http\Controllers\Unit;

use App\Http\Controllers\Controller;
use App\Support\Unit\DataPermohonan;

class TrackingController extends Controller
{
    /**
     * Tracking Permohonan.
     * Tanpa parameter id, ditampilkan permohonan terbaru milik pengguna.
     */
    public function show(?int $id = null)
    {
        $id ??= DataPermohonan::terbaru();

        if ($id === null) {
            return redirect()
                ->route('unit.permohonan.create')
                ->with('info', 'Belum ada permohonan untuk dilacak. Silakan buat permohonan terlebih dahulu.');
        }

        $tracking = DataPermohonan::tracking($id);

        abort_if($tracking === null, 404);

        return view('unit.tracking.show', $tracking);
    }
}
