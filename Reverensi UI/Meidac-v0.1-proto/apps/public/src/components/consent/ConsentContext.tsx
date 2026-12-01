
"use client";

import {
  createContext,
  useContext,
  useState,
  type ReactNode,
} from "react";

export type ConsentDecision = "AGREE" | "DISAGREE";
export type HIVConsentDecision = "AGREE" | "DECLINE";

interface ConsentContextValue {
  mcuConsent: ConsentDecision | null;
  hivTestConsent: HIVConsentDecision | null;
  narcoticsConsent: ConsentDecision | null;

  signatureData: string | null;
  isPreviewOpen: boolean;

  setMcuConsent: (value: ConsentDecision) => void;
  setHivTestConsent: (value: HIVConsentDecision) => void;
  setNarcoticsConsent: (value: ConsentDecision) => void;

  setSignatureData: (value: string | null) => void;
  setIsPreviewOpen: (value: boolean) => void;
}

const ConsentContext = createContext<ConsentContextValue | null>(null);

export function ConsentProvider({
  children,
}: {
  children: ReactNode;
}) {
  const [mcuConsent, setMcuConsent] =
    useState<ConsentDecision | null>(null);

  const [hivTestConsent, setHivTestConsent] =
    useState<HIVConsentDecision | null>(null);

  const [narcoticsConsent, setNarcoticsConsent] =
    useState<ConsentDecision | null>(null);

  const [signatureData, setSignatureData] =
    useState<string | null>(null);

  const [isPreviewOpen, setIsPreviewOpen] = useState(false);

  return (
    <ConsentContext.Provider
      value={{
        mcuConsent,
        hivTestConsent,
        narcoticsConsent,
        signatureData,
        isPreviewOpen,
        setMcuConsent,
        setHivTestConsent,
        setNarcoticsConsent,
        setSignatureData,
        setIsPreviewOpen,
      }}
    >
      {children}
    </ConsentContext.Provider>
  );
}

export function useConsent() {
  const context = useContext(ConsentContext);

  if (!context) {
    throw new Error(
      "useConsent harus digunakan di dalam ConsentProvider."
    );
  }

  return context;
}
