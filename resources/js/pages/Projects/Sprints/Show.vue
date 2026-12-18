<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
import AgentAvatar from "@/components/AgentAvatar.vue";
import PaginationBar from "@/components/PaginationBar.vue";
import type { Paginator } from "@/components/PaginationBar.vue";
import { Badge } from "@/components/ui/badge";
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from "@/components/ui/table";
import { useListFilters } from "@/composables/useListFilters";
import { formatDate, formatUsd } from "@/lib/format";
import projects from "@/routes/projects";
import ProjectNav from "../ProjectNav.vue";
import SprintHeader from "./components/SprintHeader.vue";
import SprintNav from "./components/SprintNav.vue";
import type {
    AgentRef,
    ProjectRef,
    SprintPayload,
    SprintSummary,
} from "./components/types";

type Option = { value: string; label: string };

type TaskRow = {
    id: number;
    title: string;
    status: string;
    status_label: string;
    priority: string;
    priority_label: string;
    due_date: string | null;
    agent: AgentRef | null;
    cost_usd: number;
    run_count: number;
};

const props = defineProps<{
    project: ProjectRef;
    sprint: SprintPayload;
    summary: SprintSummary;
    tasks: Paginator & { data: TaskRow[] };
    sorts: Option[];
    filters: { sort: string };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Projektek", href: projects.index().url }],
    },
});

const { filters } = useListFilters<{ sort: string }>({ ...props.filters });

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

function priorityVariant(priority: string): string {
    return (
        { high: "blocked", medium: "review", low: "outline" }[priority] ??
        "outline"
    );
}
</script>

<template>
    <Head :title="`${sprint.name} — feladatok`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <ProjectNav :name="project.name" />
        <SprintHeader
            :project="project"
            :sprint="sprint"
            :summary="summary"
        />
        <SprintNav :project="project.name" :sprint="sprint.id" />

        <div class="flex items-center justify-between gap-2">
            <p class="text-sm text-muted-foreground">
                {{ tasks.total }} feladat ebben a sprintben
            </p>
            <Select v-model="filters.sort">
                <SelectTrigger
                    size="sm"
                    class="w-48"
                    aria-label="Rendezés"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="option in sorts"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <Table>
            <TableHeader>
                <TableRow class="hover:bg-transparent">
                    <TableHead>Feladat</TableHead>
                    <TableHead>Státusz</TableHead>
                    <TableHead>Prioritás</TableHead>
                    <TableHead>Felelős</TableHead>
                    <TableHead>Határidő</TableHead>
                    <TableHead class="text-right">Költség</TableHead>
                    <TableHead class="text-right">Futások</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow v-for="task in tasks.data" :key="task.id">
                    <TableCell class="max-w-sm">
                        <Link
                            :href="
                                projects.tasks.show({
                                    project: project.name,
                                    task: task.id,
                                }).url
                            "
                            class="font-medium underline-offset-4 hover:underline"
                        >
                            {{ task.title }}
                        </Link>
                    </TableCell>
                    <TableCell>
                        <Badge :variant="(statusVariant(task.status) as any)">
                            {{ task.status_label }}
                        </Badge>
                    </TableCell>
                    <TableCell>
                        <Badge
                            :variant="(priorityVariant(task.priority) as any)"
                        >
                            {{ task.priority_label }}
                        </Badge>
                    </TableCell>
                    <TableCell>
                        <span
                            v-if="task.agent"
                            class="flex items-center gap-2 whitespace-nowrap"
                        >
                            <AgentAvatar
                                :name="task.agent.name"
                                :src="task.agent.avatar_url"
                                class="size-6 shrink-0"
                            />
                            {{ task.agent.name }}
                        </span>
                        <span v-else class="text-muted-foreground">—</span>
                    </TableCell>
                    <TableCell class="whitespace-nowrap text-muted-foreground">
                        {{ formatDate(task.due_date) }}
                    </TableCell>
                    <TableCell
                        class="text-right whitespace-nowrap tabular-nums"
                    >
                        {{ formatUsd(task.cost_usd) }}
                    </TableCell>
                    <TableCell
                        class="text-right tabular-nums text-muted-foreground"
                    >
                        {{ task.run_count }}
                    </TableCell>
                </TableRow>
                <TableEmpty v-if="tasks.data.length === 0" :colspan="7">
                    Ehhez a sprinthez még nincs feladat.
                </TableEmpty>
            </TableBody>
        </Table>

        <PaginationBar :paginator="tasks" noun="feladat" numbered />
    </div>
</template>
