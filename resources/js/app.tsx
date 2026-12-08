import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

import ErrorBoundary from '@/components/error-boundary';

const DEFAULT_TITLE = 'MEIDAC | Portal Pasien';

createInertiaApp({
    title: (title) => (title ? `${title} | MEIDAC` : DEFAULT_TITLE),

    // Setiap halaman jadi file JS terpisah dan baru diunduh saat dibuka.
    resolve: async (name) => {
        const pages = import.meta.glob('./pages/**/*.tsx');
        const page = pages[`./pages/${name}.tsx`];

        if (!page) {
            throw new Error(`Halaman "${name}" tidak ditemukan di resources/js/pages.`);
        }

        return (await page()) as never;
    },

    setup({ el, App, props }) {
        if (el) {
            createRoot(el).render(
                <ErrorBoundary>
                    <App {...props} />
                </ErrorBoundary>,
            );
        }
    },

    progress: {
        color: '#2878B9',
    },
});
