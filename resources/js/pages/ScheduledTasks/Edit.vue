<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import scheduledTasks from '@/routes/scheduled-tasks';
import ScheduledTaskForm from './ScheduledTaskForm.vue';
import type { ScheduledTaskFormFields } from './ScheduledTaskForm.vue';

type ScheduledTask = {
    id: number;
    agent_id: number | null;
    project_id: number | null;
    name: string;
    prompt: string;
    cron_expression: string;
    is_active: boolean;
};

const props = defineProps<{
    scheduledTask: ScheduledTask;
    agents: { id: number; name: string; avatar_url: string | null }[];
    projects: { id: number; name: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Ütemezett feladatok', href: scheduledTasks.index().url },
            { title: 'Szerkesztés', href: '' },
        ],
    },
});

const form = useForm<ScheduledTaskFormFields>({
    agent_id:
        props.scheduledTask.agent_id === null
            ? ''
            : String(props.scheduledTask.agent_id),
    project_id:
        props.scheduledTask.project_id === null
            ? ''
            : String(props.scheduledTask.project_id),
    name: props.scheduledTask.name,
    prompt: props.scheduledTask.prompt,
    cron_expression: props.scheduledTask.cron_expression,
    is_active: props.scheduledTask.is_active,
});

function submit(): void {
    form.put(scheduledTasks.update(props.scheduledTask.id).url);
}
</script>

<template>
    <Head :title="`${scheduledTask.name} szerkesztése`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            :title="`${scheduledTask.name} szerkesztése`"
            description="A projekt, az agent, a prompt és az ütemezés módosítása."
        />

        <ScheduledTaskForm
            :form="form"
            :agents="agents"
            :projects="projects"
            submit-label="Változtatások mentése"
            :cancel-href="scheduledTasks.index().url"
            @submit="submit"
        />
    </div>
</template>
