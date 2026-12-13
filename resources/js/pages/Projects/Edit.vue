<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import projects from '@/routes/projects';
import ProjectForm from './ProjectForm.vue';

type Project = {
    id: number;
    name: string;
    path: string;
    git_url: string | null;
    description: string | null;
    stack_id: number | null;
    stack_notes: string | null;
};

const props = defineProps<{
    project: Project;
    stacks: Array<{ id: number; name: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Projektek', href: projects.index().url },
            { title: 'Szerkesztés', href: '' },
        ],
    },
});

const form = useForm({
    name: props.project.name,
    path: props.project.path,
    git_url: props.project.git_url ?? '',
    description: props.project.description ?? '',
    stack_id: props.project.stack_id,
    stack_notes: props.project.stack_notes ?? '',
});

function submit(): void {
    form.put(projects.update(props.project.name).url);
}
</script>

<template>
    <Head :title="`${project.name} szerkesztése`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            :title="`${project.name} szerkesztése`"
            description="A projekt adatainak módosítása."
        />

        <ProjectForm
            :form="form"
            :stacks="stacks"
            submit-label="Változtatások mentése"
            :cancel-href="projects.show(project.name).url"
            @submit="submit"
        />
    </div>
</template>
