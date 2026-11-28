<script setup lang="ts">
import { RotateCw, ZoomIn, ZoomOut } from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

/**
 * Square crop of a picked picture: the image is panned and zoomed inside a
 * round frame — the same shape the avatar is shown in — so the face ends up
 * where the user wants it. The result is a fresh square file; the original is
 * never uploaded.
 */
const props = defineProps<{ file: File | null }>();

const emit = defineEmits<{ cropped: [file: File]; cancel: [] }>();

/** The side of the stored picture, in pixels. */
const OUTPUT_SIZE = 512;

const MIN_ZOOM = 1;
const MAX_ZOOM = 5;

const open = computed(() => props.file !== null);

const canvas = ref<HTMLCanvasElement | null>(null);
const frameSize = ref(288);

/** The picked file as an image, and the same image with the rotation applied. */
const image = ref<HTMLImageElement | null>(null);
const source = ref<HTMLImageElement | HTMLCanvasElement | null>(null);
const sourceWidth = ref(0);
const sourceHeight = ref(0);

const rotation = ref(0);
const zoom = ref(1);
const offset = ref({ x: 0, y: 0 });

const loading = ref(false);
const failed = ref(false);
const saving = ref(false);

let objectUrl: string | null = null;

/** Scale at which the picture exactly covers the frame. */
const baseScale = computed(() => {
    if (sourceWidth.value === 0 || sourceHeight.value === 0) {
        return 1;
    }

    return Math.max(
        frameSize.value / sourceWidth.value,
        frameSize.value / sourceHeight.value,
    );
});

watch(
    () => props.file,
    (file) => {
        if (file === null) {
            release();

            return;
        }

        load(file);
    },
);

onMounted(() => window.addEventListener('resize', onResize));

onBeforeUnmount(() => {
    window.removeEventListener('resize', onResize);
    release();
});

/** The frame grows and shrinks with the dialog: keep the crop where it was. */
function onResize(): void {
    if (source.value === null) {
        return;
    }

    const previous = frameSize.value;

    measureFrame();

    if (previous > 0 && frameSize.value !== previous) {
        const ratio = frameSize.value / previous;

        offset.value = { x: offset.value.x * ratio, y: offset.value.y * ratio };
    }

    clampOffset();
    draw();
}

function release(): void {
    if (objectUrl !== null) {
        URL.revokeObjectURL(objectUrl);
        objectUrl = null;
    }

    image.value = null;
    source.value = null;
    saving.value = false;
}

async function load(file: File): Promise<void> {
    release();

    loading.value = true;
    failed.value = false;
    rotation.value = 0;
    zoom.value = 1;
    offset.value = { x: 0, y: 0 };

    objectUrl = URL.createObjectURL(file);

    const element = new Image();

    element.onload = async () => {
        image.value = element;
        loading.value = false;

        await nextTick();

        measureFrame();
        applyRotation();

        // The dialog animates in: measure again once it has its final width.
        requestAnimationFrame(onResize);
    };

    element.onerror = () => {
        loading.value = false;
        failed.value = true;
    };

    element.src = objectUrl;
}

/** The frame is responsive, so the geometry is read from the rendered canvas. */
function measureFrame(): void {
    const width = canvas.value?.parentElement?.clientWidth ?? 0;

    if (width > 0) {
        frameSize.value = width;
    }
}

/**
 * Bake the current rotation into an offscreen canvas, so panning and zooming
 * always work on an upright picture.
 */
function applyRotation(): void {
    const element = image.value;

    if (element === null) {
        return;
    }

    const width = element.naturalWidth;
    const height = element.naturalHeight;

    if (rotation.value === 0) {
        source.value = element;
        sourceWidth.value = width;
        sourceHeight.value = height;
    } else {
        const rotated = document.createElement('canvas');
        const turned = rotation.value % 180 !== 0;

        rotated.width = turned ? height : width;
        rotated.height = turned ? width : height;

        const context = rotated.getContext('2d');

        if (context === null) {
            failed.value = true;

            return;
        }

        context.translate(rotated.width / 2, rotated.height / 2);
        context.rotate((rotation.value * Math.PI) / 180);
        context.drawImage(element, -width / 2, -height / 2);

        source.value = rotated;
        sourceWidth.value = rotated.width;
        sourceHeight.value = rotated.height;
    }

    clampOffset();
    draw();
}

function rotate(): void {
    rotation.value = (rotation.value + 90) % 360;
    offset.value = { x: 0, y: 0 };

    applyRotation();
}

/** How far the picture may be moved while still covering the whole frame. */
function limits(): { x: number; y: number } {
    const scale = baseScale.value * zoom.value;

    return {
        x: Math.max(0, (sourceWidth.value * scale - frameSize.value) / 2),
        y: Math.max(0, (sourceHeight.value * scale - frameSize.value) / 2),
    };
}

function clampOffset(): void {
    const limit = limits();

    offset.value = {
        x: Math.min(limit.x, Math.max(-limit.x, offset.value.x)),
        y: Math.min(limit.y, Math.max(-limit.y, offset.value.y)),
    };
}

function setZoom(value: number): void {
    zoom.value = Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, value));

    clampOffset();
    draw();
}

function onZoomInput(event: Event): void {
    setZoom(Number((event.target as HTMLInputElement).value));
}

function onWheel(event: WheelEvent): void {
    setZoom(zoom.value * (event.deltaY > 0 ? 0.92 : 1.08));
}

let pointer: { id: number; x: number; y: number } | null = null;

function onPointerDown(event: PointerEvent): void {
    if (source.value === null) {
        return;
    }

    pointer = { id: event.pointerId, x: event.clientX, y: event.clientY };
    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
}

function onPointerMove(event: PointerEvent): void {
    if (pointer === null || pointer.id !== event.pointerId) {
        return;
    }

    offset.value = {
        x: offset.value.x + (event.clientX - pointer.x),
        y: offset.value.y + (event.clientY - pointer.y),
    };

    pointer = { id: event.pointerId, x: event.clientX, y: event.clientY };

    clampOffset();
    draw();
}

function onPointerUp(event: PointerEvent): void {
    if (pointer !== null && pointer.id === event.pointerId) {
        (event.currentTarget as HTMLElement).releasePointerCapture(
            event.pointerId,
        );
        pointer = null;
    }
}

/** Nudge the picture with the arrow keys, so the crop is reachable without a mouse. */
function onKeydown(event: KeyboardEvent): void {
    const steps: Record<string, [number, number]> = {
        ArrowLeft: [-8, 0],
        ArrowRight: [8, 0],
        ArrowUp: [0, -8],
        ArrowDown: [0, 8],
    };

    const step = steps[event.key];

    if (step === undefined) {
        return;
    }

    event.preventDefault();

    offset.value = { x: offset.value.x + step[0], y: offset.value.y + step[1] };

    clampOffset();
    draw();
}

/**
 * Paint the visible part of the picture into a square of the given side. The
 * preview and the saved file share this geometry, so what the frame shows is
 * exactly what gets stored.
 */
function paint(context: CanvasRenderingContext2D, size: number): void {
    const element = source.value;

    if (element === null) {
        return;
    }

    const ratio = size / frameSize.value;
    const scale = baseScale.value * zoom.value * ratio;
    const width = sourceWidth.value * scale;
    const height = sourceHeight.value * scale;

    context.drawImage(
        element,
        size / 2 - width / 2 + offset.value.x * ratio,
        size / 2 - height / 2 + offset.value.y * ratio,
        width,
        height,
    );
}

function draw(): void {
    const element = canvas.value;

    if (element === null || source.value === null) {
        return;
    }

    const pixels = window.devicePixelRatio || 1;
    const size = frameSize.value;

    element.width = Math.round(size * pixels);
    element.height = Math.round(size * pixels);
    element.style.height = `${size}px`;

    const context = element.getContext('2d');

    if (context === null) {
        return;
    }

    context.setTransform(pixels, 0, 0, pixels, 0, 0);
    context.clearRect(0, 0, size, size);

    paint(context, size);
}

/**
 * The side of the saved square: {@see OUTPUT_SIZE}, or the crop's own
 * resolution when it is smaller, so a small picture is never blown up.
 */
function outputSize(): number {
    const visible = frameSize.value / (baseScale.value * zoom.value);

    return Math.max(64, Math.min(OUTPUT_SIZE, Math.round(visible)));
}

/** JPEG for photos, PNG only when the picked file was a PNG, to keep transparency. */
const outputType = computed(() =>
    props.file?.type === 'image/png' ? 'image/png' : 'image/jpeg',
);

function outputName(): string {
    const name = props.file?.name ?? 'profilkep';
    const base = name.replace(/\.[^.]+$/, '') || 'profilkep';

    return `${base}.${outputType.value === 'image/png' ? 'png' : 'jpg'}`;
}

function apply(): void {
    if (source.value === null || saving.value) {
        return;
    }

    const size = outputSize();
    const target = document.createElement('canvas');

    target.width = size;
    target.height = size;

    const context = target.getContext('2d');

    if (context === null) {
        failed.value = true;

        return;
    }

    // JPEG has no transparency: anything the picture does not cover is white.
    if (outputType.value === 'image/jpeg') {
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, size, size);
    }

    paint(context, size);

    saving.value = true;

    target.toBlob(
        (blob) => {
            saving.value = false;

            if (blob === null) {
                failed.value = true;

                return;
            }

            emit(
                'cropped',
                new File([blob], outputName(), { type: outputType.value }),
            );
        },
        outputType.value,
        0.92,
    );
}

function cancel(): void {
    emit('cancel');
}

function onOpenChange(value: boolean): void {
    if (!value) {
        cancel();
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="onOpenChange">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Profilkép kivágása</DialogTitle>
                <DialogDescription>
                    Húzd a képet a helyére és nagyítsd rá, hogy az arc a kör
                    közepére kerüljön. A kép négyzetesen mentődik.
                </DialogDescription>
            </DialogHeader>

            <p v-if="failed" class="text-sm text-destructive">
                A képet nem sikerült beolvasni. Próbálj meg másik fájlt
                feltölteni.
            </p>

            <div
                class="relative aspect-square w-full touch-none overflow-hidden rounded-lg bg-muted select-none"
                :class="
                    loading
                        ? 'animate-pulse'
                        : 'cursor-grab active:cursor-grabbing'
                "
                tabindex="0"
                role="application"
                aria-label="Kép mozgatása a kivágáshoz"
                @pointerdown="onPointerDown"
                @pointermove="onPointerMove"
                @pointerup="onPointerUp"
                @pointercancel="onPointerUp"
                @wheel.prevent="onWheel"
                @keydown="onKeydown"
            >
                <canvas ref="canvas" class="block w-full" />
                <!-- The ring masks everything outside the circle the avatar shows. -->
                <div
                    class="pointer-events-none absolute inset-0 rounded-full border-2 border-white/70 shadow-[0_0_0_9999px_rgba(0,0,0,0.45)]"
                    aria-hidden="true"
                />
            </div>

            <div class="flex items-center gap-3">
                <ZoomOut class="size-4 shrink-0 text-muted-foreground" />
                <input
                    type="range"
                    class="h-1.5 w-full cursor-pointer appearance-none rounded-full bg-muted accent-primary"
                    :min="MIN_ZOOM"
                    :max="MAX_ZOOM"
                    step="0.01"
                    :value="zoom"
                    aria-label="Nagyítás"
                    @input="onZoomInput"
                />
                <ZoomIn class="size-4 shrink-0 text-muted-foreground" />
                <Button
                    type="button"
                    variant="outline"
                    size="icon-sm"
                    title="Forgatás 90°-kal"
                    aria-label="Forgatás 90°-kal"
                    @click="rotate"
                >
                    <RotateCw class="size-4" />
                </Button>
            </div>

            <DialogFooter>
                <Button type="button" variant="ghost" @click="cancel">
                    Mégse
                </Button>
                <Button
                    type="button"
                    :disabled="loading || failed || saving"
                    @click="apply"
                >
                    Kivágás és használat
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
