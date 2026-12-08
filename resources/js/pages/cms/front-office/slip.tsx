import { Link } from '@inertiajs/react';
import { Printer, UserPlus } from 'lucide-react';

import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { formatTime } from '@/lib/clinic';
import { formatCurrency, formatLongDate } from '@/lib/utils';
import type { Visit } from '@/types/clinic';

/**
 * Slip antrean: nomor, identitas singkat, dan checklist stasiun yang wajib dilalui peserta MCU.
 * Pelayanan Umum: tujuan Poli Umum dan tarif konsultasi yang dibayar pasien.
 * Tombol cetak memakai dialog cetak browser (bisa ke printer thermal / PDF).
 */
export default function Slip({ visit }: { visit: Visit }) {
    const stations = visit.stations ?? [];

    return (
        <CmsLayout
            title="Slip Antrean"
            description={visit.purpose === 'MCU' ? 'Serahkan slip ini kepada pasien. Stasiun dicentang petugas tiap unit.' : 'Serahkan slip ini kepada pasien. Pasien menunggu dipanggil di Poli Umum.'}
            actions={
                <>
                    <Link href="/cms/front-office/pendaftaran" className={buttonClass.secondary}>
                        <UserPlus size={16} />
                        Pasien berikutnya
                    </Link>
                    <button type="button" onClick={() => window.print()} className={buttonClass.primary}>
                        <Printer size={16} />
                        Cetak slip
                    </button>
                </>
            }
        >
            <div className="mx-auto w-full max-w-sm rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center shadow-sm print:max-w-none print:border-0 print:shadow-none">
                <p className="text-sm font-bold text-navy">KLINIK SAGRAHA HUSADA</p>
                <p className="text-xs text-slate-500">
                    {formatLongDate(visit.visitDate)} · {formatTime(visit.registeredAt)}
                </p>

                <p className="my-4 font-mono text-5xl font-bold tracking-wider text-navy">{visit.queueNumber}</p>

                <p className="font-bold text-navy">{visit.patient.name}</p>
                <p className="text-xs text-slate-500">
                    RM {visit.patient.medicalRecordNumber ?? '-'} · {visit.patient.companyName ?? 'Umum'}
                </p>
                {visit.purpose === 'MCU' ? (
                    <>
                        <p className="mt-2 inline-flex rounded-full bg-primary-soft px-3 py-1 text-xs font-semibold text-primary">
                            MCU {visit.mcuTypeLabel} · {visit.packageName}
                            {visit.includesTreadmill && ' + Treadmill'}
                            {visit.includesVisus && ' + Visus'}
                        </p>
                        {visit.totalPrice !== null && (
                            <p className="mt-1 text-xs text-slate-500">
                                Total {formatCurrency(visit.totalPrice)}
                                {visit.treadmillPrice !== null && ` (treadmill ${formatCurrency(visit.treadmillPrice)})`}
                                {visit.visusPrice !== null && ` (visus ${formatCurrency(visit.visusPrice)})`}
                            </p>
                        )}
                    </>
                ) : (
                    <>
                        <p className="mt-2 inline-flex rounded-full bg-primary-soft px-3 py-1 text-xs font-semibold text-primary">
                            {visit.purposeLabel} · {visit.destinationPoli ?? 'Poli Umum'}
                        </p>
                        {visit.complaint && <p className="mt-2 text-xs text-slate-500">Keluhan: {visit.complaint}</p>}
                        {visit.consultationFee !== null && (
                            <p className="mt-3 border-t border-dashed border-slate-300 pt-3 text-sm text-navy">
                                Tarif konsultasi <span className="font-bold">{formatCurrency(visit.consultationFee)}</span>
                                <span className="block text-xs text-slate-500">Dibayar pasien di Front Office</span>
                            </p>
                        )}
                    </>
                )}

                {stations.length > 0 && (
                    <ol className="mt-5 space-y-2 border-t border-dashed border-slate-300 pt-4 text-left text-sm">
                        {stations.map((station) => (
                            <li key={station.id} className="flex items-center gap-3">
                                <span className="h-4 w-4 shrink-0 rounded border-2 border-slate-400" />
                                <span className="flex-1 font-medium text-navy">
                                    {station.sequence}. {station.label}
                                </span>
                                <span className="text-xs text-slate-500">{station.unit}</span>
                            </li>
                        ))}
                    </ol>
                )}
            </div>
        </CmsLayout>
    );
}
