import { usePage } from '@inertiajs/vue3';

/** Permisos del usuario, para mostrar u ocultar botones. El servidor siempre vuelve a revisar. */
export function useCan() {
    const page = usePage();

    return (permission: string): boolean => {
        const can = (page.props.auth as { can?: string[] }).can ?? [];

        return can.includes('*') || can.includes(permission);
    };
}
