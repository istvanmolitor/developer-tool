<script setup lang="ts">
import { Head, Link, useHttp } from '@inertiajs/vue3';
import {
    Bot,
    ChevronDown,
    ClipboardList,
    Info,
    Loader2,
    MessageSquare,
    Wrench,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AgentAvatar from '@/components/AgentAvatar.vue';
import MarkdownMessage from '@/components/MarkdownMessage.vue';
import { Badge, type BadgeVariants } from '@/components/ui/badge';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { index as analysisIndex } from '@/routes/analysis';
import { index } from '@/routes/agent-contexts';
import { details as mcpDetails } from '@/routes/mcp-tool-calls';
import { show as promptRunShow } from '@/routes/prompt-runs';
import questionnaireRoutes from '@/routes/questionnaires';

type McpCall = {
    id: number;
    server: string;
    tool: string;
    status: string;
    duration_ms: number | null;
    created_at: string | null;
};

type Run = {
    id: number;
    prompt: string;
    status: string;
    exit_code: number | null;
    output: string | null;
    error_output: string | null;
    cost_usd: string | null;
    created_at: string | null;
    started_at: string | null;
    finished_at: string | null;
    calls: McpCall[];
};

type Context = {
    id: number;
    session_id: string | null;
    created_at: string | null;
    project: { id: number; name: string } | null;
    agent: { id: number; name: string; avatar_url: string | null } | null;
    user: { id: number; name: string } | null;
    task: { id: number; title: string } | null;
    runs_count: number;
    calls_count: number;
    total_cost: string;
};

/** Egy MCP hívás nagy mezői, külön kérve a kinyitáskor. */
type CallDetails = {
    id: number;
    arguments: Record<string, unknown> | null;
    result: string | null;
    error_message: string | null;
};

type Questionnaire = {
    id: number;
    title: string;
    status: string;
    status_label: string;
    recipient_email: string | null;
    questions_count: number;
    sent_at: string | null;
    answered_at: string | null;
    approved_at: string | null;
};

const props = defineProps<{
    context: Context;
    runs: Run[];
    questionnaires: Questionnaire[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Elemzés', href: analysisIndex().url },
            { title: 'Kontextusok', href: index().url },
        ],
    },
});

const title = computed(
    () =>
        props.context.task?.title ??
        props.runs[0]?.prompt?.replace(/\s+/g, ' ').trim().slice(0, 80) ??
        `#${props.context.id}`,
);

// A hívások argumentumai és eredménye nem utaznak az oldallal — nagyok
// lehetnek —, ezért a hívás kinyitásakor kérjük le a hívás saját végpontjáról.
const callDetails = ref<Record<number, CallDetails>>({});
const callLoading = ref<Record<number, boolean>>({});
const callError = ref<Record<number, string>>({});

const detailsHttp = useHttp<Record<string, never>, CallDetails>({});

async function loadCall(call: McpCall, open: boolean): Promise<void> {
    if (!open || callDetails.value[call.id] || callLoading.value[call.id]) {
        return;
    }

    callLoading.value[call.id] = true;
    delete callError.value[call.id];

    try {
        callDetails.value[call.id] = await detailsHttp.get(
            mcpDetails(call.id).url,
        );
    } catch {
        callError.value[call.id] = 'A részletek betöltése nem sikerült.';
    } finally {
        callLoading.value[call.id] = false;
    }
}

function prettyArguments(id: number): string | null {
    const args = callDetails.value[id]?.arguments;

    if (!args || Object.keys(args).length === 0) {
        return null;
    }

    return JSON.stringify(args, null, 2);
}

const RUN_STATUS: Record<
    string,
    { label: string; variant: 'done' | 'destructive' | 'outline' | 'secondary' }
> = {
    pending: { label: 'Várakozik', variant: 'secondary' },
    running: { label: 'Fut', variant: 'outline' },
    completed: { label: 'Kész', variant: 'done' },
    failed: { label: 'Hibás', variant: 'destructive' },
};

function runStatus(value: string) {
    return RUN_STATUS[value] ?? { label: value, variant: 'outline' as const };
}

function callStatusVariant(value: string): 'done' | 'destructive' {
    return value === 'ok' ? 'done' : 'destructive';
}

function questionnaireStatusVariant(value: string): BadgeVariants['variant'] {
    switch (value) {
        case 'sent':
            return 'todo';
        case 'answered':
            return 'review';
        case 'approved':
            return 'done';
        default:
            return 'secondary';
    }
}

function callStatusLabel(value: string): string {
    return value === 'ok' ? 'Sikeres' : 'Hibás';
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : '—';
}

function formatTime(value: string | null): string {
    return value
        ? new Date(value).toLocaleTimeString('hu-HU', {
              hour: '2-digit',
              minute: '2-digit',
              second: '2-digit',
          })
        : '—';
}

function formatDuration(value: number | null): string {
    if (value === null) return '—';
    if (value < 1000) return `${value} ms`;

    return `${(value / 1000).toFixed(2)} s`;
}

function formatCost(value: string | null): string {
    const n = Number(value ?? 0);

    return n > 0 ? `$${n.toFixed(4)}` : '—';
}
</script>

<template>
    <Head :title="`Kontextus: ${title}`" />

    <div class="mx-auto flex h-full w-full max-w-3xl flex-1 flex-col gap-6 p-4">
        <!-- Fejléc: a kontextus kicsoda-micsoda adatai. -->
        <div class="flex flex-col gap-3 rounded-xl border bg-card p-5">
            <div class="flex items-start gap-3">
                <AgentAvatar
                    v-if="context.agent"
                    :name="context.agent.name"
                    :src="context.agent.avatar_url"
                    class="size-11 shrink-0"
                />
                <div class="flex min-w-0 flex-1 flex-col gap-1">
                    <h1 class="truncate text-lg font-semibold">{{ title }}</h1>
                    <div
                        class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground"
                    >
                        <Badge v-if="context.task" variant="outline"
                            >Feladat</Badge
                        >
                        <Badge v-else variant="secondary">Csevegés</Badge>
                        <span>{{ context.agent?.name ?? 'nincs agent' }}</span>
                        <span aria-hidden>·</span>
                        <span>{{ context.project?.name ?? '—' }}</span>
                        <span aria-hidden>·</span>
                        <span>{{
                            context.user?.name ?? 'ismeretlen felhasználó'
                        }}</span>
                    </div>
                </div>
            </div>

            <div
                class="flex flex-wrap gap-x-6 gap-y-1 border-t pt-3 text-sm text-muted-foreground"
            >
                <span>{{ context.runs_count }} futás</span>
                <span>{{ context.calls_count }} MCP hívás</span>
                <span>Összköltség: {{ formatCost(context.total_cost) }}</span>
                <span>Indult: {{ formatDate(context.created_at) }}</span>
                <span v-if="context.session_id" class="truncate">
                    session: {{ context.session_id }}
                </span>
            </div>
        </div>

        <!-- Kérdőívek: amiket az agent ebben a kontextusban hozott létre. -->
        <div
            v-if="questionnaires.length > 0"
            class="flex flex-col gap-3 rounded-xl border bg-card p-5"
        >
            <h2 class="flex items-center gap-2 text-sm font-semibold">
                <ClipboardList class="size-4 text-muted-foreground" />
                Kérdőívek
            </h2>
            <Link
                v-for="questionnaire in questionnaires"
                :key="questionnaire.id"
                :href="questionnaireRoutes.show(questionnaire.id).url"
                class="flex flex-col gap-1.5 rounded-lg border p-3 transition-colors hover:border-primary/50"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-medium">{{ questionnaire.title }}</span>
                    <Badge
                        :variant="
                            questionnaireStatusVariant(questionnaire.status)
                        "
                    >
                        {{ questionnaire.status_label }}
                    </Badge>
                </div>
                <div
                    class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
                >
                    <span v-if="questionnaire.recipient_email">{{
                        questionnaire.recipient_email
                    }}</span>
                    <span>{{ questionnaire.questions_count }} kérdés</span>
                    <span v-if="questionnaire.sent_at"
                        >Kiküldve: {{ formatDate(questionnaire.sent_at) }}</span
                    >
                    <span v-if="questionnaire.answered_at"
                        >Kitöltve:
                        {{ formatDate(questionnaire.answered_at) }}</span
                    >
                    <span
                        v-if="questionnaire.approved_at"
                        class="font-medium text-status-done"
                        >Jóváhagyva:
                        {{ formatDate(questionnaire.approved_at) }}</span
                    >
                </div>
            </Link>
        </div>

        <!-- Idővonal: prompt → MCP hívások → válasz, futásonként. -->
        <div v-if="runs.length === 0" class="rounded-xl border p-8 text-center">
            <p class="text-sm text-muted-foreground">
                Ebben a kontextusban még nem futott prompt.
            </p>
        </div>

        <div v-else class="flex flex-col">
            <template v-for="(run, runIndex) in runs" :key="run.id">
                <!-- Prompt -->
                <div class="flex gap-4">
                    <div class="flex flex-col items-center">
                        <div
                            class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground"
                        >
                            <MessageSquare class="size-4" />
                        </div>
                        <div class="w-px flex-1 bg-border"></div>
                    </div>
                    <div class="flex-1 pb-6">
                        <div
                            class="mb-1 flex items-center justify-between gap-2"
                        >
                            <span class="text-sm font-medium"
                                >Prompt
                                <span class="text-muted-foreground"
                                    >#{{ runIndex + 1 }}</span
                                ></span
                            >
                            <div class="flex items-center gap-3">
                                <span
                                    class="text-xs whitespace-nowrap text-muted-foreground"
                                >
                                    {{ formatDate(run.created_at) }}
                                </span>
                                <Link
                                    :href="promptRunShow(run.id).url"
                                    class="inline-flex items-center gap-1 text-xs whitespace-nowrap text-muted-foreground hover:text-foreground hover:underline"
                                    title="A futtatás részletei"
                                >
                                    <Info class="size-3.5" />
                                    Részletek
                                </Link>
                            </div>
                        </div>
                        <div
                            class="rounded-lg border bg-muted/40 p-3 text-sm break-words whitespace-pre-wrap"
                        >
                            {{ run.prompt }}
                        </div>
                    </div>
                </div>

                <!-- MCP hívások -->
                <div
                    v-for="call in run.calls"
                    :key="call.id"
                    class="flex gap-4"
                >
                    <div class="flex flex-col items-center">
                        <div
                            class="flex size-9 shrink-0 items-center justify-center rounded-full border bg-background text-muted-foreground"
                        >
                            <Wrench class="size-4" />
                        </div>
                        <div class="w-px flex-1 bg-border"></div>
                    </div>
                    <div class="flex-1 pb-6">
                        <Collapsible
                            @update:open="(open) => loadCall(call, open)"
                        >
                            <CollapsibleTrigger
                                class="group flex w-full items-center gap-2 rounded-lg border p-3 text-left hover:bg-accent/50"
                            >
                                <Badge variant="outline" class="shrink-0">{{
                                    call.server
                                }}</Badge>
                                <span
                                    class="min-w-0 flex-1 truncate font-mono text-sm"
                                    >{{ call.tool }}</span
                                >
                                <Badge
                                    :variant="callStatusVariant(call.status)"
                                    class="shrink-0"
                                >
                                    {{ callStatusLabel(call.status) }}
                                </Badge>
                                <span
                                    class="shrink-0 text-xs whitespace-nowrap text-muted-foreground tabular-nums"
                                >
                                    {{ formatDuration(call.duration_ms) }}
                                </span>
                                <span
                                    class="shrink-0 text-xs whitespace-nowrap text-muted-foreground"
                                >
                                    {{ formatTime(call.created_at) }}
                                </span>
                                <ChevronDown
                                    class="size-4 shrink-0 text-muted-foreground transition-transform group-data-[state=open]:rotate-180"
                                />
                            </CollapsibleTrigger>
                            <CollapsibleContent>
                                <div class="mt-2 flex flex-col gap-3">
                                    <p
                                        v-if="callLoading[call.id]"
                                        class="flex items-center gap-2 rounded-md bg-muted p-3 text-xs text-muted-foreground"
                                    >
                                        <Loader2 class="size-4 animate-spin" />
                                        Részletek betöltése…
                                    </p>
                                    <p
                                        v-else-if="callError[call.id]"
                                        class="rounded-md bg-destructive/10 p-3 text-xs text-destructive"
                                    >
                                        {{ callError[call.id] }}
                                    </p>
                                    <template v-else-if="callDetails[call.id]">
                                        <div class="flex flex-col gap-1.5">
                                            <h3
                                                class="text-xs font-medium text-muted-foreground"
                                            >
                                                Argumentumok
                                            </h3>
                                            <pre
                                                v-if="prettyArguments(call.id)"
                                                class="max-h-80 overflow-auto rounded-md bg-muted p-3 text-xs break-words whitespace-pre-wrap"
                                                >{{
                                                    prettyArguments(call.id)
                                                }}</pre>
                                            <p
                                                v-else
                                                class="rounded-md bg-muted p-3 text-xs text-muted-foreground italic"
                                            >
                                                Nincs argumentum.
                                            </p>
                                        </div>
                                        <div class="flex flex-col gap-1.5">
                                            <h3
                                                class="text-xs font-medium text-muted-foreground"
                                            >
                                                Eredmény
                                            </h3>
                                            <pre
                                                v-if="
                                                    callDetails[call.id].result
                                                "
                                                class="max-h-80 overflow-auto rounded-md bg-muted p-3 text-xs break-words whitespace-pre-wrap"
                                                >{{
                                                    callDetails[call.id].result
                                                }}</pre>
                                            <pre
                                                v-if="
                                                    callDetails[call.id]
                                                        .error_message
                                                "
                                                class="max-h-60 overflow-auto rounded-md bg-destructive/10 p-3 text-xs break-words whitespace-pre-wrap text-destructive"
                                                >{{
                                                    callDetails[call.id]
                                                        .error_message
                                                }}</pre>
                                            <p
                                                v-if="
                                                    !callDetails[call.id]
                                                        .result &&
                                                    !callDetails[call.id]
                                                        .error_message
                                                "
                                                class="rounded-md bg-muted p-3 text-xs text-muted-foreground italic"
                                            >
                                                Nincs eredmény.
                                            </p>
                                        </div>
                                    </template>
                                </div>
                            </CollapsibleContent>
                        </Collapsible>
                    </div>
                </div>

                <!-- Válasz -->
                <div class="flex gap-4">
                    <div class="flex flex-col items-center">
                        <div
                            class="flex size-9 shrink-0 items-center justify-center rounded-full bg-foreground text-background"
                        >
                            <Bot class="size-4" />
                        </div>
                        <!-- Az utolsó futás válasza alatt már nincs folytatás. -->
                        <div
                            v-if="runIndex < runs.length - 1"
                            class="w-px flex-1 bg-border"
                        ></div>
                    </div>
                    <div class="flex-1 pb-6">
                        <div
                            class="mb-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                        >
                            <span class="text-sm font-medium text-foreground"
                                >Válasz</span
                            >
                            <Badge :variant="runStatus(run.status).variant">
                                {{ runStatus(run.status).label }}
                            </Badge>
                            <span v-if="formatCost(run.cost_usd) !== '—'">{{
                                formatCost(run.cost_usd)
                            }}</span>
                            <span>{{ formatDate(run.finished_at) }}</span>
                        </div>
                        <div
                            v-if="run.output"
                            class="max-h-[32rem] overflow-auto rounded-lg border p-3"
                        >
                            <MarkdownMessage :content="run.output" />
                        </div>
                        <p
                            v-else-if="
                                run.status === 'pending' ||
                                run.status === 'running'
                            "
                            class="rounded-lg border border-dashed p-3 text-sm text-muted-foreground italic"
                        >
                            A futás még nem fejeződött be.
                        </p>
                        <p
                            v-else
                            class="rounded-lg border border-dashed p-3 text-sm text-muted-foreground italic"
                        >
                            Nincs kimenet.
                        </p>
                        <pre
                            v-if="run.error_output"
                            class="mt-2 max-h-60 overflow-auto rounded-lg bg-destructive/10 p-3 text-xs break-words whitespace-pre-wrap text-destructive"
                            >{{ run.error_output }}</pre>
                    </div>
                </div>
            </template>
        </div>
    </div>
</template>
