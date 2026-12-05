import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

import BackLink from '@/components/back-link';
import { findConsentDocument } from '@/data/consent-documents';
import ConsentLayout from '@/layouts/consent-layout';
import PatientLayout from '@/layouts/patient-layout';
import { withVisitId } from '@/lib/utils';
import type { ConsentDocumentKey } from '@/types';

type ConsentDocumentPageProps = {
    document: ConsentDocumentKey;
    visitId: string | null;
};

/** Halaman baca dokumen persetujuan: `/consent/mcu`, `/consent/hiv`, `/consent/narkoba`, `/consent/umum`. */
export default function ConsentDocumentPage({ document: documentKey, visitId }: ConsentDocumentPageProps) {
    const document = findConsentDocument(documentKey);
    const backUrl = withVisitId('/consent', visitId);

    return (
        <PatientLayout className="bg-slate-50 px-4 py-8 sm:px-6 sm:py-12">
            <Head title={document.pageTitle} />

            <div className="mx-auto w-full max-w-3xl">
                <BackLink href={backUrl} className="mb-8 text-slate-500 hover:text-ink">
                    Kembali ke halaman persetujuan
                </BackLink>

                <header className="mb-8">
                    <p className="text-sm font-semibold tracking-wide text-ink">{document.label}</p>
                    <h1 className="mt-2 text-2xl font-bold text-slate-900 sm:text-3xl">{document.pageTitle}</h1>
                    <p className="mt-3 text-sm leading-6 text-slate-600">{document.intro}</p>
                </header>

                <article className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
                    <div className="mb-6 border-b border-slate-200 pb-5">
                        <h2 className="text-center text-base font-bold tracking-wide text-slate-900 uppercase">
                            {document.documentTitle}
                        </h2>

                        {document.preamble && (
                            <p className="mt-5 text-justify text-sm leading-7 text-slate-700">{document.preamble}</p>
                        )}
                    </div>

                    {document.numbered ? (
                        <ol className="list-decimal space-y-6 pl-5 text-justify text-sm leading-7 text-slate-700">
                            {document.clauses.map((clause) => (
                                <li key={clause} className="pl-2">
                                    {clause}
                                </li>
                            ))}
                        </ol>
                    ) : (
                        <div className="space-y-5 text-justify text-sm leading-7 text-slate-700">
                            {document.clauses.map((clause) => (
                                <p key={clause}>{clause}</p>
                            ))}
                        </div>
                    )}

                    {document.closing && (
                        <p className="mt-8 border-t border-slate-200 pt-6 text-justify text-sm leading-7 text-slate-700">
                            {document.closing}
                        </p>
                    )}

                    <div className="mt-8 rounded-xl bg-blue-50 p-4">
                        <p className="text-sm leading-6 text-ink">{document.note}</p>
                    </div>
                </article>

                <div className="mt-6 flex justify-end">
                    <Link
                        href={backUrl}
                        className="inline-flex items-center justify-center rounded-xl bg-ink px-6 py-3 text-sm font-semibold text-white transition hover:bg-ink-dark"
                    >
                        Kembali dan tentukan pilihan
                    </Link>
                </div>
            </div>
        </PatientLayout>
    );
}

ConsentDocumentPage.layout = (page: ReactNode) => <ConsentLayout>{page}</ConsentLayout>;
