import { Search } from 'lucide-react';
import { useMemo, useState } from 'react';

import { inputClass } from '@/components/form/input-styles';
import { cn } from '@/lib/utils';
import type { ExaminationTreeUnit } from '@/types/api';

type ExaminationChecklistProps = {
    tree: ExaminationTreeUnit[];
    selectedIds: number[];
    onChange: (ids: number[]) => void;
    readOnly?: boolean;
};

/**
 * Checklist 3 tingkat (Penunjang Medis → Sub-kategori → Item) untuk memilih
 * item pemeriksaan sebuah paket MCU.
 */
export default function ExaminationChecklist({ tree, selectedIds, onChange, readOnly = false }: ExaminationChecklistProps) {
    const [keyword, setKeyword] = useState('');
    const selected = useMemo(() => new Set(selectedIds), [selectedIds]);

    const filteredTree = useMemo(() => {
        const query = keyword.trim().toLowerCase();
        if (!query) return tree;

        return tree
            .map((unit) => ({
                ...unit,
                categories: unit.categories
                    .map((category) => ({
                        ...category,
                        items: category.items.filter((item) => `${item.name} ${item.code ?? ''}`.toLowerCase().includes(query)),
                    }))
                    .filter((category) => category.items.length > 0),
            }))
            .filter((unit) => unit.categories.length > 0);
    }, [tree, keyword]);

    function toggle(ids: number[], checked: boolean) {
        const next = new Set(selected);
        ids.forEach((id) => (checked ? next.add(id) : next.delete(id)));
        onChange([...next]);
    }

    if (tree.length === 0) {
        return <p className="text-sm text-slate-500">Data checklist pemeriksaan belum tersedia dari backend.</p>;
    }

    return (
        <div>
            <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="relative sm:w-80">
                    <Search size={17} className="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-muted-icon" />
                    <input
                        type="search"
                        value={keyword}
                        onChange={(event) => setKeyword(event.target.value)}
                        placeholder="Cari item pemeriksaan"
                        className={inputClass(undefined, 'pl-11')}
                    />
                </div>
                <p className="text-sm font-semibold text-primary">{selectedIds.length} item dipilih</p>
            </div>

            <div className="space-y-5">
                {filteredTree.map((unit) => (
                    <div key={unit.id} className="rounded-xl border border-line">
                        <p className="border-b border-line bg-surface px-4 py-2.5 text-sm font-bold text-navy">{unit.name}</p>

                        <div className="divide-y divide-slate-100">
                            {unit.categories.map((category) => {
                                const ids = category.items.map((item) => item.id);
                                const isAllChecked = ids.every((id) => selected.has(id));
                                // Ceklis "pilih semua" di sub-kategori hanya berguna bila isinya 2 item atau lebih.
                                const hasGroupCheckbox = ids.length >= 2;

                                return (
                                    <div key={category.id} className="px-4 py-3">
                                        {hasGroupCheckbox ? (
                                            <label className="mb-2 flex items-center gap-2 text-sm font-semibold text-slate-700">
                                                <input
                                                    type="checkbox"
                                                    checked={isAllChecked}
                                                    disabled={readOnly}
                                                    onChange={(event) => toggle(ids, event.target.checked)}
                                                    className="h-4 w-4 accent-primary"
                                                />
                                                {category.name}
                                            </label>
                                        ) : (
                                            <p className="mb-2 text-sm font-semibold text-slate-700">{category.name}</p>
                                        )}

                                        <div className={cn('grid gap-x-4 gap-y-1.5 sm:grid-cols-2 lg:grid-cols-3', hasGroupCheckbox && 'pl-6')}>
                                            {category.items.map((item) => (
                                                <label key={item.id} className="flex items-center gap-2 text-sm text-slate-600">
                                                    <input
                                                        type="checkbox"
                                                        checked={selected.has(item.id)}
                                                        disabled={readOnly}
                                                        onChange={(event) => toggle([item.id], event.target.checked)}
                                                        className="h-4 w-4 accent-primary"
                                                    />
                                                    <span className={item.status === 'INACTIVE' ? 'text-slate-400 line-through' : undefined}>
                                                        {item.name}
                                                    </span>
                                                </label>
                                            ))}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );
}
