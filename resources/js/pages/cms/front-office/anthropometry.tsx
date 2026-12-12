import { Link, useForm } from '@inertiajs/react';
import { CheckCircle2, LoaderCircle } from 'lucide-react';
import type { FormEvent } from 'react';

import { AnthropometryFields } from '@/components/cms/anthropometry';
import { QueueNumber } from '@/components/cms/clinic-ui';
import { IdentityGate, visitIdentity } from '@/components/cms/identity-gate';
import { Panel } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { genderLabel } from '@/lib/clinic';
import type { Measurements, Visit } from '@/types/clinic';

type AnthropometryPageProps = {
    visit: Visit;
    photo?: string | null;
    measurements: Measurements & { heightFromPrevious: boolean };
};

/** Antropometri peserta yang belum diukur saat registrasi (mis. check-in rombongan). */
export default function AnthropometryPage({ visit, photo, measurements }: AnthropometryPageProps) {
    const { heightFromPrevious, ...initial } = measurements;
    const form = useForm<Measurements>(initial);

    /** next = langsung buka pasien berikutnya yang belum diukur. */
    function save(next: boolean) {
        form.transform((data) => ({ ...data, next }));
        form.put(`/cms/front-office/antrian/${visit.id}/antropometri`);
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        save(true);
    }

    return (
        <CmsLayout title="Antropometri & Tanda Vital" description="Diukur di Front Office, hasilnya dibaca dokter Poli MCU.">
            <IdentityGate identity={visitIdentity(visit, photo)} confirmKey={`vitals:${visit.id}`}>
                <form onSubmit={handleSubmit} className="max-w-4xl">
                    <Panel>
                        <div className="mb-5 flex flex-wrap items-center gap-3">
                            <QueueNumber value={visit.queueNumber} />
                            <div>
                                <p className="font-bold text-navy">{visit.patient.name}</p>
                                <p className="text-xs text-slate-500">
                                    RM {visit.patient.medicalRecordNumber ?? '-'} · {visit.patient.age ?? '-'} th · {genderLabel(visit.patient.gender)} · {visit.patient.companyName ?? 'Umum'}
                                </p>
                            </div>
                        </div>

                        <AnthropometryFields
                            data={form.data}
                            errors={form.errors}
                            onChange={(field, value) => form.setData(field, value)}
                            gender={visit.patient.gender}
                            heightFromPrevious={heightFromPrevious}
                        />

                        <div className="mt-6 flex flex-col gap-3 sm:flex-row">
                            <button type="submit" disabled={form.processing} className={buttonClass.primary}>
                                {form.processing ? <LoaderCircle size={16} className="animate-spin" /> : <CheckCircle2 size={16} />}
                                Simpan & ukur berikutnya
                            </button>
                            <button type="button" disabled={form.processing} onClick={() => save(false)} className={buttonClass.secondary}>
                                Simpan & ke antrean
                            </button>
                            <Link href="/cms/front-office/antrian" className={buttonClass.secondary}>
                                Batal
                            </Link>
                        </div>
                    </Panel>
                </form>
            </IdentityGate>
        </CmsLayout>
    );
}
