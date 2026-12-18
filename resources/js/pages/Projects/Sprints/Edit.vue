<script setup lang="ts">
import { Head, useForm } from "@inertiajs/vue3";
import { computed } from "vue";
import Heading from "@/components/Heading.vue";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Label } from "@/components/ui/label";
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

type CandidateTask = {
    id: number;
    title: string;
    status: string;
    status_label: string;
    due_date: string | null;
    assigned: boolean;
};

const props = defineProps<{
    project: Project;
    sprint: Sprint;
    statuses: Option[];
    tasks: CandidateTask[];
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
    task_ids: props.tasks.filter((task) => task.assigned).map((task) => task.id),
});

const allSelected = computed(
    () =>
        props.tasks.length > 0 &&
        props.tasks.every((task) => form.task_ids.includes(task.id)),
);

function isSelected(id: number): boolean {
    return form.task_ids.includes(id);
}

function toggleTask(id: number, checked: boolean): void {
    form.task_ids = checked
        ? [...form.task_ids, id]
        : form.task_ids.filter((taskId) => taskId !== id);
}

function toggleAll(): void {
    form.task_ids = allSelected.value
        ? []
        : props.tasks.map((task) => task.id);
}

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
        >
            <template #extra>
                <div class="flex flex-col gap-3">
                    <div class="flex items-center justify-between gap-2">
                        <Label>
                            Feladatok a sprintben
                            <span class="text-muted-foreground"
                                >({{ form.task_ids.length }} kijelölve)</span
                            >
                        </Label>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="tasks.length === 0"
                            @click="toggleAll"
                        >
                            {{ allSelected ? "Egyik sem" : "Mindet kijelöl" }}
                        </Button>
                    </div>

                    <p
                        v-if="tasks.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        Ennek a projektnek nincs hozzáadható feladata. Hozz létre
                        feladatokat, vagy a határidős feladatokhoz állíts be a
                        sprint időszakába eső dátumot.
                    </p>

                    <div v-else class="flex flex-col divide-y rounded-md border">
                        <div
                            v-for="task in tasks"
                            :key="task.id"
                            class="flex items-center gap-3 px-3 py-2"
                        >
                            <Checkbox
                                :id="`task-${task.id}`"
                                :model-value="isSelected(task.id)"
                                @update:model-value="
                                    (value) => toggleTask(task.id, value === true)
                                "
                            />
                            <Label
                                :for="`task-${task.id}`"
                                class="flex flex-1 cursor-pointer items-center gap-2 font-normal"
                            >
                                <span class="flex-1 text-sm">{{
                                    task.title
                                }}</span>
                                <span
                                    v-if="task.due_date"
                                    class="text-xs text-muted-foreground"
                                    >{{ task.due_date }}</span
                                >
                                <Badge variant="secondary">{{
                                    task.status_label
                                }}</Badge>
                            </Label>
                        </div>
                    </div>
                </div>
            </template>
        </SprintForm>
    </div>
</template>
