<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
import {
    ArrowLeft,
    Bot,
    CalendarClock,
    ChevronRight,
    FolderKanban,
    ListChecks,
    Loader,
} from "@lucide/vue";
import Heading from "@/components/Heading.vue";
import PaginationBar from "@/components/PaginationBar.vue";
import type { Paginator } from "@/components/PaginationBar.vue";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardHeader, CardTitle } from "@/components/ui/card";
import projects from "@/routes/projects";
import taskRoutes from "@/routes/tasks";

type Option = { value: string; label: string };

type Task = {
    id: number;
    title: string;
    type: string;
    status: string;
    priority: string;
    due_date: string | null;
    agent: { id: number; name: string } | null;
    project: { id: number; name: string };
};

type HeldTask = {
    id: number;
    title: string;
    agent: { name: string } | null;
    project: { name: string };
};

const props = defineProps<{
    // `from` is the 1-based index of the first row on the current page — used
    // for a running execution-order number that continues across pages.
    tasks: Paginator & { data: Task[]; from: number | null };
    held: HeldTask | null;
    priorities: Option[];
    types: Option[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: "Feladatok", href: taskRoutes.index().url },
            { title: "Végrehajtási sor", href: taskRoutes.queue().url },
        ],
    },
});

function typeLabel(value: string): string {
    return props.types.find((o) => o.value === value)?.label ?? value;
}

function priorityLabel(value: string): string {
    return props.priorities.find((o) => o.value === value)?.label ?? value;
}

function priorityVariant(priority: string): "blocked" | "review" | "outline" {
    if (priority === "high") return "blocked";
    if (priority === "medium") return "review";
    return "outline";
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleDateString("hu-HU") : "";
}
</script>

<template>
    <Head title="Végrehajtási sor" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <Heading
                title="Végrehajtási sor"
                description="A nyitott feladatok abban a sorrendben, ahogy végre kell hajtani őket (jelenleg időrendben, legrégebbi elöl)."
            />
            <Button as-child variant="outline" size="sm">
                <Link :href="taskRoutes.index().url">
                    <ArrowLeft class="size-4" />
                    Minden feladat
                </Link>
            </Button>
        </div>

        <div
            v-if="held"
            class="flex items-center gap-2 rounded-xl border border-primary/30 bg-primary/5 p-3 text-sm"
        >
            <Loader class="size-4 shrink-0 animate-spin text-primary" />
            <span class="min-w-0">
                A rendszer most ezen dolgozik:
                <Link
                    :href="
                        projects.tasks.show({
                            project: held.project.name,
                            task: held.id,
                        }).url
                    "
                    class="font-medium underline-offset-2 hover:underline focus-visible:underline"
                >
                    {{ held.title }}
                </Link>
                <template v-if="held.agent"> — {{ held.agent.name }}</template>
                <span class="text-muted-foreground">
                    ({{ held.project.name }})</span
                >
            </span>
        </div>

        <div
            v-if="tasks.data.length === 0"
            class="rounded-xl border border-dashed p-10 text-center"
        >
            <ListChecks class="mx-auto mb-3 size-8 text-muted-foreground" />
            <p class="font-medium">Nincs végrehajtandó feladat</p>
            <p class="mt-1 text-sm text-muted-foreground">
                Minden nyitott feladat elkészült.
            </p>
        </div>

        <div v-else class="flex flex-col gap-2">
            <Card
                v-for="(task, index) in tasks.data"
                :key="task.id"
                class="transition-colors hover:border-primary/50"
            >
                <CardHeader
                    class="flex flex-row items-center justify-between gap-3"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <span
                            class="shrink-0 text-sm font-semibold tabular-nums text-muted-foreground"
                            aria-hidden="true"
                        >
                            {{ (tasks.from ?? 0) + index }}.
                        </span>
                        <div class="min-w-0">
                            <CardTitle class="min-w-0 text-base">
                                <Link
                                    :href="
                                        projects.tasks.show({
                                            project: task.project.name,
                                            task: task.id,
                                        }).url
                                    "
                                    class="flex items-center gap-2 outline-none hover:underline focus-visible:underline"
                                >
                                    {{ task.title }}
                                    <ChevronRight
                                        class="size-4 shrink-0 text-muted-foreground"
                                    />
                                </Link>
                            </CardTitle>
                            <div
                                class="mt-1.5 flex flex-wrap items-center gap-2 text-xs"
                            >
                                <Badge
                                    v-if="task.agent"
                                    variant="ai"
                                    class="gap-1"
                                >
                                    <Bot class="size-3" />
                                    {{ task.agent.name }}
                                </Badge>
                                <Link
                                    :href="
                                        projects.tasks.index(task.project.name)
                                            .url
                                    "
                                    class="outline-none"
                                >
                                    <Badge
                                        variant="outline"
                                        class="gap-1 hover:border-primary/50"
                                    >
                                        <FolderKanban class="size-3" />
                                        {{ task.project.name }}
                                    </Badge>
                                </Link>
                                <Badge
                                    :variant="
                                        task.type === 'bug'
                                            ? 'destructive'
                                            : 'secondary'
                                    "
                                >
                                    {{ typeLabel(task.type) }}
                                </Badge>
                                <Badge :variant="priorityVariant(task.priority)">
                                    {{ priorityLabel(task.priority) }}
                                </Badge>
                                <Badge
                                    v-if="task.due_date"
                                    variant="outline"
                                    class="gap-1"
                                >
                                    <CalendarClock class="size-3" />
                                    {{ formatDate(task.due_date) }}
                                </Badge>
                            </div>
                        </div>
                    </div>
                </CardHeader>
            </Card>
        </div>

        <PaginationBar :paginator="tasks" noun="feladat" numbered />
    </div>
</template>
