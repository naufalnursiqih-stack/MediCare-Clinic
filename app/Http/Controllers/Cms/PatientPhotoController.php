<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Models\PatientPhoto;
use App\Support\ApiSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Foto wajah pasien yang diambil petugas dari kamera (Front Office / Poli MCU).
 */
class PatientPhotoController extends Controller
{
    public function store(Request $request, int $patient, ApiSession $session): RedirectResponse
    {
        $data = $request->validate(['photo' => PatientPhoto::rules()], ['photo.max' => 'Ukuran foto terlalu besar.']);

        PatientPhoto::store($patient, $data['photo'], $session->name('cms'));
        Inertia::flash('success', 'Foto pasien disimpan.');

        return back();
    }
}
