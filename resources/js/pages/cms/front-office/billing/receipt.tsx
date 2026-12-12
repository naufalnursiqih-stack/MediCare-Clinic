import { Link } from '@inertiajs/react';
import { Printer } from 'lucide-react';

import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { rupiahInWords } from '@/lib/clinic';
import { formatCurrency, formatDateTime } from '@/lib/utils';

import type { PatientBill } from './patients';

type ReceiptProps = {
    receipt: PatientBill & { lines: { description: string; amount: number }[]; paidBy: string | null };
};

/** Kwitansi pembayaran pasien siap cetak. Nomor dan terbilang dibuat otomatis. */
export default function Receipt({ receipt }: ReceiptProps) {
    return (
        <CmsLayout
            title={`Kwitansi ${receipt.receiptNumber}`}
            actions={
                <>
                    <Link href="/cms/front-office/billing/pasien" className={buttonClass.secondary}>
                        Kembali
                    </Link>
                    <button type="button" onClick={() => window.print()} className={buttonClass.primary}>
                        <Printer size={16} />
                        Cetak / PDF
                    </button>
                </>
            }
        >
            <article className="mx-auto max-w-[210mm] bg-white p-6 text-sm text-slate-800 shadow-md sm:p-12 print:max-w-none print:p-0 print:shadow-none">
                <header className="flex flex-wrap items-start justify-between gap-4 border-b-4 border-double border-slate-800 pb-4">
                    <div className="flex items-center gap-4">
                        <img src="/images/logo-klinika-medika-utama.png" alt="Klinik Klinika Medika Utama" className="h-12 w-auto sm:h-14" />
                        <div>
                            <p className="font-bold text-navy">KLINIK KLINIKA MEDIKA UTAMA</p>
                            <p className="text-xs text-slate-500">Layanan Medical Check Up & Kesehatan Kerja</p>
                        </div>
                    </div>
                    <div className="sm:text-right">
                        <p className="text-2xl font-bold tracking-wide text-navy">KWITANSI</p>
                        <p className="font-mono text-xs">{receipt.receiptNumber}</p>
                    </div>
                </header>

                <dl className="mt-5 grid gap-x-6 gap-y-2 sm:grid-cols-2">
                    <div>
                        <dt className="text-xs text-slate-500">Telah terima dari</dt>
                        <dd className="font-bold text-navy">{receipt.patientName}</dd>
                        {receipt.medicalRecordNumber && <dd className="text-xs text-slate-500">No. RM {receipt.medicalRecordNumber}</dd>}
                    </div>
                    <div className="sm:text-right">
                        <dt className="text-xs text-slate-500">Tanggal bayar</dt>
                        <dd className="font-semibold">{formatDateTime(receipt.paidAt)}</dd>
                        <dd className="text-xs text-slate-500">Cara bayar: {receipt.paymentMethod}</dd>
                    </div>
                </dl>

                <table className="mt-6 w-full text-left">
                    <thead>
                        <tr className="border-y border-slate-300 text-xs text-slate-500 uppercase">
                            <th className="py-2">Untuk pembayaran</th>
                            <th className="py-2 text-right">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {receipt.lines.map((line) => (
                            <tr key={line.description}>
                                <td className="py-2">{line.description}</td>
                                <td className="py-2 text-right">{formatCurrency(line.amount)}</td>
                            </tr>
                        ))}
                        <tr className="border-t-2 border-slate-800 font-bold">
                            <td className="py-2">Total</td>
                            <td className="py-2 text-right">{formatCurrency(receipt.total)}</td>
                        </tr>
                    </tbody>
                </table>

                <p className="mt-3 text-xs text-slate-600 italic">Terbilang: {rupiahInWords(receipt.total)}</p>

                {receipt.companyCovered.length > 0 && (
                    <div className="mt-5 rounded-lg border border-slate-300 px-4 py-3 text-xs">
                        <p className="font-semibold text-navy">Catatan: layanan berikut ditanggung perusahaan (tidak termasuk kwitansi ini)</p>
                        <ul className="mt-1 list-disc space-y-0.5 pl-4 text-slate-600">
                            {receipt.companyCovered.map((visit, index) => (
                                <li key={index}>
                                    {visit.service} · {visit.companyName ?? 'Perusahaan'} · {formatCurrency(visit.total)}
                                    {visit.invoiceNumber ? ` · invoice ${visit.invoiceNumber}` : ''}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <footer className="mt-10 flex items-end justify-between gap-6">
                    <p className="text-xs text-slate-500">Kwitansi ini sah sebagai bukti pembayaran.</p>
                    <div className="text-center text-xs">
                        <p>Kasir,</p>
                        <div className="h-16" />
                        <p className="font-bold text-navy">{receipt.paidBy ?? 'Klinik Klinika Medika Utama'}</p>
                    </div>
                </footer>
            </article>
        </CmsLayout>
    );
}
