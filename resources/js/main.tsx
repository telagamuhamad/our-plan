import '@/styles/app.css';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MotionConfig } from 'motion/react';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { RouterProvider } from 'react-router';
import { createAppRouter } from '@/app/router';
import { ApiError } from '@/lib/api';
import { listenForInstallPrompt } from '@/lib/install';
import { listenForPushNavigation } from '@/lib/push';
import { watchSystemTheme } from '@/lib/theme';

listenForInstallPrompt();
watchSystemTheme();

const queryClient = new QueryClient({
    defaultOptions: {
        queries: {
            // Error 4xx (mis. 401/403/404) tidak akan berubah bila diulang.
            retry: (failureCount, error) => !(error instanceof ApiError && error.status >= 400 && error.status < 500) && failureCount < 2,
            // Data diperbarui saat app dibuka lagi dari background.
            refetchOnWindowFocus: true,
        },
        mutations: { retry: false },
    },
});

const router = createAppRouter();

// Ketuk notifikasi saat app sudah terbuka: service worker meminta pindah halaman.
listenForPushNavigation((path) => void router.navigate(path));

createRoot(document.getElementById('app')!).render(
    <StrictMode>
        <QueryClientProvider client={queryClient}>
            {/* Animasi otomatis dimatikan bila user memilih "kurangi gerakan". */}
            <MotionConfig reducedMotion="user">
                <RouterProvider router={router} />
            </MotionConfig>
        </QueryClientProvider>
    </StrictMode>,
);
