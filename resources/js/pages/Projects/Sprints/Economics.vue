<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
import { computed } from "vue";
import AgentAvatar from "@/components/AgentAvatar.vue";
import BaseChart from "@/components/charts/BaseChart.vue";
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
import { formatAxisDate, formatUsd } from "@/lib/format";
import projects from "@/routes/projects";
import ProjectNav from "../ProjectNav.vue";
import SprintHeader from "./components/SprintHeader.vue";
import SprintNav from "./components/SprintNav.vue";
import StatCard from "./components/StatCard.vue";
import type {
    ProjectRef,
    SprintPayload,
    SprintSummary,
} from "./components/types";

type TaskCost = {
    task_id: number;
    title: string;
    cost: number;
    run_count: number;
};
type AgentCost = {
    agent_id: number | null;
    name: string;
    avatar_url: string | null;
    cost: number;
    run_count: number;
    task_count: number;
};

const props = defineProps<{
    project: ProjectRef;
    sprint: SprintPayload;
    summary: SprintSummary;
    economics: {
        total_cost: number;
        run_count: number;
        tasks_with_cost: number;
        avg_per_task: number;
        avg_per_run: number;
        by_task: TaskCost[];
        by_agent: AgentCost[];
        top_task: TaskCost | null;
        top_agent: AgentCost | null;
    };
    activity: {
        dates: string[];
        cumulative_cost: number[];
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Projektek", href: projects.index().url }],
    },
});

const hasCost = computed(() => props.economics.total_cost > 0);

const topTasks = computed(() => props.economics.by_task.slice(0, 12));

const costByTaskSeries = computed(() => [
    { name: "Költség", data: topTasks.value.map((t) => Number(t.cost.toFixed(6))) },
]);

const costByTaskOptions = computed(() => ({
    chart: { type: "bar" },
    plotOptions: {
        bar: { horizontal: true, borderRadius: 4, barHeight: "65%" },
    },
    xaxis: {
        categories: topTasks.value.map((t) => t.title),
        labels: { formatter: (v: number) => `$${Number(v).toFixed(2)}` },
    },
    tooltip: { y: { formatter: (v: number) => formatUsd(v) } },
}));

const costByAgentSeries = computed(() =>
    props.economics.by_agent.map((a) => Number(a.cost.toFixed(6))),
);

const costByAgentOptions = computed(() => ({
    chart: { type: "donut" },
    labels: props.economics.by_agent.map((a) => a.name),
    legend: { position: "bottom" },
    tooltip: { y: { formatter: (v: number) => formatUsd(v) } },
    dataLabels: {
        enabled: true,
        formatter: (val: number) => `${Math.round(val)}%`,
    },
}));

const cumulativeSeries = computed(() => [
    { name: "Kumulált költség", data: props.activity.cumulative_cost },
]);

const cumulativeOptions = computed(() => ({
    chart: { type: "area" },
    colors: ["#22c55e"],
    stroke: { curve: "smooth", width: 2 },
    fill: { type: "gradient", gradient: { opacityFrom: 0.4, opacityTo: 0.05 } },
    xaxis: { categories: props.activity.dates.map(formatAxisDate) },
    yaxis: { labels: { formatter: (v: number) => `$${v.toFixed(2)}` } },
    tooltip: { y: { formatter: (v: number) => formatUsd(v) } },
}));
</script>

<template>
    <Head :title="`${sprint.name} — gazdasági`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <ProjectNav :name="project.name" />
        <SprintHeader :project="project" :sprint="sprint" :summary="summary" />
        <SprintNav :project="project.name" :sprint="sprint.id" />

        <div
            v-if="!hasCost"
            class="rounded-xl border border-dashed p-10 text-center text-sm text-muted-foreground"
        >
            Ehhez a sprinthez még nincs rögzített AI-költség.
        </div>

        <template v-else>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <StatCard
                    label="Összköltség"
                    :value="formatUsd(economics.total_cost)"
                    :hint="`${economics.run_count} futás`"
                />
                <StatCard
                    label="Átlag / feladat"
                    :value="formatUsd(economics.avg_per_task)"
                    :hint="`${economics.tasks_with_cost} költséges feladat`"
                />
                <StatCard
                    label="Átlag / futás"
                    :value="formatUsd(economics.avg_per_run)"
                />
                <StatCard
                    v-if="economics.top_task"
                    label="Legdrágább feladat"
                    :value="formatUsd(economics.top_task.cost)"
                    :hint="economics.top_task.title"
                />
            </div>

            <div class="grid gap-4 lg:grid-cols-5">
                <Card class="lg:col-span-3">
                    <CardHeader>
                        <CardTitle>Költség feladatonként</CardTitle>
                        <CardDescription>
                            A legdrágább feladatok (max. 12).
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <BaseChart
                            type="bar"
                            :series="costByTaskSeries"
                            :options="costByTaskOptions"
                            :height="360"
                        />
                    </CardContent>
                </Card>

                <Card class="lg:col-span-2">
                    <CardHeader>
                        <CardTitle>Költség agentenként</CardTitle>
                        <CardDescription>
                            A költség megoszlása az agentek között.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <BaseChart
                            type="donut"
                            :series="costByAgentSeries"
                            :options="costByAgentOptions"
                            :height="360"
                        />
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>Költség az időben</CardTitle>
                    <CardDescription>
                        A sprint kumulált AI-költsége.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <BaseChart
                        type="area"
                        :series="cumulativeSeries"
                        :options="cumulativeOptions"
                        :height="260"
                    />
                </CardContent>
            </Card>

            <div class="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle>Feladatok</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow class="hover:bg-transparent">
                                    <TableHead>Feladat</TableHead>
                                    <TableHead class="text-right"
                                        >Futások</TableHead
                                    >
                                    <TableHead class="text-right"
                                        >Költség</TableHead
                                    >
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow
                                    v-for="row in economics.by_task"
                                    :key="row.task_id"
                                >
                                    <TableCell class="max-w-xs truncate">
                                        <Link
                                            :href="
                                                projects.tasks.show({
                                                    project: project.name,
                                                    task: row.task_id,
                                                }).url
                                            "
                                            class="hover:underline"
                                        >
                                            {{ row.title }}
                                        </Link>
                                    </TableCell>
                                    <TableCell
                                        class="text-right tabular-nums text-muted-foreground"
                                    >
                                        {{ row.run_count }}
                                    </TableCell>
                                    <TableCell
                                        class="text-right tabular-nums"
                                    >
                                        {{ formatUsd(row.cost) }}
                                    </TableCell>
                                </TableRow>
                                <TableEmpty
                                    v-if="economics.by_task.length === 0"
                                    :colspan="3"
                                >
                                    Nincs költséges feladat.
                                </TableEmpty>
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Agentek</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow class="hover:bg-transparent">
                                    <TableHead>Agent</TableHead>
                                    <TableHead class="text-right"
                                        >Feladatok</TableHead
                                    >
                                    <TableHead class="text-right"
                                        >Futások</TableHead
                                    >
                                    <TableHead class="text-right"
                                        >Költség</TableHead
                                    >
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow
                                    v-for="row in economics.by_agent"
                                    :key="row.agent_id ?? 'system'"
                                >
                                    <TableCell>
                                        <span
                                            class="flex items-center gap-2 whitespace-nowrap"
                                        >
                                            <AgentAvatar
                                                :name="row.name"
                                                :src="row.avatar_url"
                                                class="size-6 shrink-0"
                                            />
                                            {{ row.name }}
                                        </span>
                                    </TableCell>
                                    <TableCell
                                        class="text-right tabular-nums text-muted-foreground"
                                    >
                                        {{ row.task_count }}
                                    </TableCell>
                                    <TableCell
                                        class="text-right tabular-nums text-muted-foreground"
                                    >
                                        {{ row.run_count }}
                                    </TableCell>
                                    <TableCell
                                        class="text-right tabular-nums"
                                    >
                                        {{ formatUsd(row.cost) }}
                                    </TableCell>
                                </TableRow>
                                <TableEmpty
                                    v-if="economics.by_agent.length === 0"
                                    :colspan="4"
                                >
                                    Nincs agent-költség.
                                </TableEmpty>
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </template>
    </div>
</template>
