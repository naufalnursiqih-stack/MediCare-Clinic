import { Monitor, Printer } from 'lucide-react';
import { QRCodeSVG } from 'qrcode.react';

import { Panel } from '@/components/cms/ui';
import CmsLayout from '@/layouts/cms-layout';
import { buttonClass } from '@/lib/cms';
import { formatLongDate } from '@/lib/utils';

type ArrivalQrProps = {
    /** Alamat QR hari ini (kode berganti setiap hari). */
    url: string;
    date: string;
    /** Alamat layar TV antrean ruang tunggu. */
    displayUrl: string;
};

/**
 * QR kedatangan harian untuk meja klinik. Pasien memindai QR ini dengan HP-nya,
 * lalu menekan "Saya sudah tiba di klinik" untuk mendapat nomor antrean.
 */
export default function ArrivalQr({ url, date, displayUrl }: ArrivalQrProps) {
    return (
        <CmsLayout
            title="QR kedatangan"
            description={`Berlaku ${formatLongDate(date)}. Tampilkan atau cetak setiap pagi; QR berganti otomatis setiap hari.`}
            actions={
                <div className="flex gap-2 print:hidden">
                    <a href={displayUrl} target="_blank" rel="noreferrer" className={buttonClass.secondary}>
                        <Monitor size={16} />
                        Buka layar TV antrean
                    </a>
                    <button type="button" onClick={() => window.print()} className={buttonClass.primary}>
                        <Printer size={16} />
                        Cetak
                    </button>
                </div>
            }
        >
            <Panel>
                <div className="flex flex-col items-center gap-5 py-6 text-center">
                    <p className="text-2xl font-bold text-navy">Sudah tiba di klinik?</p>
                    <p className="max-w-md text-sm text-slate-600">
                        Pindai QR ini dengan kamera HP Anda, lalu tekan <b>Saya sudah tiba di klinik</b> untuk mendapatkan nomor antrean.
                    </p>
                    <div className="rounded-2xl border border-line bg-white p-5">
                        <QRCodeSVG value={url} size={280} marginSize={1} />
                    </div>
                    <p className="text-xs text-slate-400">{formatLongDate(date)}</p>
                </div>
            </Panel>
        </CmsLayout>
    );
}
