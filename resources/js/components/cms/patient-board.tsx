import { Link, router, useForm, usePage, usePoll } from '@inertiajs/react';
import { CalendarPlus, FileSearch, LogIn, MessageCircle, Play, Printer, Ruler, Search, Stethoscope, Trash2, X } from 'lucide-react';
import { useEffect, useMemo, useState, type ReactNode } from 'react';

import { EmptyState, QueueNumber, Segmented, VisitStatusBadge } from '@/components/cms/clinic-ui';
import { DataTable, Panel } from '@/components/cms/ui';
import { StationStatusBadge } from '@/components/cms/unit-ui';
import { inputClass } from '@/components/form/input-styles';
import { buttonClass } from '@/lib/cms';
import { formatTime, whatsappLink } from '@/lib/clinic';
import { cn, formatLongDate, localDate } from '@/lib/utils';
import type { StationStatus, StaffRole, VisitPurpose, VisitStatus } from '@/types/clinic';

/** Papan beranda diperbarui otomatis tiap 15 detik. */
const REFRESH_INTERVAL_MS = 15000;

export type BoardQueueRow = {
    id: string;
    queueNumber: string | null;
    purpose: VisitPurpose;
    patientName: string | null;
    medicalRecordNumber: string | null;
    companyName: string | null;
    service: string | null;
    unit: string;
    status: VisitStatus;
    statusLabel: string;
    registeredAt: string | null;
    hasMeasurements: boolean;
    /** Stasiun pasien di unit akun petugas penunjang (kosong untuk role lain). */
    unitStations: { id: number; code: string; short: string; status: StationStatus }[];
    /** Stasiun tempat pasien sedang diperiksa. */
    busyAt?: string | null;
};

type ControlStatus = 'SCHEDULED' | 'MISSED' | 'CHECKED_IN' | 'DONE';

export type BoardControlRow = {
    id: number;
    patientName: string;
    medicalRecordNumber: string | null;
    phone: string | null;
    poli: string;
    date: string;
    reason: string | null;
    source: 'MANUAL' | 'FIT_TO_WORK';
    status: ControlStatus;
    queueNumber: string | null;
    visitId: string | null;
};

export type PatientBoardData = {
    queue: BoardQueueRow[];
    controls: BoardControlRow[];
    polis: string[];
};

/**
 * Bagian bawah beranda semua role: Antrian Pasien Hari Ini, Daftar Kontrol Pasien, dan pengingat kontrol besok.
 * Aksi tiap baris menyesuaikan role (Front Office: ukur tanda vital & slip; dokter: periksa).
 */
export default function PatientBoard({ board }: { board: PatientBoardData }) {
    usePoll(REFRESH_INTERVAL_MS, { only: ['board'] });
    const isUnitStaff = isUnitRole(useStaffRole());

    return (
        <div className="mt-8 space-y-6">
            <QueuePanel rows={board.queue} />
            <ControlPanel rows={board.controls} polis={board.polis} />
            {/* Pengingat WhatsApp urusan Front Office & dokter poli, bukan petugas unit penunjang. */}
            {!isUnitStaff && <ReminderPanel rows={board.controls} />}
        </div>
    );
}

function useStaffRole() {
    return usePage().props.auth.staffRole;
}

const isUnitRole = (role: StaffRole | null | undefined) => role === 'nakes_penunjang' || role === 'dokter_pembaca';

/** Role yang boleh mencetak slip & mengelola jadwal kontrol (sesuai rute). */
const canManagePatients = (role: StaffRole | null | undefined) => role === 'front_office' || role === 'poli_mcu' || role === 'super_user';

function PanelHeader({ title, description, badge, actions }: { title: string; description: string; badge: ReactNode; actions?: ReactNode }) {
    return (
        <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div className="min-w-0">
                <h2 className="font-bold text-navy">{title}</h2>
                <p className="mt-1 text-xs text-slate-500">{description}</p>
            </div>
            <div className="flex items-center gap-2">
                <span className="rounded-full bg-primary-soft px-3 py-1 text-xs font-bold text-primary">{badge}</span>
                {actions}
            </div>
        </div>
    );
}

function SearchInput({ value, onChange, placeholder }: { value: string; onChange: (value: string) => void; placeholder: string }) {
    return (
        <label className="relative w-full sm:ml-auto sm:w-64">
            <Search size={16} className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-slate-400" />
            <input type="search" value={value} onChange={(event) => onChange(event.target.value)} placeholder={placeholder} className={inputClass(undefined, 'py-2.5! pl-10!')} />
        </label>
    );
}

const matches = (keyword: string, ...values: (string | null | undefined)[]) => {
    const needle = keyword.trim().toLowerCase();

    return needle === '' || values.some((value) => value?.toLowerCase().includes(needle));
};

type QueueStatusFilter = 'ACTIVE' | 'WAITING' | 'IN_PROGRESS' | 'DONE' | 'ALL';

function QueuePanel({ rows }: { rows: BoardQueueRow[] }) {
    const role = useStaffRole();
    const [status, setStatus] = useState<QueueStatusFilter>('ACTIVE');
    const [purpose, setPurpose] = useState<'ALL' | VisitPurpose>('ALL');
    const [unit, setUnit] = useState('');
    const [keyword, setKeyword] = useState('');

    const units = useMemo(() => [...new Set(rows.map((row) => row.unit))].sort(), [rows]);
    const filtered = rows.filter(
        (row) =>
            (status === 'ALL' || (status === 'ACTIVE' ? row.status !== 'DONE' : row.status === status)) &&
            (purpose === 'ALL' || row.purpose === purpose) &&
            (unit === '' || row.unit === unit) &&
            matches(keyword, row.patientName, row.medicalRecordNumber, row.queueNumber, row.companyName),
    );

    const canFrontOffice = role === 'front_office' || role === 'super_user';
    const canExamine = role === 'poli_mcu' || role === 'super_user';
    const isNurse = role === 'nakes_penunjang';
    const isUnitStaff = isUnitRole(role);

    return (
        <Panel>
            <PanelHeader
                title="Antrian Pasien Hari Ini"
                description={
                    canFrontOffice
                        ? 'Antrean pasien hari ini beserta akses cepat ukur tanda vital (FIS) atau cetak slip.'
                        : isNurse
                          ? 'Pasien MCU hari ini yang paketnya mencakup unit Anda, beserta status pemeriksaan di unit Anda.'
                          : role === 'dokter_pembaca'
                            ? 'Pasien MCU hari ini yang paketnya mencakup unit Anda, untuk memantau hasil yang akan masuk.'
                            : canExamine
                          ? 'Antrean pasien hari ini beserta akses cepat ke pemeriksaan.'
                          : 'Pantau antrean pasien hari ini di setiap unit / poli.'
                }
                badge={`${filtered.length} pasien`}
            />

            <div className="mb-4 flex flex-wrap items-center gap-2">
                <Segmented
                    size="sm"
                    value={status}
                    onChange={setStatus}
                    options={[
                        { value: 'ACTIVE', label: 'Aktif' },
                        { value: 'WAITING', label: 'Menunggu' },
                        { value: 'IN_PROGRESS', label: 'Diperiksa' },
                        { value: 'DONE', label: 'Selesai' },
                        { value: 'ALL', label: 'Semua' },
                    ]}
                />
                {!isUnitStaff && (
                    <Segmented
                        size="sm"
                        value={purpose}
                        onChange={setPurpose}
                        options={[
                            { value: 'ALL', label: 'Semua' },
                            { value: 'MCU', label: 'MCU' },
                            { value: 'GENERAL', label: 'Umum' },
                            { value: 'CONTROL', label: 'Kontrol' },
                        ]}
                    />
                )}
                <select value={unit} onChange={(event) => setUnit(event.target.value)} className={inputClass(undefined, 'w-full! py-2.5! sm:w-52!')} aria-label="Unit / Poli">
                    <option value="">Semua Unit / Poli</option>
                    {units.map((value) => (
                        <option key={value} value={value}>
                            {value}
                        </option>
                    ))}
                </select>
                <SearchInput value={keyword} onChange={setKeyword} placeholder="Cari nama, No. RM, antrean" />
            </div>

            {filtered.length === 0 ? (
                <EmptyState>Belum ada antrean pasien hari ini yang sesuai filter.</EmptyState>
            ) : (
                <DataTable
                    rows={filtered}
                    rowKey={(row) => row.id}
                    columns={[
                        {
                            label: 'Pasien',
                            render: (row) => (
                                <div className="flex items-start gap-2">
                                    <QueueNumber value={row.queueNumber} purpose={row.purpose} />
                                    <div className="min-w-0">
                                        <p className="font-semibold text-navy">{row.patientName}</p>
                                        <p className="text-xs text-slate-500">{row.medicalRecordNumber ?? row.companyName ?? 'Umum'}</p>
                                    </div>
                                </div>
                            ),
                        },
                        { label: 'Layanan', render: (row) => <span className="text-xs">{row.service ?? '-'}</span> },
                        { label: isUnitStaff ? 'Posisi pasien' : 'Unit / Poli', render: (row) => <span className="text-xs font-semibold text-slate-600">{row.unit}</span> },
                        isUnitStaff
                            ? { label: 'Di unit saya', render: (row) => <UnitStationStatuses row={row} /> }
                            : { label: 'Status', render: (row) => <VisitStatusBadge status={row.status} label={row.statusLabel} /> },
                        { label: 'Daftar', render: (row) => <span className="text-xs text-slate-500">{formatTime(row.registeredAt)}</span> },
                        {
                            label: '',
                            className: 'text-right',
                            render: (row) => (
                                <div className="flex flex-wrap justify-end gap-2">
                                    {canFrontOffice && row.status !== 'DONE' && (
                                        <Link href={`/cms/front-office/antrian/${row.id}/antropometri`} className={cn(buttonClass.secondary, 'px-3! py-1.5! text-xs!')}>
                                            <Ruler size={14} />
                                            {row.hasMeasurements ? 'Ubah TTV' : 'Ukur TTV'}
                                        </Link>
                                    )}
                                    {canExamine && row.status !== 'DONE' && (
                                        <Link href={row.purpose === 'MCU' ? `/cms/poli-mcu/pemeriksaan/${row.id}` : `/cms/poli-umum/pemeriksaan/${row.id}`} className={cn(buttonClass.primary, 'px-3! py-1.5! text-xs!')}>
                                            <Stethoscope size={14} />
                                            Periksa
                                        </Link>
                                    )}
                                    {isUnitStaff && <UnitStationActions row={row} isNurse={isNurse} />}
                                    {canManagePatients(role) && (
                                        <Link href={`/cms/kunjungan/${row.id}/slip`} className={cn(buttonClass.secondary, 'px-2.5! py-1.5! text-xs!')} aria-label="Cetak slip" title="Cetak slip">
                                            <Printer size={14} />
                                        </Link>
                                    )}
                                </div>
                            ),
                        },
                    ]}
                />
            )}
        </Panel>
    );
}

/** Status stasiun pasien di unit petugas; nama unit ditampilkan bila akun memegang lebih dari satu unit. */
function UnitStationStatuses({ row }: { row: BoardQueueRow }) {
    const showUnit = row.unitStations.length > 1;

    return (
        <div className="flex flex-col items-start gap-1">
            {row.unitStations.map((station) => (
                <span key={station.id} className="inline-flex items-center gap-1.5">
                    {showUnit && <span className="text-[11px] font-semibold text-slate-500">{station.short}</span>}
                    <StationStatusBadge status={station.status} />
                </span>
            ))}
        </div>
    );
}

/** Aksi per stasiun: nakes memanggil / mengisi hasil; dokter pembaca membaca hasil yang sudah dikirim. */
function UnitStationActions({ row, isNurse }: { row: BoardQueueRow; isNurse: boolean }) {
    const small = 'px-3! py-1.5! text-xs!';
    const label = (text: string, short: string) => (row.unitStations.length > 1 ? `${text} ${short}` : text);

    return (
        <>
            {row.unitStations.map((station) => {
                if (isNurse) {
                    if (station.status === 'WAITING' && row.busyAt) {
                        return (
                            <span key={station.id} className="rounded-lg bg-amber-50 px-2.5 py-1.5 text-xs font-semibold text-amber-700">
                                {row.busyAt}
                            </span>
                        );
                    }

                    if (station.status === 'WAITING') {
                        return (
                            <button key={station.id} type="button" onClick={() => router.post(`/cms/unit/nakes/${station.id}/panggil`, {}, { preserveScroll: true })} className={cn(buttonClass.primary, small)}>
                                <Play size={14} />
                                {label('Panggil', station.short)}
                            </button>
                        );
                    }

                    if (station.status === 'CALLED') {
                        const isLab = station.code === 'LAB';

                        return (
                            <button key={station.id} type="button" onClick={() => router.post(`/cms/unit/nakes/${station.id}/${isLab ? 'sampel' : 'mulai'}`, {}, { preserveScroll: true })} className={cn(buttonClass.primary, small)}>
                                <Play size={14} />
                                {label(isLab ? 'Sampel diambil' : 'Mulai', station.short)}
                            </button>
                        );
                    }

                    return (
                        <Link key={station.id} href={`/cms/unit/nakes/${station.id}`} className={cn(station.status === 'IN_PROGRESS' ? buttonClass.primary : buttonClass.secondary, small)}>
                            {label(station.status === 'IN_PROGRESS' ? 'Isi hasil' : 'Lihat', station.short)}
                        </Link>
                    );
                }

                if (station.status !== 'AWAITING_READING' && station.status !== 'DONE') {
                    return null;
                }

                return (
                    <Link key={station.id} href={`/cms/unit/baca/${station.id}`} className={cn(station.status === 'AWAITING_READING' ? buttonClass.primary : buttonClass.secondary, small)}>
                        <FileSearch size={14} />
                        {label(station.status === 'AWAITING_READING' ? 'Baca' : 'Lihat', station.short)}
                    </Link>
                );
            })}
        </>
    );
}

const controlStatusStyles: Record<ControlStatus, { label: string; className: string }> = {
    SCHEDULED: { label: 'Terjadwal', className: 'bg-sky-50 text-sky-700' },
    MISSED: { label: 'Terlewat', className: 'bg-red-50 text-red-700' },
    CHECKED_IN: { label: 'Hadir', className: 'bg-amber-50 text-amber-700' },
    DONE: { label: 'Selesai', className: 'bg-emerald-50 text-emerald-700' },
};

function reminderMessage(row: BoardControlRow): string {
    return `Yth. Bpk/Ibu ${row.patientName},\nMengingatkan jadwal kontrol Anda di ${row.poli}, Klinik Klinika Medika Utama, pada ${formatLongDate(row.date)} pukul 08.00–12.00.\nMohon membawa KTP & hasil pemeriksaan sebelumnya. Terima kasih.`;
}

function ControlPanel({ rows, polis }: { rows: BoardControlRow[]; polis: string[] }) {
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const [dateFilter, setDateFilter] = useState<'ALL' | 'TODAY'>('ALL');
    const [statusFilter, setStatusFilter] = useState<'OPEN' | 'DONE' | 'ALL'>('OPEN');
    const [keyword, setKeyword] = useState('');
    const [isAdding, setIsAdding] = useState(false);
    const today = localDate();
    // Finance & petugas unit penunjang hanya melihat jadwal kontrol; pengelolaan oleh Front Office & dokter poli.
    const canManageControls = canManagePatients(useStaffRole());

    const filtered = rows.filter(
        (row) =>
            (dateFilter === 'ALL' || row.date === today) &&
            (statusFilter === 'ALL' || (statusFilter === 'DONE' ? row.status === 'DONE' : row.status !== 'DONE')) &&
            matches(keyword, row.patientName, row.medicalRecordNumber, row.poli, row.reason),
    );

    const checkIn = (row: BoardControlRow) => router.post(`/cms/kontrol/${row.id}/check-in`, {}, { preserveScroll: true });
    const cancel = (row: BoardControlRow) => {
        if (window.confirm(`Batalkan jadwal kontrol ${row.patientName} pada ${formatLongDate(row.date)}?`)) {
            router.delete(`/cms/kontrol/${row.id}`, { preserveScroll: true });
        }
    };

    return (
        <Panel>
            <PanelHeader
                title="Daftar Kontrol Pasien"
                description={canManageControls ? 'Check-in pasien kontrol untuk membuat antrean hari ini (K-xxx) atau kirim pengingat WhatsApp.' : 'Jadwal kontrol pasien. Check-in dilakukan oleh Front Office.'}
                badge={`${filtered.length} jadwal`}
                actions={
                    canManageControls && (
                        <button type="button" onClick={() => setIsAdding(!isAdding)} className={buttonClass.secondary}>
                            {isAdding ? <X size={16} /> : <CalendarPlus size={16} />}
                            {isAdding ? 'Tutup' : 'Tambah Kontrol'}
                        </button>
                    )
                }
            />

            {isAdding && <AddControlForm polis={polis} onDone={() => setIsAdding(false)} />}

            {errors.schedule && <p className="mb-3 rounded-xl bg-red-50 px-4 py-2.5 text-sm text-red-700">{errors.schedule}</p>}

            <div className="mb-4 flex flex-wrap items-center gap-2">
                <Segmented
                    size="sm"
                    value={dateFilter}
                    onChange={setDateFilter}
                    options={[
                        { value: 'ALL', label: 'Semua Tanggal' },
                        { value: 'TODAY', label: 'Hari Ini' },
                    ]}
                />
                <Segmented
                    size="sm"
                    value={statusFilter}
                    onChange={setStatusFilter}
                    options={[
                        { value: 'OPEN', label: 'Terjadwal & Hadir' },
                        { value: 'DONE', label: 'Selesai' },
                        { value: 'ALL', label: 'Semua' },
                    ]}
                />
                <SearchInput value={keyword} onChange={setKeyword} placeholder="Cari pasien, poli, alasan" />
            </div>

            {filtered.length === 0 ? (
                <EmptyState>Belum ada daftar kontrol pasien untuk filter ini.</EmptyState>
            ) : (
                <DataTable
                    rows={filtered}
                    rowKey={(row) => row.id}
                    columns={[
                        {
                            label: 'Tanggal',
                            render: (row) => (
                                <span className={cn('text-xs font-semibold', row.date === today ? 'text-primary' : 'text-slate-600')}>
                                    {row.date === today ? 'Hari ini' : formatLongDate(row.date)}
                                </span>
                            ),
                        },
                        {
                            label: 'Pasien',
                            render: (row) => (
                                <>
                                    <p className="font-semibold text-navy">{row.patientName}</p>
                                    <p className="text-xs text-slate-500">{row.medicalRecordNumber ?? row.phone ?? '-'}</p>
                                </>
                            ),
                        },
                        { label: 'Poli', render: (row) => <span className="text-xs font-semibold text-slate-600">{row.poli}</span> },
                        {
                            label: 'Alasan',
                            render: (row) => (
                                <>
                                    <p className="text-xs">{row.reason ?? '-'}</p>
                                    {row.source === 'FIT_TO_WORK' && <p className="text-[11px] text-slate-400">Rujukan Fit to Work</p>}
                                </>
                            ),
                        },
                        {
                            label: 'Status',
                            render: (row) => (
                                <span className="inline-flex items-center gap-1.5">
                                    <span className={cn('rounded-full px-2.5 py-1 text-xs font-semibold', controlStatusStyles[row.status].className)}>{controlStatusStyles[row.status].label}</span>
                                    {row.queueNumber && <QueueNumber value={row.queueNumber} purpose="CONTROL" />}
                                </span>
                            ),
                        },
                        {
                            label: '',
                            className: 'text-right',
                            render: (row) => {
                                const link = row.status === 'SCHEDULED' ? whatsappLink(row.phone, reminderMessage(row)) : null;

                                return (
                                    <div className="flex flex-wrap justify-end gap-2">
                                        {canManageControls && row.status === 'SCHEDULED' && row.date === today && (
                                            <button type="button" onClick={() => checkIn(row)} className={cn(buttonClass.primary, 'px-3! py-1.5! text-xs!')}>
                                                <LogIn size={14} />
                                                Check-in
                                            </button>
                                        )}
                                        {link && (
                                            <a href={link} target="_blank" rel="noreferrer" className={cn(buttonClass.secondary, 'px-3! py-1.5! text-xs!')}>
                                                <MessageCircle size={14} />
                                                WA
                                            </a>
                                        )}
                                        {canManageControls && (row.status === 'SCHEDULED' || row.status === 'MISSED') && (
                                            <button type="button" onClick={() => cancel(row)} className="rounded-lg p-2 text-slate-400 hover:bg-red-50 hover:text-red-600" aria-label="Batalkan jadwal" title="Batalkan jadwal">
                                                <Trash2 size={15} />
                                            </button>
                                        )}
                                    </div>
                                );
                            },
                        },
                    ]}
                />
            )}
        </Panel>
    );
}

type PatientOption = { id: number; name: string; medicalRecordNumber: string | null; phone: string | null; companyName: string | null };

/** Form jadwal kontrol baru: cari pasien dari riwayat kunjungan, pilih poli, tanggal, dan alasan. */
function AddControlForm({ polis, onDone }: { polis: string[]; onDone: () => void }) {
    const form = useForm({ patient_id: '' as number | '', poli: polis[0] ?? '', control_date: localDate(), reason: '' });
    const [keyword, setKeyword] = useState('');
    const [options, setOptions] = useState<PatientOption[]>([]);
    const [selected, setSelected] = useState<PatientOption | null>(null);

    useEffect(() => {
        if (selected || keyword.trim().length < 2) {
            setOptions([]);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(`/cms/kontrol/pasien?q=${encodeURIComponent(keyword.trim())}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal: controller.signal })
                .then((response) => (response.ok ? response.json() : { data: [] }))
                .then((data: { data: PatientOption[] }) => setOptions(data.data))
                .catch(() => undefined);
        }, 300);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [keyword, selected]);

    const choose = (patient: PatientOption | null) => {
        setSelected(patient);
        form.setData('patient_id', patient?.id ?? '');
        if (!patient) setKeyword('');
    };

    const submit = () =>
        form.post('/cms/kontrol', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                choose(null);
                onDone();
            },
        });

    return (
        <div className="mb-5 rounded-2xl border border-primary/30 bg-primary-soft/40 p-4">
            <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                <div className="relative md:col-span-2 xl:col-span-1">
                    <p className="mb-1 text-xs font-semibold text-slate-600">Pasien</p>
                    {selected ? (
                        <div className="flex items-center justify-between gap-2 rounded-xl border border-line bg-white px-3 py-2 text-sm">
                            <span className="min-w-0">
                                <span className="block truncate font-semibold text-navy">{selected.name}</span>
                                <span className="block text-xs text-slate-500">{selected.medicalRecordNumber ?? selected.phone ?? '-'}</span>
                            </span>
                            <button type="button" onClick={() => choose(null)} className="rounded-lg p-1 text-slate-400 hover:text-red-600" aria-label="Ganti pasien">
                                <X size={15} />
                            </button>
                        </div>
                    ) : (
                        <input value={keyword} onChange={(event) => setKeyword(event.target.value)} placeholder="Ketik nama / No. RM / NIK" className={inputClass(form.errors.patient_id, 'py-2.5!')} />
                    )}
                    {options.length > 0 && (
                        <ul className="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-xl border border-line bg-white py-1 text-sm shadow-lg">
                            {options.map((patient) => (
                                <li key={patient.id}>
                                    <button type="button" onClick={() => choose(patient)} className="block w-full px-3 py-2 text-left hover:bg-slate-50">
                                        <span className="block font-semibold text-navy">{patient.name}</span>
                                        <span className="block text-xs text-slate-500">{[patient.medicalRecordNumber, patient.companyName].filter(Boolean).join(' · ') || '-'}</span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                    {form.errors.patient_id && <p className="mt-1 text-xs text-red-600">{form.errors.patient_id}</p>}
                </div>
                <div>
                    <p className="mb-1 text-xs font-semibold text-slate-600">Poli tujuan</p>
                    <select value={form.data.poli} onChange={(event) => form.setData('poli', event.target.value)} className={inputClass(form.errors.poli, 'py-2.5!')}>
                        {polis.map((poli) => (
                            <option key={poli} value={poli}>
                                {poli}
                            </option>
                        ))}
                    </select>
                </div>
                <div>
                    <p className="mb-1 text-xs font-semibold text-slate-600">Tanggal kontrol</p>
                    <input type="date" min={localDate()} value={form.data.control_date} onChange={(event) => form.setData('control_date', event.target.value)} className={inputClass(form.errors.control_date, 'py-2.5!')} />
                    {form.errors.control_date && <p className="mt-1 text-xs text-red-600">{form.errors.control_date}</p>}
                </div>
                <div>
                    <p className="mb-1 text-xs font-semibold text-slate-600">Alasan (opsional)</p>
                    <input value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} placeholder="Mis. kontrol tekanan darah" className={inputClass(form.errors.reason, 'py-2.5!')} />
                </div>
            </div>
            <div className="mt-3 flex justify-end">
                <button type="button" disabled={form.processing} onClick={submit} className={buttonClass.primary}>
                    <CalendarPlus size={16} />
                    Simpan jadwal
                </button>
            </div>
        </div>
    );
}

function ReminderPanel({ rows }: { rows: BoardControlRow[] }) {
    const tomorrow = localDate(1);
    const reminders = rows.filter((row) => row.date === tomorrow && row.status === 'SCHEDULED');

    return (
        <Panel>
            <PanelHeader title="Pengingat kontrol besok" description="Kirim pengingat WhatsApp ke pasien yang dijadwalkan kontrol besok. Pesan disusun otomatis." badge={`${reminders.length} pasien`} />
            {reminders.length === 0 ? (
                <EmptyState>Tidak ada jadwal kontrol besok.</EmptyState>
            ) : (
                <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    {reminders.map((row) => {
                        const link = whatsappLink(row.phone, reminderMessage(row));

                        return (
                            <li key={row.id} className="flex items-center gap-3 rounded-xl border border-line p-3 text-sm">
                                <div className="min-w-0 flex-1">
                                    <p className="truncate font-semibold text-navy">{row.patientName}</p>
                                    <p className="truncate text-xs text-slate-500">
                                        {row.poli} · {row.phone ?? 'No. HP belum ada'}
                                    </p>
                                </div>
                                {link && (
                                    <a href={link} target="_blank" rel="noreferrer" className={cn(buttonClass.secondary, 'px-3! py-1.5! text-xs!')}>
                                        <MessageCircle size={14} />
                                        WA
                                    </a>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </Panel>
    );
}
