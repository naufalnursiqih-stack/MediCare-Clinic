import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Building2, CheckCircle2, Receipt, Users, Wallet } from 'lucide-react';
import { useState } from 'react';

import { EmptyState, QueueNumber, Segmented, StatCard } from '@/components/cms/clinic-ui';
import { DataTable, Panel } from '@/components/cms/ui';
import { inputClass } from '@/components/form/input-styles';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { formatPeriod } from '@/lib/clinic';
import { formatCurrency, formatDateTime, formatLongDate } from '@/lib/utils';
import type { VisitPurpose } from '@/types/clinic';

export type PatientBill = {
    id: string;
    queueNumber: string | null;
    purpose: VisitPurpose;
    visitDate: string;
    patientName: string | null;
    medicalRecordNumber: string | null;
    service: string;
    details: string;
    total: number;
    status: string;
    statusLabel: string;
    receiptNumber: string | null;
    paymentMethod: string | null;
    paidAt: string | null;
    /** Penanggung biaya: pasien sendiri (bayar di kasir) atau perusahaan (lewat invoice). */
    payer: 'PATIENT' | 'COMPANY';
    companyName: string | null;
    /** Pasien terkait perusahaan yang belum dibayar/ditagihkan: penanggung masih bisa dialihkan. */
    canSwitchPayer: boolean;
    /** Perusahaan pasien dulu belum terdaftar: tagihan bisa dipindah ke perusahaan (FO-1). */
    canAssignCompany?: boolean;
    invoiceNumber: string | null;
    invoiceStatus: string | null;
    /** Kunjungan pasien yang sama di hari yang sama yang ditagihkan ke perusahaan (bukan tagihan kasir). */
    companyCovered: CompanyCoveredVisit[];
};

export type CompanyCoveredVisit = {
    queueNumber: string | null;
    service: string;
    details: string;
    companyName: string | null;
    total: number;
    invoiceNumber: string | null;
};

type PaymentOption = { value: string; label: string };

type PatientBillingProps = {
    period: string;
    periods: string[];
    paymentMethods: PaymentOption[];
    unpaid: PatientBill[];
    paid: PatientBill[];
    /** Pasien yang biayanya ditanggung perusahaan (MCU & Kontrol karyawan), sebagai keterangan. */
    companyBilled: PatientBill[];
};

type BillingTab = 'unpaid' | 'paid' | 'company' | 'all';

/** Billing pasien: MCU perorangan & Pelayanan Umum dibayar langsung di kasir, lalu kwitansi dicetak. */
export default function PatientBilling({ period, periods, paymentMethods, unpaid, paid, companyBilled }: PatientBillingProps) {
    const [tab, setTab] = useState<BillingTab>('unpaid');
    const sum = (rows: PatientBill[]) => rows.reduce((total, bill) => total + bill.total, 0);
    const allRows = [...unpaid, ...paid, ...companyBilled].sort((a, b) => b.visitDate.localeCompare(a.visitDate));

    return (
        <CmsLayout
            title="Billing Pasien"
            description="Semua pasien beserta penanggung biayanya. Bayar sendiri: diterima di kasir lalu cetak kwitansi. Ditanggung perusahaan: ditagihkan lewat invoice perusahaan."
            actions={
                <select value={period} onChange={(event) => router.get('/cms/front-office/billing/pasien', { period: event.target.value })} className={inputClass(undefined, 'w-full sm:w-56')}>
                    {periods.map((value) => (
                        <option key={value} value={value}>
                            Periode: {formatPeriod(value)}
                        </option>
                    ))}
                </select>
            }
        >
            <div className="mb-4 grid grid-cols-2 gap-2 sm:mb-6 sm:gap-4 xl:grid-cols-4">
                <StatCard icon={Wallet} label="Belum dibayar" value={formatCurrency(sum(unpaid))} hint={`${unpaid.length} pasien · ${formatPeriod(period)}`} />
                <StatCard icon={CheckCircle2} label="Sudah dibayar" value={formatCurrency(sum(paid))} hint={`${paid.length} kwitansi`} />
                <StatCard icon={Building2} label="Ditanggung perusahaan" value={formatCurrency(sum(companyBilled))} hint={`${companyBilled.length} pasien · lewat invoice`} />
                <StatCard icon={Users} label="Total pasien" value={allRows.length} hint={`${unpaid.length + paid.length} bayar sendiri · ${companyBilled.length} perusahaan`} />
            </div>

            <Panel>
                <div className="mb-4">
                    <Segmented
                        value={tab}
                        onChange={setTab}
                        options={[
                            { value: 'unpaid', label: `Bayar sendiri · belum dibayar (${unpaid.length})` },
                            { value: 'paid', label: `Bayar sendiri · lunas (${paid.length})` },
                            { value: 'company', label: `Ditanggung perusahaan (${companyBilled.length})` },
                            { value: 'all', label: `Semua (${allRows.length})` },
                        ]}
                    />
                </div>

                {tab === 'unpaid' && <UnpaidTable rows={unpaid} paymentMethods={paymentMethods} />}
                {tab === 'paid' && <PaidTable rows={paid} />}
                {tab === 'company' && <CompanyTable rows={companyBilled} />}
                {tab === 'all' && <AllTable rows={allRows} paymentMethods={paymentMethods} />}
            </Panel>
        </CmsLayout>
    );
}

const patientColumn = {
    label: 'Pasien',
    render: (bill: PatientBill) => (
        <div className="flex items-start gap-2">
            <QueueNumber value={bill.queueNumber} purpose={bill.purpose} />
            <div className="min-w-0">
                <p className="font-semibold text-navy">{bill.patientName}</p>
                <p className="text-xs text-slate-500">{bill.medicalRecordNumber ?? formatLongDate(bill.visitDate)}</p>
            </div>
        </div>
    ),
};

const serviceColumn = {
    label: 'Layanan',
    render: (bill: PatientBill) => (
        <>
            <p>{bill.service}</p>
            <p className="text-xs text-slate-500">{bill.details}</p>
            {bill.payer === 'PATIENT' && bill.companyName && (bill.canSwitchPayer || bill.paidAt) && <p className="text-xs font-semibold text-amber-700">Bayar sendiri, bukan tanggungan {bill.companyName}</p>}
            {bill.canSwitchPayer && <PayerSwitch bill={bill} />}
            {bill.canAssignCompany && <AssignCompany bill={bill} />}
            {bill.companyCovered.length > 0 && <CompanyCoveredNote visits={bill.companyCovered} />}
        </>
    ),
};

/** Pasien terkait perusahaan: pilih apakah biaya dibayar sendiri di kasir atau masuk invoice perusahaan. */
function PayerSwitch({ bill }: { bill: PatientBill }) {
    const [isSwitching, setIsSwitching] = useState(false);
    const toCompany = bill.payer === 'PATIENT';
    const target = toCompany ? `invoice ${bill.companyName ?? 'perusahaan'}` : 'bayar sendiri di kasir';

    const switchPayer = () => {
        if (!window.confirm(`Alihkan ${bill.patientName ?? 'pasien'} ke ${target}? Harga paket MCU menyesuaikan penanggung.`)) {
            return;
        }

        router.patch(
            `/cms/front-office/billing/pasien/${bill.id}/penanggung`,
            { payer: toCompany ? 'COMPANY' : 'PATIENT' },
            { preserveScroll: true, onStart: () => setIsSwitching(true), onFinish: () => setIsSwitching(false) },
        );
    };

    return (
        <button
            type="button"
            disabled={isSwitching}
            onClick={switchPayer}
            className="mt-1.5 inline-flex items-center gap-1 rounded-full border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-600 hover:border-navy hover:text-navy disabled:opacity-50"
        >
            {toCompany ? <Building2 size={12} /> : <Wallet size={12} />}
            Alihkan ke {target}
        </button>
    );
}

/** FO-1: pindahkan tagihan sementara pasien ke perusahaan yang sekarang sudah terdaftar. Harga tidak berubah. */
function AssignCompany({ bill }: { bill: PatientBill }) {
    const companies = (usePage().props as { companies?: { id: number; name: string }[] }).companies ?? [];
    const [open, setOpen] = useState(false);
    const [companyId, setCompanyId] = useState('');

    if (!open) {
        return (
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="mt-1.5 inline-flex items-center gap-1 rounded-full border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-600 hover:border-navy hover:text-navy"
            >
                <Building2 size={12} />
                Pindahkan tagihan ke perusahaan
            </button>
        );
    }

    return (
        <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
            <select value={companyId} onChange={(event) => setCompanyId(event.target.value)} className="rounded-lg border border-slate-200 px-2 py-1 text-xs">
                <option value="">{companies.length ? 'Pilih perusahaan' : 'Memuat perusahaan...'}</option>
                {companies.map((company) => (
                    <option key={company.id} value={company.id}>
                        {company.name}
                    </option>
                ))}
            </select>
            <button
                type="button"
                disabled={!companyId}
                onClick={() =>
                    window.confirm(`Pindahkan tagihan ${bill.patientName ?? 'pasien'} ke perusahaan ini? Harga tidak berubah.`) &&
                    router.patch(`/cms/front-office/billing/pasien/${bill.id}/perusahaan`, { company_id: Number(companyId) }, { preserveScroll: true })
                }
                className="rounded-lg bg-navy px-2.5 py-1 text-xs font-semibold text-white disabled:opacity-50"
            >
                Pindahkan
            </button>
            <button type="button" onClick={() => setOpen(false)} className="text-xs text-slate-500">
                Batal
            </button>
        </div>
    );
}

/** Paket lain pasien di hari yang sama yang ditanggung perusahaan: tampil sebagai keterangan, tidak ditagih di kasir. */
function CompanyCoveredNote({ visits }: { visits: CompanyCoveredVisit[] }) {
    return (
        <div className="mt-2 space-y-1 rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1.5 text-xs text-sky-800">
            {visits.map((visit, index) => (
                <p key={index}>
                    <span className="font-semibold">Ditanggung {visit.companyName ?? 'perusahaan'}</span> · {visit.service} · {formatCurrency(visit.total)}
                    <span className="text-sky-600"> ({visit.invoiceNumber ? `invoice ${visit.invoiceNumber}` : 'masuk invoice perusahaan'})</span>
                </p>
            ))}
        </div>
    );
}

/** Penanggung biaya pasien: bayar sendiri di kasir atau perusahaan lewat invoice. */
function PayerBadge({ bill }: { bill: PatientBill }) {
    if (bill.payer === 'COMPANY') {
        return (
            <div>
                <span className="inline-flex items-center gap-1 rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold whitespace-nowrap text-sky-700">
                    <Building2 size={12} />
                    Perusahaan (invoice)
                </span>
                <p className="mt-1 text-xs text-slate-500">{bill.companyName}</p>
            </div>
        );
    }

    return (
        <div>
            <span className="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold whitespace-nowrap text-amber-700">
                <Wallet size={12} />
                Bayar sendiri
            </span>
        </div>
    );
}

const payerColumn = { label: 'Penanggung', render: (bill: PatientBill) => <PayerBadge bill={bill} /> };

/** Status penagihan pasien yang ditanggung perusahaan. */
function InvoiceState({ bill }: { bill: PatientBill }) {
    return (
        <div className="text-xs">
            <p className="font-semibold text-slate-600">{bill.invoiceStatus}</p>
            {bill.invoiceNumber && <p className="font-mono text-slate-500">{bill.invoiceNumber}</p>}
        </div>
    );
}

function CompanyTable({ rows }: { rows: PatientBill[] }) {
    if (rows.length === 0) {
        return <EmptyState>Tidak ada pasien yang ditanggung perusahaan pada periode ini.</EmptyState>;
    }

    return (
        <DataTable
            rows={rows}
            rowKey={(bill) => bill.id}
            columns={[
                patientColumn,
                serviceColumn,
                { label: 'Tanggal', render: (bill) => formatLongDate(bill.visitDate) },
                payerColumn,
                totalColumn,
                { label: 'Penagihan', render: (bill) => <InvoiceState bill={bill} /> },
            ]}
        />
    );
}

function AllTable({ rows, paymentMethods }: { rows: PatientBill[]; paymentMethods: PaymentOption[] }) {
    if (rows.length === 0) {
        return <EmptyState>Belum ada pasien pada periode ini.</EmptyState>;
    }

    return (
        <DataTable
            rows={rows}
            rowKey={(bill) => bill.id}
            columns={[
                patientColumn,
                serviceColumn,
                { label: 'Tanggal', render: (bill) => formatLongDate(bill.visitDate) },
                payerColumn,
                totalColumn,
                {
                    label: 'Status bayar',
                    className: 'text-right',
                    render: (bill) =>
                        bill.payer === 'COMPANY' ? (
                            <InvoiceState bill={bill} />
                        ) : bill.paidAt ? (
                            <Link href={`/cms/front-office/billing/pasien/${bill.id}/kwitansi`} className={buttonClass.secondary}>
                                <Receipt size={15} />
                                Lunas · Kwitansi
                            </Link>
                        ) : (
                            <PayAction bill={bill} paymentMethods={paymentMethods} />
                        ),
                },
            ]}
        />
    );
}

const totalColumn = { label: 'Total', className: 'text-right', render: (bill: PatientBill) => <span className="font-bold text-navy">{formatCurrency(bill.total)}</span> };

function UnpaidTable({ rows, paymentMethods }: { rows: PatientBill[]; paymentMethods: PaymentOption[] }) {
    if (rows.length === 0) {
        return <EmptyState>Tidak ada tagihan pasien yang belum dibayar pada periode ini.</EmptyState>;
    }

    return (
        <DataTable
            rows={rows}
            rowKey={(bill) => bill.id}
            columns={[
                patientColumn,
                serviceColumn,
                { label: 'Tanggal', render: (bill) => formatLongDate(bill.visitDate) },
                { label: 'Kunjungan', render: (bill) => <span className="text-xs text-slate-500">{bill.statusLabel}</span> },
                totalColumn,
                { label: '', className: 'text-right', render: (bill) => <PayAction bill={bill} paymentMethods={paymentMethods} /> },
            ]}
        />
    );
}

/** Tombol terima pembayaran: pilih cara bayar, konfirmasi, lalu kwitansi terbuka. */
function PayAction({ bill, paymentMethods }: { bill: PatientBill; paymentMethods: PaymentOption[] }) {
    const [isOpen, setIsOpen] = useState(false);
    const form = useForm({ payment_method: paymentMethods[0]?.value ?? '' });

    if (!isOpen) {
        return (
            <button type="button" onClick={() => setIsOpen(true)} className={buttonClass.primary}>
                <Wallet size={15} />
                Terima bayar
            </button>
        );
    }

    return (
        <div className="flex flex-wrap items-center justify-end gap-2">
            {bill.companyCovered.length > 0 && (
                <dl className="w-full space-y-1 rounded-lg bg-slate-50 px-3 py-2 text-left text-xs">
                    <div className="flex justify-between gap-3 font-semibold text-navy">
                        <dt>Dibayar pasien · {bill.service}</dt>
                        <dd>{formatCurrency(bill.total)}</dd>
                    </div>
                    {bill.companyCovered.map((visit, index) => (
                        <div key={index} className="flex justify-between gap-3 text-slate-500">
                            <dt>
                                Ditanggung {visit.companyName ?? 'perusahaan'} · {visit.service}
                            </dt>
                            <dd>{formatCurrency(visit.total)} (invoice)</dd>
                        </div>
                    ))}
                </dl>
            )}
            <select value={form.data.payment_method} onChange={(event) => form.setData('payment_method', event.target.value)} className={inputClass(form.errors.payment_method, 'w-40! py-2!')} aria-label="Cara bayar">
                {paymentMethods.map((method) => (
                    <option key={method.value} value={method.value}>
                        {method.label}
                    </option>
                ))}
            </select>
            <button type="button" onClick={() => setIsOpen(false)} className={buttonClass.secondary}>
                Batal
            </button>
            <button type="button" disabled={form.processing} onClick={() => form.patch(`/cms/front-office/billing/pasien/${bill.id}/lunas`)} className={buttonClass.primary}>
                <CheckCircle2 size={15} />
                Konfirmasi {formatCurrency(bill.total)}
            </button>
            {form.errors.payment_method && <p className="w-full text-right text-xs text-red-600">{form.errors.payment_method}</p>}
        </div>
    );
}

function PaidTable({ rows }: { rows: PatientBill[] }) {
    if (rows.length === 0) {
        return <EmptyState>Belum ada pembayaran pasien pada periode ini.</EmptyState>;
    }

    return (
        <DataTable
            rows={rows}
            rowKey={(bill) => bill.id}
            columns={[
                { label: 'No. kwitansi', render: (bill) => <span className="font-mono text-xs">{bill.receiptNumber}</span> },
                patientColumn,
                serviceColumn,
                totalColumn,
                {
                    label: 'Dibayar',
                    render: (bill) => (
                        <>
                            <span className="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">{bill.paymentMethod}</span>
                            <p className="mt-1 text-xs text-slate-500">{formatDateTime(bill.paidAt)}</p>
                        </>
                    ),
                },
                {
                    label: '',
                    className: 'text-right',
                    render: (bill) => (
                        <Link href={`/cms/front-office/billing/pasien/${bill.id}/kwitansi`} className={buttonClass.secondary}>
                            <Receipt size={15} />
                            Kwitansi
                        </Link>
                    ),
                },
            ]}
        />
    );
}
