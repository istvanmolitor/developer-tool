<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
import { ArrowRight, Play } from "@lucide/vue";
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
import { formatAxisDate, formatDateTime, formatUsd } from "@/lib/format";
import projects from "@/routes/projects";
import ProjectNav from "../ProjectNav.vue";
import SprintHeader from "./components/SprintHeader.vue";
import SprintNav from "./components/SprintNav.vue";
import type {
    ProjectRef,
    SprintPayload,
    SprintSummary,
} from "./components/types";

type FeedItem = {
    type: "status" | "run";
    at: string | null;
    task: { id: number; title: string } | null;
    from: string | null;
    to: string | null;
    agent: { name: string; avatar_url: string | null } | null;
    status: string | null;
    cost: number | null;
};

const props = defineProps<{
    project: ProjectRef;
    sprint: SprintPayload;
    summary: SprintSummary;
    burndown: {
        dates: string[];
        remaining: number[];
        ideal: number[];
        total: number;
    };
    activity: {
        dates: string[];
        runs: number[];
        cost: number[];
        cumulative_cost: number[];
    };
    feed: FeedItem[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Projektek", href: projects.index().url }],
    },
});

const burndownSeries = computed(() => [
    { name: "Hátralévő", data: props.burndown.remaining },
    { name: "Ideális", data: props.burndown.ideal },
]);

const burndownOptions = computed(() => ({
    chart: { type: "line" },
    colors: ["#6366f1", "#9ca3af"],
    stroke: { curve: "straight", width: [3, 2], dashArray: [0, 5] },
    markers: { size: 0 },
    xaxis: { categories: props.burndown.dates.map(formatAxisDate) },
    yaxis: {
        min: 0,
        forceNiceScale: true,
        labels: { formatter: (v: number) => String(Math.round(v)) },
    },
    tooltip: { shared: true },
}));

const activitySeries = computed(() => [
    { name: "Futások", type: "column", data: props.activity.runs },
    { name: "Költség (USD)", type: "line", data: props.activity.cost },
]);

const activityOptions = computed(() => ({
    chart: { type: "line", stacked: false },
    colors: ["#06b6d4", "#f59e0b"],
    stroke: { width: [0, 2], curve: "smooth" },
    plotOptions: { bar: { columnWidth: "55%", borderRadius: 3 } },
    xaxis: { categories: props.activity.dates.map(formatAxisDate) },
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

const hasActivity = computed(() =>
    props.activity.runs.some((count) => count > 0),
);
</script>

<template>
    <Head :title="`${sprint.name} — idővonal`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <ProjectNav :name="project.name" />
        <SprintHeader :project="project" :sprint="sprint" :summary="summary" />
        <SprintNav :project="project.name" :sprint="sprint.id" />

        <div class="grid gap-4 lg:grid-cols-2">
            <Card>
                <CardHeader>
                    <CardTitle>Burndown</CardTitle>
                    <CardDescription>
                        A hátralévő feladatok száma az idő előrehaladtával, az
                        ideális ütemhez mérve.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <BaseChart
                        type="line"
                        :series="burndownSeries"
                        :options="burndownOptions"
                        :height="300"
                    />
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Fejlesztési aktivitás</CardTitle>
                    <CardDescription>
                        Napi prompt futások és a rájuk fordított költség.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <BaseChart
                        v-if="hasActivity"
                        type="line"
                        :series="activitySeries"
                        :options="activityOptions"
                        :height="300"
                    />
                    <p
                        v-else
                        class="py-16 text-center text-sm text-muted-foreground"
                    >
                        Ehhez a sprinthez még nincs rögzített futás.
                    </p>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle>Események</CardTitle>
                <CardDescription>
                    A sprint feladatainak státuszváltásai és futásai, legújabb
                    elöl.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <p
                    v-if="feed.length === 0"
                    class="py-8 text-center text-sm text-muted-foreground"
                >
                    Még nincs esemény.
                </p>
                <ul v-else class="flex flex-col gap-3">
                    <li
                        v-for="(item, index) in feed"
                        :key="index"
                        class="flex items-start gap-3 text-sm"
                    >
                        <span
                            class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full"
                            :class="
                                item.type === 'run'
                                    ? 'bg-muted'
                                    : 'bg-primary/10'
                            "
                        >
                            <AgentAvatar
                                v-if="item.type === 'run' && item.agent"
                                :name="item.agent.name"
                                :src="item.agent.avatar_url"
                                class="size-7"
                            />
                            <Play
                                v-else-if="item.type === 'run'"
                                class="size-3.5 text-muted-foreground"
                            />
                            <ArrowRight
                                v-else
                                class="size-3.5 text-primary"
                            />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p>
                                <template v-if="item.type === 'run'">
                                    <span class="font-medium">{{
                                        item.agent?.name ?? "Rendszer"
                                    }}</span>
                                    futtatás
                                    <span class="text-muted-foreground">
                                        · {{ formatUsd(item.cost) }}</span
                                    >
                                </template>
                                <template v-else>
                                    Státusz:
                                    <span class="text-muted-foreground">{{
                                        item.from ?? "—"
                                    }}</span>
                                    →
                                    <span class="font-medium">{{
                                        item.to ?? "—"
                                    }}</span>
                                </template>
                            </p>
                            <p class="truncate text-muted-foreground">
                                <Link
                                    v-if="item.task"
                                    :href="
                                        projects.tasks.show({
                                            project: project.name,
                                            task: item.task.id,
                                        }).url
                                    "
                                    class="hover:underline"
                                >
                                    {{ item.task.title }}
                                </Link>
                                <span class="whitespace-nowrap">
                                    · {{ formatDateTime(item.at) }}</span
                                >
                            </p>
                        </div>
                    </li>
                </ul>
            </CardContent>
        </Card>
    </div>
</template>
