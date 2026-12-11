import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import type { FlashToast } from '@/types/ui';

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
            return;
        }

        toast[data.type](data.message);
    });
}

/**
 * Common HTTP errors of a visit become a toast instead of the raw error page
 * Inertia shows in a modal (e.g. clicking «Eliminar» on something already deleted).
 * In development, server errors (5xx) keep the modal because it has the trace.
 */
export function initializeHttpErrorToasts(): void {
    router.on('httpException', (event) => {
        const status = event.detail.response.status;

        switch (status) {
            case 403:
                toast.error('No tienes permiso para hacer esto.');
                break;
            case 404:
                // No automatic reload: if the current page itself is gone it would loop.
                toast.error(
                    'No se encontró: puede que ya se haya eliminado. Recarga la página.',
                );
                break;
            case 419:
                toast.error('Tu sesión expiró. Recargando la página…');
                window.location.reload();
                break;
            case 429:
                toast.error(
                    'Demasiados intentos. Espera un momento y vuelve a probar.',
                );
                break;
            default:
                if (status < 500 || import.meta.env.DEV) {
                    return;
                }

                toast.error('Algo salió mal en el servidor. Intenta de nuevo.');
        }

        return false;
    });
}
