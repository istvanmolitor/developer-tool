<script setup lang="ts">
import { Head, useForm } from "@inertiajs/vue3";
import Heading from "@/components/Heading.vue";
import projects from "@/routes/projects";
import SprintForm from "./SprintForm.vue";

type Option = { value: string; label: string };
type Project = { id: number; name: string; path: string };

const props = defineProps<{
    project: Project;
    statuses: Option[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Projektek", href: projects.index().url }],
    },
});

const form = useForm({
    name: "",
    goal: "",
    status: "planned",
    start_date: "",
    end_date: "",
});

function submit(): void {
    form.post(projects.sprints.store(props.project.name).url);
}
</script>

<template>
    <Head :title="`Új sprint — ${project.name}`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="Új sprint"
            :description="`Sprint a(z) „${project.name}” projekthez.`"
        />

        <SprintForm
            :form="form"
            :statuses="statuses"
            submit-label="Sprint létrehozása"
            :cancel-href="projects.sprints.index(project.name).url"
            @submit="submit"
        />
    </div>
</template>
