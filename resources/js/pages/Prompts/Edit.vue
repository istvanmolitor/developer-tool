<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { edit as appSettings } from '@/routes/app-settings';
import promptRoutes from '@/routes/prompts';

type Prompt = {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    prompt: string;
};

const props = defineProps<{
    prompt: Prompt;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Beállítások', href: appSettings().url },
            { title: 'Promptok', href: promptRoutes.index().url },
        ],
    },
});

const form = useForm({
    name: props.prompt.name,
    description: props.prompt.description ?? '',
    prompt: props.prompt.prompt,
});

/**
 * The placeholders the text currently uses, in the order they appear. The code
 * fills these in at run time, so the editor can see at a glance which ones are
 * still in the prompt — and whether an edit dropped one.
 */
const placeholders = computed<string[]>(() => {
    const found = form.prompt.match(/\{\{\s*[A-Za-z0-9_]+\s*\}\}/g) ?? [];

    return [...new Set(found.map((match) => match.replace(/\s+/g, ' ')))];
});

function submit(): void {
    form.put(promptRoutes.update(props.prompt.slug).url);
}
</script>

<template>
    <Head :title="`${prompt.name} — szerkesztés`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="Prompt szerkesztése"
            description="A mentett szöveg azonnal érvényes: a következő futtatás már ezt kapja."
        />

        <form class="flex max-w-3xl flex-col gap-5" @submit.prevent="submit">
            <div class="flex flex-col gap-2">
                <Label for="slug">Slug</Label>
                <code
                    id="slug"
                    class="w-fit rounded bg-muted px-2 py-1 text-sm break-all"
                    >{{ prompt.slug }}</code
                >
                <p class="text-xs text-muted-foreground">
                    Ezzel kéri ki a kód a promptot, ezért nem módosítható.
                </p>
            </div>

            <div class="flex flex-col gap-2">
                <Label for="name">Név</Label>
                <Input
                    id="name"
                    v-model="form.name"
                    type="text"
                    autocomplete="off"
                />
                <InputError :message="form.errors.name" />
            </div>

            <div class="flex flex-col gap-2">
                <Label for="description"
                    >Leírás
                    <span class="text-muted-foreground"
                        >(hol használjuk)</span
                    ></Label
                >
                <Textarea
                    id="description"
                    v-model="form.description"
                    rows="3"
                    placeholder="Melyik folyamat küldi ki, és milyen helyőrzőket kap?"
                />
                <InputError :message="form.errors.description" />
            </div>

            <div class="flex flex-col gap-2">
                <Label for="prompt">Prompt</Label>
                <Textarea
                    id="prompt"
                    v-model="form.prompt"
                    rows="20"
                    class="resize-y font-mono"
                />
                <InputError :message="form.errors.prompt" />
                <div class="flex flex-col gap-1 text-xs text-muted-foreground">
                    <p v-if="placeholders.length > 0">
                        A szövegben lévő helyőrzők (a futtatáskor töltődnek ki):
                        <code
                            v-for="placeholder in placeholders"
                            :key="placeholder"
                            class="mr-1 rounded bg-muted px-1.5 py-0.5"
                            >{{ placeholder }}</code
                        >
                    </p>
                    <p v-else>
                        Ebben a promptban nincs helyőrző — a szöveg
                        változatlanul megy ki.
                    </p>
                    <p>
                        Az a sor, amelynek minden helyőrzője üresen érkezik,
                        kimarad a kiküldött promptból.
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <Button type="submit" :disabled="form.processing"
                    >Mentés</Button
                >
                <Button type="button" variant="ghost" as-child>
                    <Link :href="promptRoutes.index().url">Mégse</Link>
                </Button>
            </div>
        </form>
    </div>
</template>
