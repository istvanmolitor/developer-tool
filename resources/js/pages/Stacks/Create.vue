<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import projects from '@/routes/projects';
import stacks from '@/routes/stacks';
import StackForm from './StackForm.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Projektek', href: projects.index().url },
            { title: 'Stackek', href: stacks.index().url },
            { title: 'Új', href: stacks.create().url },
        ],
    },
});

const form = useForm({
    name: '',
    backend: '',
    frontend: '',
    database: '',
    testing: '',
    infra: '',
    guidelines: '',
});

function submit(): void {
    form.post(stacks.store().url);
}
</script>

<template>
    <Head title="Új stack" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="Új stack"
            description="Egy újrahasználható technológiai stack, amelyet projektekhez rendelhetsz."
        />

        <StackForm
            :form="form"
            submit-label="Stack létrehozása"
            :cancel-href="stacks.index().url"
            @submit="submit"
        />
    </div>
</template>
