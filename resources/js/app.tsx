import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

const DEFAULT_TITLE = 'MEIDAC | Portal Pasien';

createInertiaApp({
    title: (title) => (title ? `${title} | MEIDAC` : DEFAULT_TITLE),

    resolve: (name) => {
        const pages = import.meta.glob('./pages/**/*.tsx', { eager: true });
        const page = pages[`./pages/${name}.tsx`];

        if (!page) {
            throw new Error(`Halaman "${name}" tidak ditemukan di resources/js/pages.`);
        }

        return page as never;
    },

    setup({ el, App, props }) {
        if (el) {
            createRoot(el).render(<App {...props} />);
        }
    },

    progress: {
        color: '#2878B9',
    },
});
