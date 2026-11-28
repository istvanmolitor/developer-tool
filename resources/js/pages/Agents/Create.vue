<script setup lang="ts">
import type { AgentToolGroup } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import agents from '@/routes/agents';
import AgentForm from './AgentForm.vue';

defineProps<{
    tool_groups: AgentToolGroup[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Agentek', href: agents.index().url },
            { title: 'Új', href: agents.create().url },
        ],
    },
});

const form = useForm({
    name: '',
    slug: '',
    description: '',
    model: '',
    tools: [] as string[],
    system_prompt: '',
    avatar: null as File | null,
    remove_avatar: false,
});

function submit(): void {
    form.post(agents.store().url, { forceFormData: true });
}
</script>

<template>
    <Head title="Új agent" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="Új agent"
            description="Az agent egy szerepkör, amely a rábízott promptokat és feladatokat
                a saját modelljével, eszközeivel és utasításai szerint futtatja le."
        />

        <AgentForm
            :form="form"
            :tool-groups="tool_groups"
            submit-label="Agent létrehozása"
            :cancel-href="agents.index().url"
            @submit="submit"
        />
    </div>
</template>
