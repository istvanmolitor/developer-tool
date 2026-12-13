<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

export type StackFormData = {
    name: string;
    backend: string;
    frontend: string;
    database: string;
    testing: string;
    infra: string;
    guidelines: string;
};

defineProps<{
    form: InertiaForm<StackFormData>;
    submitLabel: string;
    cancelHref: string;
}>();

const emit = defineEmits<{ submit: [] }>();

const layers: Array<{ key: keyof StackFormData; label: string; placeholder: string }> = [
    { key: 'backend', label: 'Backend', placeholder: 'Laravel / PHP' },
    { key: 'frontend', label: 'Frontend', placeholder: 'Inertia 3 + Vue' },
    { key: 'database', label: 'Adatbázis', placeholder: 'MySQL + Eloquent' },
    { key: 'testing', label: 'Tesztelés', placeholder: 'Pest / PHPUnit' },
    { key: 'infra', label: 'Infrastruktúra', placeholder: 'Docker, Vite' },
];
</script>

<template>
    <form
        class="flex max-w-2xl flex-col gap-5"
        @submit.prevent="emit('submit')"
    >
        <div class="flex flex-col gap-2">
            <Label for="name">Név</Label>
            <Input
                id="name"
                v-model="form.name"
                type="text"
                placeholder="Laravel + Vue"
                autocomplete="off"
            />
            <p class="text-xs text-muted-foreground">
                A preset megjelenő neve — ezt választod ki a projektnél.
            </p>
            <InputError :message="form.errors.name" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div
                v-for="layer in layers"
                :key="layer.key"
                class="flex flex-col gap-2"
            >
                <Label :for="layer.key">
                    {{ layer.label }}
                    <span class="text-muted-foreground">(opcionális)</span>
                </Label>
                <Input
                    :id="layer.key"
                    v-model="form[layer.key]"
                    type="text"
                    :placeholder="layer.placeholder"
                    autocomplete="off"
                />
                <InputError :message="form.errors[layer.key]" />
            </div>
        </div>

        <div class="flex flex-col gap-2">
            <Label for="guidelines">
                Konvenciók
                <span class="text-muted-foreground">(opcionális)</span>
            </Label>
            <Textarea
                id="guidelines"
                v-model="form.guidelines"
                rows="5"
                placeholder="Szabad szöveges irányelvek, amelyek a projekt CLAUDE.md-jébe kerülnek (pl. kódstílus, mintázatok, parancsok)."
            />
            <p class="text-xs text-muted-foreground">
                Ez a szöveg bekerül minden olyan projekt CLAUDE.md-jébe, amelyhez
                ezt a stacket rendeled — így az agentek ezt követik.
            </p>
            <InputError :message="form.errors.guidelines" />
        </div>

        <div class="flex items-center gap-2">
            <Button type="submit" :disabled="form.processing">{{
                submitLabel
            }}</Button>
            <Button type="button" variant="ghost" as-child>
                <a :href="cancelHref">Mégse</a>
            </Button>
        </div>
    </form>
</template>
