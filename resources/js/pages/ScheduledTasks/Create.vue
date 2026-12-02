<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import scheduledTasks from '@/routes/scheduled-tasks';
import ScheduledTaskForm from './ScheduledTaskForm.vue';
import type { ScheduledTaskFormFields } from './ScheduledTaskForm.vue';

defineProps<{
    agents: { id: number; name: string; avatar_url: string | null }[];
    projects: { id: number; name: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ütemezett feladatok', href: scheduledTasks.index().url },
            { title: 'Új', href: scheduledTasks.create().url },
        ],
    },
});

const form = useForm<ScheduledTaskFormFields>({
    agent_id: '',
    project_id: '',
    name: '',
    prompt: '',
    cron_expression: '0 6 * * *',
    is_active: true,
});

function submit(): void {
    form.post(scheduledTasks.store().url);
}
</script>

<template>
    <Head title="Új ütemezett feladat" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="Új ütemezett feladat"
            description="Egy projekt, egy agent és egy prompt, ami az ütemezés szerint lefut."
        />

        <ScheduledTaskForm
            :form="form"
            :agents="agents"
            :projects="projects"
            submit-label="Ütemezett feladat létrehozása"
            :cancel-href="scheduledTasks.index().url"
            @submit="submit"
        />
    </div>
</template>
