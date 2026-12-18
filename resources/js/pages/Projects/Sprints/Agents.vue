<script setup lang="ts">
import { Head } from "@inertiajs/vue3";
import { computed } from "vue";
import AgentAvatar from "@/components/AgentAvatar.vue";
import BaseChart from "@/components/charts/BaseChart.vue";
import { Badge } from "@/components/ui/badge";
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from "@/components/ui/card";
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from "@/components/ui/table";
import { formatDateTime, formatDuration, formatUsd } from "@/lib/format";
import projects from "@/routes/projects";
import ProjectNav from "../ProjectNav.vue";
import SprintHeader from "./components/SprintHeader.vue";
import SprintNav from "./components/SprintNav.vue";
import type {
    ProjectRef,
    SprintPayload,
    SprintSummary,
} from "./components/types";

type AgentRow = {
    agent_id: number | null;
    name: string;
    avatar_url: string | null;
    model: string | null;
    run_count: number;
    completed: number;
    failed: number;
    running: number;
    task_count: number;
    active_seconds: number;
    cost: number;
    last_activity: string | null;
};

const props = defineProps<{
    project: ProjectRef;
    sprint: SprintPayload;
    summary: SprintSummary;
    agents: AgentRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Projektek", href: projects.index().url }],
    },
});

const hasAgents = computed(() => props.agents.length > 0);

const chartSeries = computed(() => [
    { name: "Futások", type: "column", data: props.agents.map((a) => a.run_count) },
    {
        name: "Költség (USD)",
        type: "line",
        data: props.agents.map((a) => Number(a.cost.toFixed(6))),
    },
]);

const chartOptions = computed(() => ({
    chart: { type: "line", stacked: false },
    colors: ["#6366f1", "#f59e0b"],
    stroke: { width: [0, 2], curve: "smooth" },
    plotOptions: { bar: { columnWidth: "50%", borderRadius: 3 } },
    xaxis: { categories: props.agents.map((a) => a.name) },
    yaxis: [
        {
            title: { text: "Futások" },
            labels: { formatter: (v: number) => String(Math.round(v)) },
        },
        {
            opposite: true,
            title: { text: "USD" },
            labels: { formatter: (v: number) => `$${v.toFixed(2)}` },
        },
    ],
    tooltip: { shared: true, intersect: false },
}));
</script>

<template>
    <Head :title="`${sprint.name} — agentek`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <ProjectNav :name="project.name" />
        <SprintHeader :project="project" :sprint="sprint" :summary="summary" />
        <SprintNav :project="project.name" :sprint="sprint.id" />

        <div
            v-if="!hasAgents"
            class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            Ehhez a sprinthez még egyetlen agent sem dolgozott.
        </div>

        <template v-else>
            <Card>
                <CardHeader>
                    <CardTitle>Agentek terhelése</CardTitle>
                    <CardDescription>
                        Futások száma és a ráfordított költség agentenként.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <BaseChart
                        type="line"
                        :series="chartSeries"
                        :options="chartOptions"
                        :height="320"
                    />
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Összesítés</CardTitle>
                </CardHeader>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <TableHead>Agent</TableHead>
                                <TableHead>Model</TableHead>
                                <TableHead class="text-right">Futások</TableHead>
                                <TableHead>Eredmény</TableHead>
                                <TableHead class="text-right"
                                    >Feladatok</TableHead
                                >
                                <TableHead class="text-right"
                                    >Aktív idő</TableHead
                                >
                                <TableHead class="text-right">Költség</TableHead>
                                <TableHead>Utolsó aktivitás</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="row in agents"
                                :key="row.agent_id ?? 'system'"
                            >
                                <TableCell>
                                    <span
                                        class="flex items-center gap-2 whitespace-nowrap"
                                    >
                                        <AgentAvatar
                                            :name="row.name"
                                            :src="row.avatar_url"
                                            class="size-7 shrink-0"
                                        />
                                        {{ row.name }}
                                    </span>
                                </TableCell>
                                <TableCell
                                    class="whitespace-nowrap text-xs text-muted-foreground"
                                >
                                    {{ row.model ?? "—" }}
                                </TableCell>
                                <TableCell
                                    class="text-right tabular-nums"
                                >
                                    {{ row.run_count }}
                                </TableCell>
                                <TableCell>
                                    <div class="flex items-center gap-1">
                                        <Badge
                                            v-if="row.completed"
                                            variant="done"
                                            >{{ row.completed }} kész</Badge
                                        >
                                        <Badge
                                            v-if="row.failed"
                                            variant="destructive"
                                            >{{ row.failed }} hiba</Badge
                                        >
                                        <Badge
                                            v-if="row.running"
                                            variant="ai"
                                            >{{ row.running }} fut</Badge
                                        >
                                        <span
                                            v-if="
                                                !row.completed &&
                                                !row.failed &&
                                                !row.running
                                            "
                                            class="text-muted-foreground"
                                            >—</span
                                        >
                                    </div>
                                </TableCell>
                                <TableCell
                                    class="text-right tabular-nums text-muted-foreground"
                                >
                                    {{ row.task_count }}
                                </TableCell>
                                <TableCell
                                    class="text-right whitespace-nowrap tabular-nums text-muted-foreground"
                                >
                                    {{ formatDuration(row.active_seconds) }}
                                </TableCell>
                                <TableCell
                                    class="text-right tabular-nums"
                                >
                                    {{ formatUsd(row.cost) }}
                                </TableCell>
                                <TableCell
                                    class="whitespace-nowrap text-muted-foreground"
                                >
                                    {{ formatDateTime(row.last_activity) }}
                                </TableCell>
                            </TableRow>
                            <TableEmpty
                                v-if="agents.length === 0"
                                :colspan="8"
                            >
                                Nincs agent-adat.
                            </TableEmpty>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
        </template>
    </div>
</template>
