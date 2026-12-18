/** Enlace para abrir un chat; a los números de 10 dígitos les pone la lada de México. */
export const whatsappUrl = (number: string | null | undefined, text = '') => {
    const digits = (number ?? '').replace(/\D/g, '');

    if (!digits) {
        return '';
    }

    return `https://wa.me/${digits.length === 10 ? `52${digits}` : digits}${text ? `?text=${encodeURIComponent(text)}` : ''}`;
};
