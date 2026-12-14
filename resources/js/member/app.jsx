import '@fontsource-variable/dm-sans';
import '../../css/member-react.css';
import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

const pages = import.meta.glob('./pages/*.jsx');

createInertiaApp({
    title: (title) => title + ' · Training SME',
    resolve: (name) => pages['./pages/' + name + '.jsx'](),
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: { color: '#1258a6' },
});
