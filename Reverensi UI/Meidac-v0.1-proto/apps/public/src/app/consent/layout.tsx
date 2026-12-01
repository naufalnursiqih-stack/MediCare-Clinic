
import type { ReactNode } from "react";
import { ConsentProvider } from "@/components/consent/ConsentContext";

export default function ConsentLayout({
  children,
}: {
  children: ReactNode;
}) {
  return <ConsentProvider>{children}</ConsentProvider>;
}
