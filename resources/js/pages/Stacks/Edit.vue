<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import projects from '@/routes/projects';
import stacks from '@/routes/stacks';
import StackForm from './StackForm.vue';

type Stack = {
    id: number;
    name: string;
    backend: string | null;
    frontend: string | null;
    database: string | null;
    testing: string | null;
    infra: string | null;
    guidelines: string | null;
};

const props = defineProps<{
    stack: Stack;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Projektek', href: projects.index().url },
            { title: 'Stackek', href: stacks.index().url },
            { title: 'Szerkesztés', href: '' },
        ],
    },
});

const form = useForm({
    name: props.stack.name,
    backend: props.stack.backend ?? '',
    frontend: props.stack.frontend ?? '',
    database: props.stack.database ?? '',
    testing: props.stack.testing ?? '',
    infra: props.stack.infra ?? '',
    guidelines: props.stack.guidelines ?? '',
});

function submit(): void {
    form.put(stacks.update(props.stack.id).url);
}
</script>

<template>
    <Head :title="`${stack.name} szerkesztése`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            :title="`${stack.name} szerkesztése`"
            description="A stack mezőinek módosítása. A változás a stacket használó projektek CLAUDE.md-jébe is átvezetődik."
        />

        <StackForm
            :form="form"
            submit-label="Változtatások mentése"
            :cancel-href="stacks.index().url"
            @submit="submit"
        />
    </div>
</template>
