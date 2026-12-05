<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { voteCelebrationKey } from '@/lib/vote-celebration';

const props = defineProps<{ pollId: number; participantId: number | null }>();
const canvas = ref<HTMLCanvasElement | null>(null);
const active = ref(false);
const colors = [
    '#5200FF',
    '#CCFF00',
    '#38CFEA',
    '#FF4AA2',
    '#FFBE3D',
    '#A78BFA',
];
const duration = 3.65;
let frame = 0;
let motion: MediaQueryList | undefined;

const stop = () => {
    cancelAnimationFrame(frame);
    if (canvas.value && active.value) {
        canvas.value.width = 0;
        canvas.value.height = 0;
    }
    active.value = false;
};

const stopForReducedMotion = (event: MediaQueryListEvent) => {
    if (event.matches) stop();
};

const celebrate = () => {
    if (document.hidden) return;
    document.removeEventListener('visibilitychange', celebrate);
    if (motion?.matches || !canvas.value) return;

    const surface = canvas.value;
    const key = voteCelebrationKey(props.pollId, props.participantId);
    let context: CanvasRenderingContext2D | null;
    try {
        if (localStorage.getItem(key)) return;
        context = surface.getContext('2d');
        if (!context) return;
        localStorage.setItem(key, '1');
    } catch {
        // Si no se puede recordar la visita, evitar repetir el efecto.
        return;
    }

    const random = (min: number, max: number) =>
        min + Math.random() * (max - min);
    const count = window.innerWidth < 640 ? 130 : 195;
    const pieces = Array.from({ length: count }, (_, index) => ({
        side: index % 2 === 0 ? 1 : -1,
        originY: random(0.36, 0.53),
        delay: random(0, 0.15),
        reach: random(0.27, 0.91),
        lift: random(-1.65, 0.8),
        sway: random(6, 24),
        angle: random(0, Math.PI * 2),
        spin: random(-6, 6),
        flip: random(3.5, 8),
        width: random(5.5, 11),
        height: random(3, 6.5),
        color: colors[index % colors.length],
    }));

    let start: number | undefined;
    const draw = (timestamp: number) => {
        start ??= timestamp;
        const time = (timestamp - start) / 1000;
        if (time >= duration) {
            stop();
            return;
        }

        const width = window.innerWidth;
        const height = window.innerHeight;
        const scale = Math.min(window.devicePixelRatio || 1, 2);
        const pixelWidth = Math.round(width * scale);
        const pixelHeight = Math.round(height * scale);
        if (surface.width !== pixelWidth || surface.height !== pixelHeight) {
            surface.width = pixelWidth;
            surface.height = pixelHeight;
        }

        context.setTransform(scale, 0, 0, scale, 0, 0);
        context.clearRect(0, 0, width, height);
        context.globalAlpha = Math.min(1, (duration - time) / 0.65);

        for (const piece of pieces) {
            const age = time - piece.delay;
            if (age <= 0) continue;

            // Salida rápida desde el borde, seguida de una caída que gana velocidad.
            const spread = 1 - Math.exp(-4.2 * age);
            const originX = piece.side === 1 ? -8 : width + 8;
            const x =
                originX +
                piece.side * piece.reach * width * spread +
                piece.sway * Math.sin(age * 5) * spread;
            const y =
                (piece.originY +
                    (piece.lift * (1 - Math.exp(-2.2 * age))) / 2.2 +
                    0.12 * age ** 2) *
                height;
            if (y < -12 || y > height + 12) continue;

            context.save();
            context.translate(x, y);
            context.rotate(piece.angle + piece.spin * time);
            context.scale(
                1,
                Math.max(
                    0.22,
                    Math.abs(Math.cos(piece.angle + piece.flip * time)),
                ),
            );
            context.fillStyle = piece.color;
            context.fillRect(
                -piece.width / 2,
                -piece.height / 2,
                piece.width,
                piece.height,
            );
            context.restore();
        }

        frame = requestAnimationFrame(draw);
    };

    active.value = true;
    frame = requestAnimationFrame(draw);
};

onMounted(() => {
    motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    motion.addEventListener('change', stopForReducedMotion);
    document.addEventListener('visibilitychange', celebrate);
    celebrate();
});

onBeforeUnmount(() => {
    document.removeEventListener('visibilitychange', celebrate);
    motion?.removeEventListener('change', stopForReducedMotion);
    stop();
});
</script>

<template>
    <canvas
        v-show="active"
        ref="canvas"
        class="pointer-events-none fixed inset-0 z-30 h-full w-full motion-reduce:hidden"
        aria-hidden="true"
    />
</template>
