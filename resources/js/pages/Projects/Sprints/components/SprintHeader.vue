<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import {
    ArrowLeft,
    CalendarRange,
    CircleDollarSign,
    ListChecks,
    ListTodo,
    Pencil,
    Play,
} from "@lucide/vue";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import projects from "@/routes/projects";
import { formatDate, formatUsd } from "@/lib/format";
import StatCard from "./StatCard.vue";
import type { ProjectRef, SprintPayload, SprintSummary } from "./types";

const props = defineProps<{
    project: ProjectRef;
    sprint: SprintPayload;
    summary: SprintSummary;
}>();

function statusVariant(status: string): "secondary" | "default" | "outline" {
    if (status === "completed") return "secondary";
    if (status === "active") return "default";
    return "outline";
}

function period(): string {
    const start = formatDate(props.sprint.start_date);
    const end = formatDate(props.sprint.end_date);
    if (props.sprint.start_date && props.sprint.end_date)
        return `${start} – ${end}`;
    if (props.sprint.start_date) return `${start} –`;
    if (props.sprint.end_date) return `– ${end}`;
    return "Nincs megadva időszak";
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="space-y-1">
                <Link
                    :href="projects.sprints.index(project.name).url"
                    class="flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft class="size-4" />
                    Sprintek
                </Link>
                <div class="flex items-center gap-3">
                    <h2 class="text-2xl font-bold tracking-tight">
                        {{ sprint.name }}
                    </h2>
                    <Badge :variant="statusVariant(sprint.status)">
                        {{ sprint.status_label }}
                    </Badge>
                </div>
                <p
                    class="flex items-center gap-1.5 text-sm text-muted-foreground"
                >
                    <CalendarRange class="size-4" />
                    {{ period() }}
                </p>
                <p
                    v-if="sprint.goal"
                    class="max-w-2xl text-sm text-muted-foreground"
                >
                    {{ sprint.goal }}
                </p>
            </div>
            <div class="flex items-center gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link
                        :href="
                            projects.sprints.assign({
                                project: project.name,
                                sprint: sprint.id,
                            }).url
                        "
                    >
                        <ListChecks class="size-4" />
                        Feladatok hozzárendelése
                    </Link>
                </Button>
                <Button variant="outline" size="sm" as-child>
                    <Link
                        :href="
                            projects.sprints.edit({
                                project: project.name,
                                sprint: sprint.id,
                            }).url
                        "
                    >
                        <Pencil class="size-4" />
                        Szerkesztés
                    </Link>
                </Button>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <StatCard
                label="Feladatok"
                :value="summary.task_count"
                :hint="`${summary.done_count} kész`"
                :icon="ListTodo"
            />
            <StatCard
                label="Haladás"
                :value="`${summary.done_pct}%`"
                hint="Elkészült feladatok"
                :icon="CalendarRange"
            />
            <StatCard
                label="AI-költség"
                :value="formatUsd(summary.total_cost)"
                hint="A sprint teljes költsége"
                :icon="CircleDollarSign"
            />
            <StatCard
                label="Futások"
                :value="summary.run_count"
                hint="Prompt futások"
                :icon="Play"
            />
        </div>
    </div>
</template>
