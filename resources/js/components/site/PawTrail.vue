<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Camino de huellas de una sección: entra por una orilla, cruza y sale por la otra.
 * Las secciones pares se voltean por CSS, así el camino sigue de una a otra.
 */
type Step = { x: number; y: number; angle: number; size: number };

/** Giro extra de cada pisada, para que no se vean calcadas. */
const turns = [-16, 12, 4, -10, 20, -5, 14, -20];

/** `sparse`: la mitad de huellas, para páginas donde hay que concentrarse. */
const props = defineProps<{ sparse?: boolean }>();

const root = ref<SVGSVGElement>();
const steps = ref<Step[]>([]);
let observer: ResizeObserver | undefined;

const draw = (w: number, h: number) => {
    const small = w < 700;
    const gap = (small ? 27 : 40) * (props.sparse ? 2.2 : 1);
    const side = small ? 7 : 12;
    const edge = small ? 18 : Math.max(26, w * 0.04);
    const top = small ? 16 : 22;
    const dip = Math.min(h * 0.3, small ? 36 : 62);

    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute(
        'd',
        `M${edge} 0 C${edge} ${top} ${w * 0.1} ${top} ${w * 0.2} ${top} S${w * 0.42} ${dip} ${w * 0.56} ${dip} S${w * 0.74} ${top} ${w * 0.84} ${top} S${w - edge} ${top + 20} ${w - edge} ${Math.min(h * 0.5, 150)} L${w - edge} ${h}`,
    );

    const length = path.getTotalLength();
    const count = Math.max(1, Math.round(length / gap));

    steps.value = Array.from({ length: count }, (_, i) => {
        const at = ((i + 0.5) * length) / count;
        const a = path.getPointAtLength(at - 1);
        const b = path.getPointAtLength(at + 1);
        const angle = Math.atan2(b.y - a.y, b.x - a.x);
        const foot = i % 2 ? side : -side;

        return {
            x: (a.x + b.x) / 2 - Math.sin(angle) * foot,
            y: (a.y + b.y) / 2 + Math.cos(angle) * foot,
            angle: (angle * 180) / Math.PI + 90 + turns[i % turns.length],
            size: (small ? 16 : 25) + (i % 3) * (small ? 1 : 2),
        };
    });
};

onMounted(() => {
    observer = new ResizeObserver(([entry]) => draw(entry.contentRect.width, entry.contentRect.height));
    observer.observe(root.value!);
});
onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
    <svg ref="root" class="s-trail" aria-hidden="true">
        <image
            v-for="(s, i) in steps"
            :key="i"
            href="/images/huella.webp"
            :width="s.size"
            :height="s.size"
            :transform="`translate(${s.x} ${s.y}) rotate(${s.angle}) translate(${-s.size / 2} ${-s.size / 2})`"
        />
    </svg>
</template>
