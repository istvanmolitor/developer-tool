<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    Clock,
    Info,
    ListTodo,
    Loader2,
    Terminal,
    Wallet,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import DashboardCardHeader from '@/components/DashboardCardHeader.vue';
import DashboardChat from '@/components/DashboardChat.vue';
import type { DashboardChatData } from '@/components/DashboardChat.vue';
import DashboardChatContexts from '@/components/DashboardChatContexts.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { dashboard } from '@/routes';
import { edit as appSettings } from '@/routes/app-settings';
import { index as promptRuns } from '@/routes/prompt-runs';
import projects from '@/routes/projects';
import tasks from '@/routes/tasks';

type CostWindow = {
    cost: number;
    runs: number;
    limit: number | null;
};

type QueuedRun = {
    id: number;
    prompt: string;
    started_at: string | null;
    created_at: string;
    project: { id: number; name: string } | null;
    agent: { id: number; name: string } | null;
    task: { id: number; title: string } | null;
};

const props = defineProps<{
    promptQueue: {
        running: QueuedRun[];
        queued: QueuedRun[];
        queued_count: number;
    };
    chat: DashboardChatData;
    taskStats: {
        total: number;
        in_progress: number;
        open: number;
        done: number;
    };
    costStats: {
        daily: CostWindow;
        weekly: CostWindow;
    };
}>();

const costWindows = computed(() => [
    { key: 'daily', label: 'Ma', window: props.costStats.daily },
    { key: 'weekly', label: 'Ezen a héten', window: props.costStats.weekly },
]);

/** Percentage of tasks completed (done + closed), rounded. */
const taskDonePercent = computed(() => {
    if (props.taskStats.total <= 0) {
        return 0;
    }

    return Math.round((props.taskStats.done / props.taskStats.total) * 100);
});

/** How full the limit is, capped at 100% so the bar never overflows. */
function usedPercent(window: CostWindow): number {
    if (window.limit === null || window.limit <= 0) {
        return 0;
    }

    return Math.min(100, (window.cost / window.limit) * 100);
}

function formatUsd(value: number): string {
    return `$${value.toFixed(2)}`;
}

const selectedRun = ref<QueuedRun | null>(null);

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Vezérlőpult',
                href: dashboard(),
            },
        ],
    },
});

usePoll(4000, { only: ['promptQueue', 'chat', 'costStats', 'taskStats'] });

// Ticks every second so the elapsed time of a running prompt counts up live.
const now = ref(Date.now());
let ticker: ReturnType<typeof setInterval> | undefined;

onMounted(() => {
    ticker = setInterval(() => (now.value = Date.now()), 1000);
});

onBeforeUnmount(() => clearInterval(ticker));

function elapsed(since: string | null): string {
    if (since === null) {
        return '—';
    }

    const seconds = Math.max(
        0,
        Math.floor((now.value - new Date(since).getTime()) / 1000),
    );
    const minutes = Math.floor(seconds / 60);

    return minutes > 0 ? `${minutes} perc ${seconds % 60} mp` : `${seconds} mp`;
}
</script>

<template>
    <Head title="Vezérlőpult" />

    <div
        class="grid h-full flex-1 items-start gap-4 overflow-x-auto p-4 lg:grid-cols-[16rem_minmax(0,1fr)] xl:h-[calc(100svh-5rem)] xl:flex-none xl:grid-cols-[16rem_minmax(0,1fr)_24rem] xl:grid-rows-[minmax(0,1fr)] xl:items-stretch xl:group-has-data-[collapsible=icon]/sidebar-wrapper:h-[calc(100svh-4rem)]"
    >
        <DashboardChatContexts
            :contexts="chat.recent_contexts"
            :active-context-id="chat.context?.id ?? null"
        />

        <DashboardChat :chat="chat" />

        <div
            class="flex min-w-0 flex-col gap-4 lg:col-span-2 xl:col-span-1 xl:min-h-0 xl:overflow-y-auto"
        >
            <Card class="gap-0 overflow-hidden py-0">
                <DashboardCardHeader title="Promptok állapota">
                    <template #icon>
                        <Terminal class="size-4" />
                    </template>
                    <template #action>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            title="Promptok megnyitása"
                            as-child
                        >
                            <Link :href="promptRuns().url">
                                <ArrowUpRight class="size-4" />
                            </Link>
                        </Button>
                    </template>
                </DashboardCardHeader>
                <CardContent class="flex flex-col gap-4 py-4">
                    <div class="flex gap-6">
                        <div class="flex flex-col gap-1">
                            <span class="text-xs text-muted-foreground">
                                Fut
                            </span>
                            <span
                                class="text-2xl leading-none font-bold text-ai-foreground tabular-nums"
                            >
                                {{ promptQueue.running.length }}
                            </span>
                        </div>
                        <div class="flex flex-col gap-1">
                            <span class="text-xs text-muted-foreground">
                                Várakozik
                            </span>
                            <span
                                class="text-2xl leading-none font-bold tabular-nums"
                            >
                                {{ promptQueue.queued_count }}
                            </span>
                        </div>
                    </div>

                    <p
                        v-if="promptQueue.running.length === 0"
                        class="border-t pt-4 text-sm text-muted-foreground"
                    >
                        Jelenleg nem fut prompt.
                    </p>

                    <ul v-else class="flex flex-col divide-y border-t">
                        <li
                            v-for="run in promptQueue.running"
                            :key="run.id"
                            class="flex items-start gap-2 py-3"
                        >
                            <Loader2
                                class="mt-0.5 size-4 shrink-0 animate-spin text-ai-foreground"
                            />
                            <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span class="truncate text-sm font-medium">
                                    {{ run.prompt }}
                                </span>
                                <span
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ run.agent?.name ?? 'nincs agent' }} ·
                                    {{ run.project?.name ?? '—' }}
                                </span>
                            </div>
                            <span
                                class="mt-0.5 inline-flex shrink-0 items-center gap-1 text-xs text-muted-foreground tabular-nums"
                            >
                                <Clock class="size-3" />
                                {{ elapsed(run.started_at) }}
                            </span>
                            <Button
                                v-if="run.task && run.project"
                                variant="ghost"
                                size="icon-sm"
                                class="-mt-1 shrink-0"
                                :title="`Feladat: ${run.task.title}`"
                                as-child
                            >
                                <Link
                                    :href="
                                        projects.tasks.show({
                                            project: run.project.name,
                                            task: run.task.id,
                                        }).url
                                    "
                                >
                                    <ListTodo class="size-4" />
                                </Link>
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                class="-mt-1 shrink-0"
                                title="Prompt részletei"
                                @click="selectedRun = run"
                            >
                                <Info class="size-4" />
                            </Button>
                        </li>
                    </ul>
                </CardContent>
            </Card>

            <Card class="gap-0 overflow-hidden py-0">
                <DashboardCardHeader title="Költés">
                    <template #icon>
                        <Wallet class="size-4" />
                    </template>
                    <template #action>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            title="Költési beállítások megnyitása"
                            as-child
                        >
                            <Link :href="appSettings().url">
                                <ArrowUpRight class="size-4" />
                            </Link>
                        </Button>
                    </template>
                </DashboardCardHeader>
                <CardContent class="flex flex-col gap-4 py-4">
                    <div
                        v-for="item in costWindows"
                        :key="item.key"
                        class="flex flex-col gap-1"
                    >
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="text-xs text-muted-foreground">
                                {{ item.label }}
                            </span>
                            <span class="text-xs text-muted-foreground">
                                {{ item.window.runs }} prompt
                            </span>
                        </div>
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="text-xl leading-none font-bold">
                                {{ formatUsd(item.window.cost) }}
                            </span>
                            <span
                                v-if="item.window.limit !== null"
                                class="text-xs text-muted-foreground"
                            >
                                limit {{ formatUsd(item.window.limit) }}
                            </span>
                        </div>
                        <div
                            v-if="item.window.limit !== null"
                            class="h-2 w-full overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            :aria-valuenow="
                                Math.round(usedPercent(item.window))
                            "
                            aria-valuemin="0"
                            aria-valuemax="100"
                            :aria-label="`${item.label} költés a limithez képest`"
                        >
                            <div
                                class="h-full rounded-full transition-all"
                                :class="
                                    usedPercent(item.window) >= 100
                                        ? 'bg-destructive'
                                        : usedPercent(item.window) >= 80
                                          ? 'bg-amber-500'
                                          : 'bg-primary'
                                "
                                :style="{
                                    width: `${usedPercent(item.window)}%`,
                                }"
                            />
                        </div>
                        <p v-else class="text-xs text-muted-foreground">
                            Nincs limit beállítva.
                        </p>
                    </div>
                </CardContent>
            </Card>

            <Card class="gap-0 overflow-hidden py-0">
                <DashboardCardHeader title="Feladatok">
                    <template #icon>
                        <ListTodo class="size-4" />
                    </template>
                    <template #action>
                        <Button
                            variant="ghost"
                            size="icon-sm"
                            title="Feladatok megnyitása"
                            as-child
                        >
                            <Link :href="tasks.index().url">
                                <ArrowUpRight class="size-4" />
                            </Link>
                        </Button>
                    </template>
                </DashboardCardHeader>
                <CardContent class="flex flex-col gap-4 py-4">
                    <div class="flex gap-6">
                        <div class="flex flex-col gap-1">
                            <span class="text-xs text-muted-foreground">
                                Összes
                            </span>
                            <span class="text-2xl leading-none font-bold">
                                {{ taskStats.total }}
                            </span>
                        </div>
                        <div class="flex flex-col gap-1">
                            <span class="text-xs text-muted-foreground">
                                Nyitott
                            </span>
                            <span class="text-2xl leading-none font-bold">
                                {{ taskStats.open }}
                            </span>
                        </div>
                        <div class="flex flex-col gap-1">
                            <span class="text-xs text-muted-foreground">
                                Folyamatban
                            </span>
                            <span
                                class="text-2xl leading-none font-bold text-ai-foreground"
                            >
                                {{ taskStats.in_progress }}
                            </span>
                        </div>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <div
                            class="flex items-center justify-between text-xs text-muted-foreground"
                        >
                            <span>Kész</span>
                            <span>
                                {{ taskStats.done }} / {{ taskStats.total }} ·
                                {{ taskDonePercent }}%
                            </span>
                        </div>
                        <div
                            class="h-2 w-full overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            :aria-valuenow="taskDonePercent"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-label="Elkészült feladatok aránya"
                        >
                            <div
                                class="h-full rounded-full bg-primary transition-all"
                                :style="{ width: `${taskDonePercent}%` }"
                            />
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </div>

    <Dialog
        :open="selectedRun !== null"
        @update:open="(open) => !open && (selectedRun = null)"
    >
        <DialogContent class="max-h-[85vh] max-w-2xl overflow-y-auto">
            <DialogHeader>
                <DialogTitle>Futó prompt</DialogTitle>
                <DialogDescription>
                    {{ selectedRun?.agent?.name ?? 'nincs agent' }} ·
                    {{ selectedRun?.project?.name ?? '—' }} ·
                    {{ elapsed(selectedRun?.started_at ?? null) }}
                </DialogDescription>
            </DialogHeader>
            <pre
                class="rounded-md bg-muted p-3 text-xs break-words whitespace-pre-wrap"
                >{{ selectedRun?.prompt }}</pre>
        </DialogContent>
    </Dialog>
</template>
