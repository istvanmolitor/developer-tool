<script setup lang="ts">
import { Head, useForm } from "@inertiajs/vue3";
import Heading from "@/components/Heading.vue";
import projects from "@/routes/projects";
import SprintForm from "./SprintForm.vue";

type Option = { value: string; label: string };
type Project = { id: number; name: string; path: string };

type Sprint = {
    id: number;
    name: string;
    goal: string | null;
    status: string;
    start_date: string | null;
    end_date: string | null;
};

const props = defineProps<{
    project: Project;
    sprint: Sprint;
    statuses: Option[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Projektek", href: projects.index().url }],
    },
});

const form = useForm({
    name: props.sprint.name,
    goal: props.sprint.goal ?? "",
    status: props.sprint.status,
    start_date: props.sprint.start_date ?? "",
    end_date: props.sprint.end_date ?? "",
});

function submit(): void {
    form.put(
        projects.sprints.update({
            project: props.project.name,
            sprint: props.sprint.id,
        }).url,
    );
}
</script>

<template>
    <Head :title="`Sprint szerkesztése — ${project.name}`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="Sprint szerkesztése"
            :description="`„${project.name}” projekt sprintje.`"
        />

        <SprintForm
            :form="form"
            :statuses="statuses"
            submit-label="Módosítások mentése"
            :cancel-href="projects.sprints.index(project.name).url"
            @submit="submit"
        />
    </div>
</template>
