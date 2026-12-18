const currency = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });

export const money = (value: number | string | null | undefined): string => currency.format(Number(value ?? 0));

/** "2026-12-24" es un día del calendario: se lee en hora local para que no se recorra. */
const parse = (value: string): Date => new Date(/^\d{4}-\d{2}-\d{2}$/.test(value) ? `${value}T12:00:00` : value);

export const date = (value: string | null | undefined, options: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'short', year: 'numeric' }): string =>
    value ? parse(value).toLocaleDateString('es-MX', options) : '—';

export const longDate = (value: string): string => date(value, { weekday: 'long', day: 'numeric', month: 'long' });

export const dateTime = (value: string | null | undefined): string =>
    value ? parse(value).toLocaleString('es-MX', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '—';

/** Fecha local en formato AAAA-MM-DD, con días de diferencia opcionales. */
export const isoDate = (days = 0, from?: string): string => {
    const d = from ? parse(from) : new Date();
    d.setDate(d.getDate() + days);

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

/** Ruta pública de una imagen guardada en public/ */
export const image = (path: string | null | undefined, fallback = 'images/logo.png'): string => `/${path || fallback}`;

export const STATUS_BADGE: Record<string, string> = {
    pending: 'badge-amber',
    confirmed: 'badge-blue',
    in_progress: 'badge-purple',
    completed: 'badge-green',
    cancelled: 'badge-red',
    expired: 'badge-red',
    approved: 'badge-green',
    refunded: 'badge-amber',
};
