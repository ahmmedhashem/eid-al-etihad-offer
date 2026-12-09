import { useEffect } from 'react';

const IDLE_MS = 5 * 60 * 1000;

/**
 * A dashboard tab left in the background can outlive the sign-in (2 hours without activity). Its page
 * still looks signed in, but every save is then rejected. When the tab comes back into view after a
 * while, ask the server: this keeps a live sign-in fresh, and if it has ended, go to the sign-in page
 * right away instead of letting the next Save fail.
 */
export function useSessionCheck() {
    useEffect(() => {
        let hiddenAt = document.visibilityState === 'hidden' ? Date.now() : 0;

        const check = async () => {
            try {
                const res = await fetch('/dashboard/session', {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    redirect: 'manual',
                });
                if (res.status === 401 || res.type === 'opaqueredirect') {
                    window.location.href = '/login';
                }
            } catch {
                // Offline or server busy: the next real request will tell.
            }
        };

        const onVisibility = () => {
            if (document.visibilityState === 'hidden') {
                hiddenAt = Date.now();
            } else if (hiddenAt && Date.now() - hiddenAt > IDLE_MS) {
                hiddenAt = 0;
                check();
            }
        };

        document.addEventListener('visibilitychange', onVisibility);
        return () => document.removeEventListener('visibilitychange', onVisibility);
    }, []);
}
