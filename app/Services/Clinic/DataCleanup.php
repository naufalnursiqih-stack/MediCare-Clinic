<?php

namespace App\Services\Clinic;

use App\Enums\InvoiceStatus;
use App\Models\CertificateHistory;
use App\Models\CompanyInvoice;
use App\Models\ControlSchedule;
use App\Models\PatientPhoto;
use App\Models\PatientVisit;
use App\Models\StationRevision;
use App\Models\WhatsappMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Pembersihan data di aplikasi ini (bukan di backend MEIDAC):
 * - riwayat kunjungan & transaksi satu pasien (dari Sampah Pasien),
 * - pembatalan invoice perusahaan yang belum lunas,
 * - pengosongan semua data uji sebelum klinik mulai beroperasi (perintah artisan).
 */
class DataCleanup
{
    /**
     * Tabel data operasional yang dikosongkan oleh pembersihan total data uji.
     * Pengaturan (Master Consent, add-on paket, harga, arsip paket/perusahaan) tidak ikut dihapus.
     * Sampah Pasien juga tidak: backend belum bisa menghapus pasien, jadi daftar inilah yang menyembunyikannya.
     */
    public const OPERATIONAL_TABLES = [
        'station_attachments', 'station_revisions', 'visit_stations', 'visit_consent_logs', 'visit_consents',
        'mcu_examinations', 'general_consultations', 'fit_to_work_results', 'certificate_histories',
        'control_schedules', 'mcu_batch_participants', 'mcu_batches', 'patient_visits', 'company_invoices',
        'patient_photos', 'document_counters', 'new_patient_entries', 'whatsapp_messages',
    ];

    /**
     * Hapus permanen riwayat kunjungan & transaksi satu pasien di aplikasi ini.
     * Ditolak bila ada kunjungan yang sudah masuk invoice perusahaan (laporan keuangan tidak boleh berubah diam-diam).
     *
     * @return array{visits: int}
     *
     * @throws ValidationException
     */
    public function purgePatient(int $patientId): array
    {
        $invoiced = PatientVisit::query()->where('patient_id', $patientId)->whereNotNull('company_invoice_id')->with('invoice')->get();

        if ($invoiced->isNotEmpty()) {
            $numbers = $invoiced->map(fn (PatientVisit $visit) => $visit->invoice?->number)->filter()->unique()->implode(', ');

            throw ValidationException::withMessages([
                'purge' => "Pasien ini sudah masuk invoice perusahaan ({$numbers}). Batalkan invoice yang belum lunas terlebih dahulu; invoice yang sudah lunas tidak bisa diubah.",
            ]);
        }

        return DB::transaction(function () use ($patientId) {
            $visitIds = PatientVisit::query()->where('patient_id', $patientId)->pluck('id');

            CertificateHistory::query()->whereIn('patient_visit_id', $visitIds)->delete();
            StationRevision::query()->whereIn('patient_visit_id', $visitIds)->delete();
            WhatsappMessage::query()->whereIn('patient_visit_id', $visitIds)->delete();
            ControlSchedule::query()->where('patient_id', $patientId)->delete();
            PatientPhoto::query()->where('patient_id', $patientId)->delete();
            // Hasil penunjang, consent, pemeriksaan, sertifikat ikut terhapus (cascade).
            $visits = PatientVisit::query()->whereIn('id', $visitIds)->delete();

            return ['visits' => $visits];
        });
    }

    /**
     * Batalkan invoice perusahaan yang belum lunas: kunjungannya kembali bisa ditagihkan.
     * Nomor invoice tidak dipakai ulang.
     *
     * @throws ValidationException
     */
    public function cancelInvoice(CompanyInvoice $invoice): int
    {
        return DB::transaction(function () use ($invoice) {
            $locked = CompanyInvoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->status === InvoiceStatus::Paid) {
                throw ValidationException::withMessages(['invoice' => "Invoice {$locked->number} sudah lunas dan tidak bisa dibatalkan."]);
            }

            $released = PatientVisit::query()->where('company_invoice_id', $locked->id)->update(['company_invoice_id' => null]);
            $locked->delete();

            return $released;
        });
    }

    /**
     * Kosongkan semua data operasional (data uji). Hanya lewat perintah artisan.
     *
     * @return array<string, int> jumlah baris per tabel yang dihapus
     */
    public function wipeAll(): array
    {
        $counts = [];

        Schema::withoutForeignKeyConstraints(function () use (&$counts) {
            foreach (self::OPERATIONAL_TABLES as $table) {
                if (Schema::hasTable($table)) {
                    $counts[$table] = DB::table($table)->count();
                    DB::table($table)->delete();
                }
            }
        });

        return $counts;
    }
}
