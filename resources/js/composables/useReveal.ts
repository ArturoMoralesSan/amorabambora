import { usePage } from '@inertiajs/vue3';
import { nextTick, onBeforeUnmount, onMounted, watch } from 'vue';

/** Lo que entra con animación al aparecer en pantalla. El formulario de reservar no: ahí estorbaría. */
const TARGETS = [
    '.s-section .s-head',
    '.s-band .s-head',
    '.s-block .s-head',
    '.s-block h2',
    '.s-section h2',
    '.s-message > *',
    '.s-trust > div',
    '.s-area',
    '.s-offer',
    '.s-card',
    '.s-product',
    '.s-prices',
    '.s-about > *',
    '.s-gallery > *',
    '.s-closing > .s-wrap',
    '.r-card',
].join(',');

/**
 * Anima las secciones del sitio conforme se bajan.
 * Se marca con data-reveal (no con clases) para que Vue no lo borre al actualizar;
 * sin este código, o con las animaciones apagadas en el equipo, todo se ve normal.
 */
export const useReveal = () => {
    const page = usePage();
    let observer: IntersectionObserver | undefined;

    const start = () => {
        observer?.disconnect();

        if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        observer = new IntersectionObserver(
            (entries) => {
                // Los que aparecen juntos entran uno tras otro.
                entries
                    .filter((e) => e.isIntersecting)
                    .forEach((e, i) => {
                        const el = e.target as HTMLElement;
                        el.style.setProperty('--reveal-delay', `${Math.min(i, 6) * 80}ms`);
                        el.dataset.reveal = 'in';
                        observer?.unobserve(el);
                    });
            },
            { rootMargin: '0px 0px -8% 0px', threshold: 0.05 },
        );

        document.querySelectorAll<HTMLElement>(TARGETS).forEach((el) => {
            // Nada de animar algo dentro de otra cosa que ya se anima, ni repetir lo ya visto.
            if (el.dataset.reveal || el.parentElement?.closest('[data-reveal]') || el.closest('.b-form, .b-layout')) {
                return;
            }

            el.dataset.reveal = 'wait';
            observer?.observe(el);
        });
    };

    onMounted(start);
    watch(
        () => [page.component, page.url],
        () => nextTick(start),
    );
    onBeforeUnmount(() => observer?.disconnect());
};
