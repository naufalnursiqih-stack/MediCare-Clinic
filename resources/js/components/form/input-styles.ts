import { cn } from '@/lib/utils';

const baseInput =
    'w-full rounded-xl border border-[#DCE5EF] bg-white px-4 py-3 text-sm text-navy outline-none transition placeholder:text-slate-400 focus:border-primary focus:ring-2 focus:ring-primary/10 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400';

const errorInput = 'border-red-400 focus:border-red-500 focus:ring-red-100';

/** Class untuk input, textarea, dan select. Berwarna merah bila ada error. */
export function inputClass(error?: string, extra?: string): string {
    return cn(baseInput, error && errorInput, extra);
}
