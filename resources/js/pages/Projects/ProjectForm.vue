<script setup lang="ts">
import { computed } from 'vue';
import type { InertiaForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type ProjectForm = {
    name: string;
    path: string;
    git_url: string;
    description: string;
    stack_id: number | null;
    stack_notes: string;
};

const props = defineProps<{
    form: InertiaForm<ProjectForm>;
    submitLabel: string;
    cancelHref: string;
    stacks: Array<{ id: number; name: string }>;
    pathHint?: string;
    pathLocked?: boolean;
}>();

const emit = defineEmits<{ submit: [] }>();

// The Select works with string values and disallows an empty one, so "no stack"
// is represented by a sentinel and mapped back to null on the numeric field.
const NONE = 'none';

const stackValue = computed<string>({
    get: () =>
        props.form.stack_id === null ? NONE : String(props.form.stack_id),
    set: (value: string) => {
        props.form.stack_id = value === NONE ? null : Number(value);
    },
});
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
                placeholder="my-project"
                autocomplete="off"
            />
            <p class="text-xs text-muted-foreground">
                Megjelenik az oldalsávban, és a projekt URL-jében szerepel.
            </p>
            <InputError :message="form.errors.name" />
        </div>

        <div class="flex flex-col gap-2">
            <Label for="path">Útvonal</Label>
            <Input
                id="path"
                v-model="form.path"
                type="text"
                placeholder="/projects/my-project"
                autocomplete="off"
                :disabled="pathLocked"
                :readonly="pathLocked"
            />
            <p v-if="pathHint" class="text-xs text-muted-foreground">
                {{ pathHint }}
            </p>
            <InputError :message="form.errors.path" />
        </div>

        <div class="flex flex-col gap-2">
            <Label for="git_url"
                >Git link
                <span class="text-muted-foreground">(opcionális)</span></Label
            >
            <Input
                id="git_url"
                v-model="form.git_url"
                type="text"
                placeholder="https://github.com/user/repo.git"
                autocomplete="off"
            />
            <p class="text-xs text-muted-foreground">
                A tároló URL-je (HTTPS vagy SSH), pl. git clone címe.
            </p>
            <InputError :message="form.errors.git_url" />
        </div>

        <div class="flex flex-col gap-2">
            <Label for="description"
                >Leírás
                <span class="text-muted-foreground">(opcionális)</span></Label
            >
            <Textarea
                id="description"
                v-model="form.description"
                rows="3"
                placeholder="Miről szól ez a projekt?"
            />
            <InputError :message="form.errors.description" />
        </div>

        <div class="flex flex-col gap-2">
            <Label for="stack">
                Technológiai stack
                <span class="text-muted-foreground">(opcionális)</span>
            </Label>
            <Select v-model="stackValue">
                <SelectTrigger id="stack" class="w-full">
                    <SelectValue placeholder="Nincs megadva" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem :value="NONE">Nincs megadva</SelectItem>
                    <SelectItem
                        v-for="stack in stacks"
                        :key="stack.id"
                        :value="String(stack.id)"
                    >
                        {{ stack.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <p class="text-xs text-muted-foreground">
                A kiválasztott stack bekerül a projekt CLAUDE.md-jébe, így az
                agentek ezt a technológiát követik.
            </p>
            <InputError :message="form.errors.stack_id" />
        </div>

        <div class="flex flex-col gap-2">
            <Label for="stack_notes">
                Stack-megjegyzések
                <span class="text-muted-foreground">(opcionális)</span>
            </Label>
            <Textarea
                id="stack_notes"
                v-model="form.stack_notes"
                rows="3"
                placeholder="Projekt-specifikus kiegészítés vagy felülírás a stackhez."
            />
            <p class="text-xs text-muted-foreground">
                Csak ehhez a projekthez tartozó eltérések; a preset mellé kerül a
                CLAUDE.md-be.
            </p>
            <InputError :message="form.errors.stack_notes" />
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
