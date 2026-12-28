import '../css/app.css';
import 'goey-toast/styles.css';
import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import type { ComponentType } from 'react';

type PageModule = {
    default: ComponentType<Record<string, unknown>>;
};

createInertiaApp({
    title: (title) => (title ? `${title} | AI Accountant` : 'AI Accountant'),
    resolve: async (name) => {
        const pages = import.meta.glob<PageModule>([
            './Pages/**/*.tsx',
            '!./Pages/**/*.test.tsx',
            '!./Pages/**/*.spec.tsx',
        ]);
        const loader = pages[`./Pages/${name}.tsx`];

        if (!loader) {
            throw new Error(`Inertia page not found: ${name}`);
        }

        const page = await loader();

        return page.default;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
