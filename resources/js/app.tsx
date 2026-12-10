import { createInertiaApp } from '@inertiajs/react';

const appName = 'AMG Training Review';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    progress: {
        color: '#087AA5',
    },
});
