import { createContext, useContext, useState, type ReactNode } from 'react';

import type { ConsentDecision, ConsentDocumentKey } from '@/types';

type Decisions = Partial<Record<ConsentDocumentKey, ConsentDecision | null>>;

type ConsentContextValue = {
    /** Persetujuan pasien per dokumen (`AGREE` = sudah dicentang, `null` = belum). */
    decisions: Decisions;
    setDecision: (key: ConsentDocumentKey, decision: ConsentDecision | null) => void;

    /** Gambar tanda tangan (data URL PNG). */
    signature: string | null;
    setSignature: (signature: string | null) => void;

    isPreviewOpen: boolean;
    setIsPreviewOpen: (isOpen: boolean) => void;
};

const ConsentContext = createContext<ConsentContextValue | null>(null);

const EMPTY_DECISIONS: Decisions = {};

/**
 * Menyimpan persetujuan yang sudah dicentang selama pasien berpindah antara halaman
 * `/consent` dan halaman baca dokumen `/consent/{document}`.
 */
export function ConsentProvider({ children }: { children: ReactNode }) {
    const [decisions, setDecisions] = useState<Decisions>(EMPTY_DECISIONS);
    const [signature, setSignature] = useState<string | null>(null);
    const [isPreviewOpen, setIsPreviewOpen] = useState(false);

    function setDecision(key: ConsentDocumentKey, decision: ConsentDecision | null) {
        setDecisions((previous) => ({ ...previous, [key]: decision }));
    }

    return (
        <ConsentContext.Provider
            value={{ decisions, setDecision, signature, setSignature, isPreviewOpen, setIsPreviewOpen }}
        >
            {children}
        </ConsentContext.Provider>
    );
}

export function useConsent(): ConsentContextValue {
    const context = useContext(ConsentContext);

    if (!context) {
        throw new Error('useConsent harus digunakan di dalam ConsentProvider.');
    }

    return context;
}
