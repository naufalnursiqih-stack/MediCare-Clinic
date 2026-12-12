<?php

namespace App\Http\Controllers\Cms\Units;

use App\Enums\StaffRole;
use App\Enums\UnitPosition;
use App\Models\StationAttachment;
use App\Models\VisitStation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * File hasil pemeriksaan unit (foto JPG/PNG atau PDF): diunggah nakes satu per satu,
 * dibuka dokter pembaca, Poli MCU, dan Super User.
 */
class AttachmentController extends UnitController
{
    private const MAX_FILES_PER_STATION = 10;

    public function store(Request $request, VisitStation $station): RedirectResponse
    {
        $this->authorizeStation($station, UnitPosition::Nurse);
        $station->load('visit.fitToWork');
        // Saat revisi, file baru boleh ditambahkan; file lama tidak dihapus agar riwayat tetap ada.
        abort_unless($this->isEditableByNurse($station) || $this->isRevisableByNurse($station), 403, 'Hasil ini sudah dibaca dokter atau resume sudah diputuskan.');

        $request->validate([
            'file' => ['required', 'file', 'mimetypes:'.implode(',', StationAttachment::MIME_TYPES), 'max:'.(StationAttachment::MAX_BYTES / 1024)],
        ], [
            'file.mimetypes' => 'File harus berupa foto (JPG/PNG) atau PDF.',
            'file.max' => 'Ukuran file maksimal '.(StationAttachment::MAX_BYTES / 1024 / 1024).' MB.',
        ]);

        if ($station->attachments()->count() >= self::MAX_FILES_PER_STATION) {
            throw ValidationException::withMessages(['file' => 'Maksimal '.self::MAX_FILES_PER_STATION.' file per pemeriksaan.']);
        }

        $file = $request->file('file');

        $station->attachments()->create([
            'file_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'content' => base64_encode((string) file_get_contents($file->getRealPath())),
            'uploaded_by' => $this->session->name('cms'),
        ]);

        if ($station->started_at === null) {
            $station->update(['started_at' => now()]);
        }

        Inertia::flash('success', 'File '.$file->getClientOriginalName().' diunggah.');

        return back();
    }

    public function destroy(StationAttachment $attachment): RedirectResponse
    {
        $station = $attachment->station()->with('visit.fitToWork')->firstOrFail();
        $this->authorizeStation($station, UnitPosition::Nurse);
        abort_unless($this->isEditableByNurse($station), 403, 'Hasil ini sudah dibaca dokter atau resume sudah diputuskan.');

        $attachment->delete();
        Inertia::flash('success', 'File '.$attachment->file_name.' dihapus.');

        return back();
    }

    /**
     * Tampilkan file di browser (foto/PDF). Poli MCU & Super User boleh membuka semua unit.
     */
    public function show(StationAttachment $attachment): Response
    {
        $station = $attachment->station;
        $canOpen = in_array($this->staff->role(), [StaffRole::SuperUser, StaffRole::PoliMcu], true)
            || $this->staff->canHandle($station->station, UnitPosition::Nurse)
            || $this->staff->canHandle($station->station, UnitPosition::Doctor);

        abort_unless($canOpen, 403);

        return response(base64_decode($attachment->content), 200, [
            'Content-Type' => $attachment->mime_type,
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_INLINE,
                str_replace(['/', '\\'], '-', $attachment->file_name),
                str_replace(['/', '\\', '%'], '-', Str::ascii($attachment->file_name)),
            ),
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
