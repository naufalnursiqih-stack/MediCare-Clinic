import type { Metadata } from "next";
import "./globals.css";

export const metadata: Metadata = {
  title: "MEIDAC | Portal Pasien",
  description:
    "Portal pasien Klinik Sagraha Husada untuk pendaftaran layanan kesehatan.",
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="id">
      <body className="min-h-screen bg-white font-sans text-slate-900 antialiased">
        {children}
      </body>
    </html>
  );
}