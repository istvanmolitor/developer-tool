<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3";
import { ArrowLeft, ListChecks, Trash2 } from "@lucide/vue";
import { computed } from "vue";
import FilterSelect from "@/components/FilterSelect.vue";
import ListSearchInput from "@/components/ListSearchInput.vue";
import PaginationBar from "@/components/PaginationBar.vue";
import type { Paginator } from "@/components/PaginationBar.vue";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from "@/components/ui/table";
import { useConfirm } from "@/composables/useConfirm";
import { useListFilters } from "@/composables/useListFilters";
import { formatDate } from "@/lib/format";
import projects from "@/routes/projects";
import ProjectNav from "../ProjectNav.vue";
import type { ProjectRef } from "./components/types";

type Option = { value: string; label: string };

type AssignRow = {
    id: number;
    title: string;
    status: string;
    status_label: string;
    priority: string;
    priority_label: string;
    due_date: string | null;
    in_sprint: boolean;
    other_sprint: { id: number; name: string } | null;
};

type SprintRef = {
    id: number;
    name: string;
    status_label: string;
    start_date: string | null;
    end_date: string | null;
};

const props = defineProps<{
    project: ProjectRef;
    sprint: SprintRef;
    tasks: Paginator & { data: AssignRow[] };
    filters: { q: string; status: string | null };
    statuses: Option[];
    assigned_count: number;
    matching_count: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Projektek", href: projects.index().url }],
    },
});

const { confirm } = useConfirm();
const { filters } = useListFilters<{ q: string; status: string | null }>({
    ...props.filters,
});

const assignUrl = computed(
    () =>
        projects.sprints.assign({
            project: props.project.name,
            sprint: props.sprint.id,
        }).url,
);

const hasFilters = computed(
    () => filters.q !== "" || filters.status !== null,
);

function statusVariant(status: string): string {
    return (
        {
            draft: "outline",
            todo: "todo",
            in_progress: "progress",
            done: "done",
            closed: "secondary",
        }[status] ?? "outline"
    );
}

// Toggle one task's membership; persisted immediately so nothing is lost.
function toggle(task: AssignRow, checked: boolean): void {
    router.patch(
        assignUrl.value,
        { task_id: task.id, assigned: checked },
        { preserveScroll: true, preserveState: true },
    );
}

// Assign every task matching the current filter (across all pages).
function assignAllMatching(): void {
    router.post(
        `${assignUrl.value}/bulk`,
        { action: "assign", q: filters.q, status: filters.status },
        { preserveScroll: true, preserveState: true },
    );
}

async function clearAll(): Promise<void> {
    const confirmed = await confirm({
        title: "Minden feladat eltávolítása?",
        description: `A(z) „${props.sprint.name}” sprintből minden feladat leválik (a feladatok megmaradnak).`,
    });

    if (confirmed) {
        router.post(
            `${assignUrl.value}/bulk`,
            { action: "clear" },
            { preserveScroll: true },
        );
    }
}
</script>

<template>
    <Head :title="`Feladatok hozzárendelése — ${sprint.name}`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <ProjectNav :name="project.name" />

        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="space-y-1">
                <Link
                    :href="
                        projects.sprints.show({
                            project: project.name,
                            sprint: sprint.id,
                        }).url
                    "
                    class="flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                    {{ sprint.name }}
                </Link>
                <h2 class="text-2xl font-bold tracking-tight">
                    Feladatok hozzárendelése
                </h2>
                <p class="text-sm text-muted-foreground">
                    A projekt összes feladatából válaszd ki, mely tartozzon
                    ehhez a sprinthez.
                    <span class="font-medium text-foreground"
                        >{{ assigned_count }} jelenleg a sprintben.</span
                    >
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <ListSearchInput
                v-model="filters.q"
                placeholder="Keresés a feladatok címében…"
            />
            <FilterSelect
                v-model="filters.status"
                :options="statuses"
                all-label="Minden státusz"
                label="Státusz"
            />
            <div class="ms-auto flex items-center gap-2">
                <Button size="sm" @click="assignAllMatching">
                    <ListChecks class="size-4" />
                    Összes megfelelő hozzáadása
                    <span class="tabular-nums">({{ matching_count }})</span>
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="assigned_count === 0"
                    class="text-destructive hover:text-destructive"
                    @click="clearAll"
                >
                    <Trash2 class="size-4" />
                    Sprint ürítése
                </Button>
            </div>
        </div>

        <Table>
            <TableHeader>
                <TableRow class="hover:bg-transparent">
                    <TableHead class="w-10">
                        <span class="sr-only">A sprintben</span>
                    </TableHead>
                    <TableHead>Feladat</TableHead>
                    <TableHead>Státusz</TableHead>
                    <TableHead>Prioritás</TableHead>
                    <TableHead>Határidő</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow v-for="task in tasks.data" :key="task.id">
                    <TableCell>
                        <Checkbox
                            :id="`task-${task.id}`"
                            :model-value="task.in_sprint"
                            :aria-label="`${task.title} a sprintben`"
                            @update:model-value="
                                (value) => toggle(task, value === true)
                            "
                        />
                    </TableCell>
                    <TableCell class="max-w-sm">
                        <label
                            :for="`task-${task.id}`"
                            class="cursor-pointer font-medium"
                        >
                            {{ task.title }}
                        </label>
                        <Badge
                            v-if="task.other_sprint"
                            variant="outline"
                            class="ms-2 align-middle text-xs"
                        >
                            {{ task.other_sprint.name }}
                        </Badge>
                    </TableCell>
                    <TableCell>
                        <Badge :variant="(statusVariant(task.status) as any)">
                            {{ task.status_label }}
                        </Badge>
                    </TableCell>
                    <TableCell class="text-sm text-muted-foreground">
                        {{ task.priority_label }}
                    </TableCell>
                    <TableCell class="whitespace-nowrap text-muted-foreground">
                        {{ formatDate(task.due_date) }}
                    </TableCell>
                </TableRow>
                <TableEmpty v-if="tasks.data.length === 0" :colspan="5">
                    <template v-if="hasFilters">
                        Nincs a szűrésnek megfelelő feladat.
                    </template>
                    <template v-else>
                        Ennek a projektnek még nincs feladata.
                    </template>
                </TableEmpty>
            </TableBody>
        </Table>

        <PaginationBar :paginator="tasks" noun="feladat" numbered />
    </div>
</template>
