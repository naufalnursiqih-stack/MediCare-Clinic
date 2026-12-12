import { Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, Printer, XCircle } from 'lucide-react';

import { useCanManageInvoices } from '@/hooks/use-staff-access';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { formatPeriod, rupiahInWords } from '@/lib/clinic';
import { formatCurrency, formatLongDate } from '@/lib/utils';

type InvoiceItem = {
    date: string;
    patientName: string | null;
    medicalRecordNumber: string | null;
    purpose: string;
    service: string;
    treadmill: string | null;
    price: number;
    /** Alasan perubahan harga oleh FO (FO-4). */
    note?: string | null;
};

type InvoiceProps = {
    invoice: {
        /** Tidak ada pada pratinjau. */
        id?: number;
        /** null pada pratinjau: nomor baru diberikan saat diterbitkan. */
        number: string | null;
        companyId: number;
        companyName: string;
        period: string;
        lines: { description: string; quantity: number; price: number }[];
        /** Rincian per kunjungan. */
        items: InvoiceItem[];
        participants: number;
        total: number;
        issuedAt: string;
        dueAt: string;
        status: 'ISSUED' | 'PAID' | 'OVERDUE' | null;
    };
    /** true = pratinjau sebelum diterbitkan (belum bernomor). */
    isPreview: boolean;
};

/** Invoice perusahaan siap cetak. Nomor, rincian per paket, dan terbilang dibuat otomatis. */
export default function Invoice({ invoice, isPreview }: InvoiceProps) {
    const issue = useForm({ company_ids: [invoice.companyId], period: invoice.period });
    const canManageInvoices = useCanManageInvoices();

    return (
        <CmsLayout
            title={isPreview ? 'Pratinjau Invoice' : `Invoice ${invoice.number}`}
            description={isPreview ? 'Periksa rincian sebelum diterbitkan. Nomor invoice diberikan saat diterbitkan.' : undefined}
            actions={
                <>
                    <Link href="/cms/front-office/billing" className={buttonClass.secondary}>
                        Kembali
                    </Link>
                    <button type="button" onClick={() => window.print()} className={buttonClass.secondary}>
                        <Printer size={16} />
                        Cetak / PDF
                    </button>
                    {!isPreview && canManageInvoices && invoice.status !== 'PAID' && (
                        <button
                            type="button"
                            onClick={() =>
                                window.confirm(`Batalkan invoice ${invoice.number}?\n\nKunjungan di invoice ini kembali bisa ditagihkan. Nomor invoice tidak dipakai ulang. Invoice yang sudah lunas tidak bisa dibatalkan.`) &&
                                router.delete(`/cms/front-office/billing/${invoice.id}`)
                            }
                            className={buttonClass.danger}
                        >
                            <XCircle size={16} />
                            Batalkan invoice
                        </button>
                    )}
                    {isPreview && canManageInvoices && (
                        <button type="button" disabled={issue.processing} onClick={() => issue.post('/cms/front-office/billing')} className={buttonClass.primary}>
                            <CheckCircle2 size={16} />
                            Terbitkan invoice
                        </button>
                    )}
                </>
            }
        >
            <article className="mx-auto max-w-[210mm] bg-white p-8 text-sm text-slate-800 shadow-md sm:p-12 print:max-w-none print:p-0 print:shadow-none">
                <header className="flex items-start justify-between gap-6 border-b-4 border-double border-slate-800 pb-4">
                    <div className="flex items-center gap-4">
                        <img src="/images/logo-klinika-medika-utama.png" alt="Klinik Klinika Medika Utama" className="h-14 w-auto" />
                        <div>
                            <p className="font-bold text-navy">KLINIK KLINIKA MEDIKA UTAMA</p>
                            <p className="text-xs text-slate-500">Layanan Medical Check Up & Kesehatan Kerja</p>
                        </div>
                    </div>
                    <div className="text-right">
                        <p className="text-2xl font-bold tracking-wide text-navy">INVOICE</p>
                        <p className="font-mono text-xs">{invoice.number ?? 'Nomor diberikan saat diterbitkan'}</p>
                    </div>
                </header>

                <div className="mt-5 flex justify-between gap-6">
                    <div>
                        <p className="text-xs text-slate-500">Ditagihkan kepada</p>
                        <p className="font-bold text-navy">{invoice.companyName}</p>
                    </div>
                    <dl className="text-right text-xs">
                        <div>
                            <dt className="inline text-slate-500">Periode </dt>
                            <dd className="inline font-semibold">{formatPeriod(invoice.period)}</dd>
                        </div>
                        <div>
                            <dt className="inline text-slate-500">Tanggal </dt>
                            <dd className="inline font-semibold">{formatLongDate(invoice.issuedAt)}</dd>
                        </div>
                        <div>
                            <dt className="inline text-slate-500">Jatuh tempo </dt>
                            <dd className="inline font-semibold">{formatLongDate(invoice.dueAt)}</dd>
                        </div>
                    </dl>
                </div>

                <table className="mt-6 w-full text-left">
                    <thead>
                        <tr className="border-y border-slate-300 text-xs text-slate-500 uppercase">
                            <th className="py-2">Uraian</th>
                            <th className="py-2 text-right">Qty</th>
                            <th className="py-2 text-right">Harga</th>
                            <th className="py-2 text-right">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {invoice.lines.map((line) => (
                            <tr key={`${line.description}-${line.price}`}>
                                <td className="py-2">{line.description}</td>
                                <td className="py-2 text-right">{line.quantity}</td>
                                <td className="py-2 text-right">{formatCurrency(line.price)}</td>
                                <td className="py-2 text-right">{formatCurrency(line.quantity * line.price)}</td>
                            </tr>
                        ))}
                        <tr className="border-t-2 border-slate-800 font-bold">
                            <td className="py-2" colSpan={3}>
                                Total
                            </td>
                            <td className="py-2 text-right">{formatCurrency(invoice.total)}</td>
                        </tr>
                    </tbody>
                </table>

                <p className="mt-3 text-xs text-slate-600 italic">Terbilang: {rupiahInWords(invoice.total)}</p>

                {invoice.items.length > 0 && (
                    <section className="mt-8 break-inside-auto">
                        <p className="mb-2 text-xs font-bold tracking-wide text-navy uppercase">Rincian pasien ({invoice.items.length} kunjungan)</p>
                        <table className="w-full text-left text-xs">
                            <thead>
                                <tr className="border-y border-slate-300 text-[11px] text-slate-500 uppercase">
                                    <th className="py-1.5 pr-2">No</th>
                                    <th className="py-1.5 pr-2">Tanggal</th>
                                    <th className="py-1.5 pr-2">Nama pasien</th>
                                    <th className="py-1.5 pr-2">Jenis</th>
                                    <th className="py-1.5 pr-2">Tujuan</th>
                                    <th className="py-1.5 pr-2">Treadmill</th>
                                    <th className="py-1.5 text-right">Harga</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {invoice.items.map((item, index) => (
                                    <tr key={index} className="break-inside-avoid">
                                        <td className="py-1.5 pr-2 text-slate-500">{index + 1}</td>
                                        <td className="py-1.5 pr-2 whitespace-nowrap">{formatLongDate(item.date)}</td>
                                        <td className="py-1.5 pr-2">
                                            <p className="font-semibold">{item.patientName ?? '-'}</p>
                                            {item.medicalRecordNumber && <p className="text-[11px] text-slate-500">{item.medicalRecordNumber}</p>}
                                        </td>
                                        <td className="py-1.5 pr-2">{item.purpose}</td>
                                        <td className="py-1.5 pr-2">
                                            {item.service}
                                            {item.note && <span className="block text-xs text-slate-500 italic">Harga khusus: {item.note}</span>}
                                        </td>
                                        <td className="py-1.5 pr-2">{item.treadmill ?? '-'}</td>
                                        <td className="py-1.5 text-right whitespace-nowrap">{formatCurrency(item.price)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </section>
                )}

                <footer className="mt-10 flex items-end justify-between">
                    <p className="text-xs text-slate-500">Jumlah kunjungan ditagihkan: {invoice.participants}</p>
                    <div className="text-center text-xs">
                        <p>Hormat kami,</p>
                        <div className="h-16" />
                        <p className="font-bold text-navy">Klinik Klinika Medika Utama</p>
                    </div>
                </footer>
            </article>
        </CmsLayout>
    );
}
