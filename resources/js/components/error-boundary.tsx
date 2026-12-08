import { router } from '@inertiajs/react';
import { AlertTriangle, RefreshCw } from 'lucide-react';
import { Component, type ErrorInfo, type ReactNode } from 'react';

type ErrorBoundaryProps = { children: ReactNode };
type ErrorBoundaryState = { error: Error | null };

/**
 * Bila sebuah halaman gagal ditampilkan (mis. data backend berbentuk tak terduga),
 * pengguna melihat pesan & tombol muat ulang, bukan layar kosong.
 * Pesan otomatis hilang saat pengguna berpindah halaman.
 */
export default class ErrorBoundary extends Component<ErrorBoundaryProps, ErrorBoundaryState> {
    state: ErrorBoundaryState = { error: null };

    private removeNavigateListener?: () => void;

    static getDerivedStateFromError(error: Error): ErrorBoundaryState {
        return { error };
    }

    componentDidMount(): void {
        this.removeNavigateListener = router.on('navigate', () => {
            if (this.state.error) {
                this.setState({ error: null });
            }
        });
    }

    componentWillUnmount(): void {
        this.removeNavigateListener?.();
    }

    componentDidCatch(error: Error, info: ErrorInfo): void {
        console.error('Halaman gagal ditampilkan:', error, info.componentStack);
    }

    render(): ReactNode {
        if (!this.state.error) {
            return this.props.children;
        }

        return (
            <div className="flex min-h-screen items-center justify-center bg-surface p-6">
                <div className="w-full max-w-md rounded-2xl border border-line bg-white p-6 text-center shadow-sm">
                    <div className="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-amber-50 text-amber-600">
                        <AlertTriangle size={24} />
                    </div>
                    <h1 className="text-lg font-bold text-navy">Halaman gagal ditampilkan</h1>
                    <p className="mt-2 text-sm leading-6 text-slate-500">
                        Data dari server tidak bisa ditampilkan di halaman ini. Data Anda yang sudah disimpan tetap aman. Coba muat ulang, atau kembali ke halaman sebelumnya.
                    </p>
                    <div className="mt-5 flex flex-wrap justify-center gap-2">
                        <button
                            type="button"
                            onClick={() => window.history.back()}
                            className="rounded-xl border border-line px-4 py-2.5 text-sm font-semibold text-slate-600 hover:border-primary"
                        >
                            Kembali
                        </button>
                        <button
                            type="button"
                            onClick={() => window.location.reload()}
                            className="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy"
                        >
                            <RefreshCw size={16} />
                            Muat ulang
                        </button>
                    </div>
                </div>
            </div>
        );
    }
}
