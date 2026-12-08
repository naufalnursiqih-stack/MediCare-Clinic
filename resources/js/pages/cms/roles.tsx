import { Panel } from '@/components/cms/ui';
import { staffRoleMap } from '@/data/staff-roles';
import CmsLayout from '@/layouts/cms-layout';
import { cn } from '@/lib/utils';

/** Peta role & hak akses (dari dokumen "role persiapan"), beserta pemetaan ke role akun backend. */
export default function Roles() {
    return (
        <CmsLayout
            title="Peta Role"
            description="Role akun di backend MEIDAC dipetakan ke tampilan CMS. Admin Klinik diganti Super User; tahap ini fokus pada Front Office dan Poli MCU."
        >
            <div className="grid gap-4 sm:gap-6 lg:grid-cols-2">
                {staffRoleMap.map((role) => (
                    <Panel key={role.unit}>
                        <div className="mb-3 flex flex-wrap items-center gap-2">
                            <h2 className="flex-1 font-bold text-navy">{role.unit}</h2>
                            <span className={cn('rounded-full px-2.5 py-1 text-xs font-semibold', role.status === 'Tersedia' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500')}>
                                {role.status}
                            </span>
                        </div>
                        {role.backendRoles.length > 0 && (
                            <p className="mb-3 text-xs text-slate-500">
                                Role akun backend: <span className="font-mono font-semibold text-navy">{role.backendRoles.join(', ')}</span>
                            </p>
                        )}
                        <ul className="space-y-2">
                            {role.subRoles.map(([name, description]) => (
                                <li key={name} className="rounded-lg bg-surface px-3 py-2 text-sm">
                                    <p className="font-semibold text-navy">{name}</p>
                                    <p className="text-xs text-slate-500">{description}</p>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                ))}
            </div>
        </CmsLayout>
    );
}
