<script setup lang="ts">
import { Crop, Trash2, Upload } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, useId } from 'vue';
import AgentAvatar from '@/components/AgentAvatar.vue';
import AvatarCropper from '@/components/AvatarCropper.vue';
import { Button } from '@/components/ui/button';

/**
 * The profile picture field: pick a file, cut the square out of it in the
 * cropper, and hand the result to the form. Only the cropped, square picture
 * is ever uploaded — the file input carries it, so plain HTML form submits
 * and `useForm` state both get the same file.
 */
const props = withDefaults(
    defineProps<{
        /** Whose picture it is; shown as initials while there is none. */
        name: string;
        /** The currently stored picture, if any. */
        src?: string | null;
        /** Name of the file field posted to the server. */
        inputName?: string;
        /** Name of the hidden "drop the picture" field, for plain form submits. */
        removeInputName?: string | null;
    }>(),
    { src: null, inputName: 'avatar', removeInputName: null },
);

const emit = defineEmits<{
    'update:file': [File | null];
    'update:remove': [boolean];
}>();

const inputId = useId();
const input = ref<HTMLInputElement | null>(null);

/** The file open in the cropper, and the last picked original to re-crop. */
const editing = ref<File | null>(null);
const original = ref<File | null>(null);

/** Preview of the cropped picture, until the form is submitted. */
const preview = ref<string | null>(null);
const removed = ref(false);

const shown = computed<string | null>(() => {
    if (preview.value !== null) {
        return preview.value;
    }

    return removed.value ? null : props.src;
});

function onChange(event: Event): void {
    const element = event.target as HTMLInputElement;
    const file = element.files?.[0] ?? null;

    // The input only picks: it carries the cropped file, so clear it either way.
    element.value = '';

    if (file === null) {
        return;
    }

    original.value = file;
    editing.value = file;
}

function onCropped(file: File): void {
    const transfer = new DataTransfer();
    transfer.items.add(file);

    if (input.value !== null) {
        input.value.files = transfer.files;
    }

    releasePreview();

    preview.value = URL.createObjectURL(file);
    removed.value = false;
    editing.value = null;

    emit('update:file', file);
    emit('update:remove', false);
}

function remove(): void {
    releasePreview();

    if (input.value !== null) {
        input.value.value = '';
    }

    original.value = null;
    removed.value = true;

    emit('update:file', null);
    emit('update:remove', true);
}

/** After a successful save the fresh picture comes from the server. */
function reset(): void {
    releasePreview();

    if (input.value !== null) {
        input.value.value = '';
    }

    original.value = null;
    removed.value = false;
}

function releasePreview(): void {
    if (preview.value !== null) {
        URL.revokeObjectURL(preview.value);
        preview.value = null;
    }
}

onBeforeUnmount(releasePreview);

defineExpose({ reset });
</script>

<template>
    <div class="flex flex-col gap-2">
        <div class="flex items-center gap-3">
            <AgentAvatar :name="name || '?'" :src="shown" class="size-16" />
            <div class="flex flex-col items-start gap-1">
                <Button type="button" variant="outline" size="sm" as-child>
                    <label :for="inputId" class="cursor-pointer">
                        <Upload class="size-4" />
                        Kép feltöltése
                    </label>
                </Button>
                <Button
                    v-if="original"
                    type="button"
                    variant="ghost"
                    size="sm"
                    @click="editing = original"
                >
                    <Crop class="size-3.5" />
                    Kivágás módosítása
                </Button>
                <Button
                    v-if="shown"
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="text-destructive hover:text-destructive"
                    @click="remove"
                >
                    <Trash2 class="size-3.5" />
                    Kép törlése
                </Button>
            </div>
            <input
                :id="inputId"
                ref="input"
                type="file"
                :name="inputName"
                accept="image/jpeg,image/png,image/webp"
                class="sr-only"
                @change="onChange"
            />
            <input
                v-if="removeInputName"
                type="hidden"
                :name="removeInputName"
                :value="removed ? '1' : ''"
            />
        </div>

        <AvatarCropper
            :file="editing"
            @cropped="onCropped"
            @cancel="editing = null"
        />
    </div>
</template>
