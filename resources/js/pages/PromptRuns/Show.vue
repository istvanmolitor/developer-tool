<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ExternalLink, Info } from '@lucide/vue';
import AgentAvatar from '@/components/AgentAvatar.vue';
import Heading from '@/components/Heading.vue';
import MarkdownMessage from '@/components/MarkdownMessage.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { show as agentContextShow } from '@/routes/agent-contexts';
import { index as analysisIndex } from '@/routes/analysis';
import { show as mcpShow } from '@/routes/mcp-tool-calls';
import { index as promptRunsIndex } from '@/routes/prompt-runs';
import projects from '@/routes/projects';

type Run = {
    id: number;
    agent_context_id: number;
    status: string;
    status_label: string;
    exit_code: number | null;
    cost_usd: string | null;
    prompt: string | null;
    output: string | null;
    error_output: string | null;
    started_at: string | null;
    finished_at: string | null;
    created_at: string;
    project: { id: number; name: string } | null;
    agent: { id: number; name: string; avatar_url: string | null } | null;
    task: { id: number; title: string } | null;
};

type McpCall = {
    id: number;
    server: string;
    tool: string;
    status: string;
    status_label: string;
    duration_ms: number | null;
    created_at: string | null;
};

const props = defineProps<{
    run: Run;
    mcpCalls: McpCall[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Elemzés', href: analysisIndex().url },
            { title: 'Prompt futások', href: promptRunsIndex().url },
            { title: 'Futtatás', href: '' },
        ],
    },
});

function statusVariant(
    value: string,
): 'todo' | 'ai' | 'done' | 'destructive' | 'outline' {
    if (value === 'pending') return 'todo';
    if (value === 'running') return 'ai';
    if (value === 'completed') return 'done';
    if (value === 'failed') return 'destructive';
    return 'outline';
}

function mcpStatusVariant(value: string): 'done' | 'destructive' | 'outline' {
    if (value === 'ok') return 'done';
    if (value === 'error') return 'destructive';
    return 'outline';
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : '—';
}

function formatCost(value: string | null): string {
    return value === null ? '—' : `$${Number(value).toFixed(4)}`;
}

function formatMs(value: number | null): string {
    if (value === null) return '—';
    if (value < 1000) return `${value} ms`;

    return `${(value / 1000).toFixed(2)} s`;
}

function duration(): string {
    if (props.run.started_at === null || props.run.finished_at === null) {
        return '—';
    }

    const seconds = Math.round(
        (new Date(props.run.finished_at).getTime() -
            new Date(props.run.started_at).getTime()) /
            1000,
    );

    return seconds < 60
        ? `${seconds} mp`
        : `${Math.floor(seconds / 60)} p ${seconds % 60} mp`;
}

const taskUrl =
    props.run.task !== null && props.run.project !== null
        ? projects.tasks.show({
              project: props.run.project.name,
              task: props.run.task.id,
          }).url
        : null;
</script>

<template>
    <Head :title="`Prompt futtatás #${run.id}`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            :title="`Prompt futtatás #${run.id}`"
            description="A futtatás adatai, válasza és az általa indított MCP hívások."
        />

        <dl
            class="grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl border p-4 text-sm sm:grid-cols-3 lg:grid-cols-6"
        >
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Státusz</dt>
                <dd>
                    <Badge :variant="statusVariant(run.status)">
                        {{ run.status_label }}
                    </Badge>
                </dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Agent</dt>
                <dd>
                    <span
                        v-if="run.agent"
                        class="flex items-center gap-2 whitespace-nowrap"
                    >
                        <AgentAvatar
                            :name="run.agent.name"
                            :src="run.agent.avatar_url"
                            class="size-6 shrink-0"
                        />
                        {{ run.agent.name }}
                    </span>
                    <span v-else class="text-muted-foreground">—</span>
                </dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Projekt</dt>
                <dd>{{ run.project?.name ?? '—' }}</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Kontextus</dt>
                <dd>
                    <Link
                        :href="agentContextShow(run.agent_context_id).url"
                        class="hover:underline"
                    >
                        #{{ run.agent_context_id }}
                    </Link>
                </dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Feladat</dt>
                <dd>
                    <a
                        v-if="taskUrl"
                        :href="taskUrl"
                        target="_blank"
                        rel="noopener"
                        class="flex items-center gap-1 hover:underline"
                        :title="run.task?.title"
                    >
                        <span class="truncate">{{ run.task?.title }}</span>
                        <ExternalLink class="size-3 shrink-0" />
                    </a>
                    <span v-else class="text-muted-foreground">—</span>
                </dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Futásidő</dt>
                <dd class="tabular-nums">{{ duration() }}</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Költség</dt>
                <dd class="tabular-nums">{{ formatCost(run.cost_usd) }}</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Kilépési kód</dt>
                <dd class="tabular-nums">{{ run.exit_code ?? '—' }}</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Létrehozva</dt>
                <dd class="whitespace-nowrap">
                    {{ formatDate(run.created_at) }}
                </dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Indult</dt>
                <dd class="whitespace-nowrap">
                    {{ formatDate(run.started_at) }}
                </dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Befejeződött</dt>
                <dd class="whitespace-nowrap">
                    {{ formatDate(run.finished_at) }}
                </dd>
            </div>
        </dl>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="flex min-w-0 flex-col gap-1.5">
                <h3 class="text-sm font-semibold">Prompt</h3>
                <div
                    v-if="run.prompt"
                    class="max-h-[32rem] overflow-auto rounded-md bg-muted p-3"
                >
                    <MarkdownMessage :content="run.prompt" />
                </div>
                <p
                    v-else
                    class="rounded-md bg-muted p-3 text-xs text-muted-foreground italic"
                >
                    Nincs prompt.
                </p>
            </div>
            <div class="flex min-w-0 flex-col gap-1.5">
                <h3 class="text-sm font-semibold">Válasz</h3>
                <div
                    v-if="run.output"
                    class="max-h-[32rem] overflow-auto rounded-md bg-muted p-3"
                >
                    <MarkdownMessage :content="run.output" />
                </div>
                <pre
                    v-if="run.error_output"
                    class="max-h-80 overflow-auto rounded-md bg-destructive/10 p-3 text-xs break-words whitespace-pre-wrap text-destructive"
                    >{{ run.error_output }}</pre>
                <p
                    v-if="!run.output && !run.error_output"
                    class="rounded-md bg-muted p-3 text-xs text-muted-foreground italic"
                >
                    Nincs kimenet.
                </p>
            </div>
        </div>

        <div class="flex flex-col gap-1.5">
            <h3 class="text-sm font-semibold">
                MCP hívások ({{ mcpCalls.length }})
            </h3>
            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead>Időpont</TableHead>
                        <TableHead>Szerver</TableHead>
                        <TableHead>Tool</TableHead>
                        <TableHead>Státusz</TableHead>
                        <TableHead class="text-right">Idő</TableHead>
                        <TableHead
                            ><span class="sr-only">Műveletek</span></TableHead
                        >
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty v-if="mcpCalls.length === 0" :colspan="6">
                        Ez a futtatás nem hívott MCP eszközt.
                    </TableEmpty>
                    <TableRow v-for="call in mcpCalls" :key="call.id">
                        <TableCell
                            class="whitespace-nowrap text-muted-foreground"
                        >
                            {{ formatDate(call.created_at) }}
                        </TableCell>
                        <TableCell>
                            <Badge variant="outline">{{ call.server }}</Badge>
                        </TableCell>
                        <TableCell class="font-medium whitespace-nowrap">
                            {{ call.tool }}
                        </TableCell>
                        <TableCell>
                            <Badge :variant="mcpStatusVariant(call.status)">
                                {{ call.status_label }}
                            </Badge>
                        </TableCell>
                        <TableCell
                            class="text-right whitespace-nowrap text-muted-foreground tabular-nums"
                        >
                            {{ formatMs(call.duration_ms) }}
                        </TableCell>
                        <TableCell class="text-right">
                            <Button
                                variant="ghost"
                                size="icon"
                                as-child
                                title="A hívás részletei"
                            >
                                <Link :href="mcpShow(call.id).url">
                                    <Info class="size-4" />
                                    <span class="sr-only"
                                        >A hívás részletei</span
                                    >
                                </Link>
                            </Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <div>
            <Link
                :href="promptRunsIndex().url"
                class="text-sm text-muted-foreground hover:underline"
            >
                ← Vissza a prompt futásokhoz
            </Link>
        </div>
    </div>
</template>
