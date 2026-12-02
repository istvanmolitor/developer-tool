<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AgentAvatar from '@/components/AgentAvatar.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { show as agentContextShow } from '@/routes/agent-contexts';
import { index as analysisIndex } from '@/routes/analysis';
import { index as mcpToolCallsIndex } from '@/routes/mcp-tool-calls';
import { show as promptRunShow } from '@/routes/prompt-runs';

type Call = {
    id: number;
    server: string;
    tool: string;
    status: string;
    status_label: string;
    duration_ms: number | null;
    created_at: string | null;
    arguments: Record<string, unknown> | null;
    result: string | null;
    error_message: string | null;
    prompt_run: {
        id: number;
        agent_context_id: number;
        project: { id: number; name: string } | null;
        agent: { id: number; name: string; avatar_url: string | null } | null;
    } | null;
};

const props = defineProps<{
    call: Call;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Elemzés', href: analysisIndex().url },
            { title: 'MCP hívások', href: mcpToolCallsIndex().url },
            { title: 'Hívás', href: '' },
        ],
    },
});

function statusVariant(value: string): 'done' | 'destructive' | 'outline' {
    if (value === 'ok') return 'done';
    if (value === 'error') return 'destructive';
    return 'outline';
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : '—';
}

function formatDuration(value: number | null): string {
    if (value === null) return '—';
    if (value < 1000) return `${value} ms`;

    return `${(value / 1000).toFixed(2)} s`;
}

const prettyArguments = computed(() => {
    const args = props.call.arguments;

    if (args === null || args === undefined || Object.keys(args).length === 0) {
        return null;
    }

    return JSON.stringify(args, null, 2);
});
</script>

<template>
    <Head :title="`MCP hívás #${call.id}`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            :title="`${call.server} · ${call.tool}`"
            description="Egy MCP tool-hívás adatai: argumentumok, eredmény és a futtatás, amelyben történt."
        />

        <dl
            class="grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl border p-4 text-sm sm:grid-cols-3 lg:grid-cols-6"
        >
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Szerver</dt>
                <dd>
                    <Badge variant="outline">{{ call.server }}</Badge>
                </dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Tool</dt>
                <dd class="font-mono break-all">{{ call.tool }}</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Státusz</dt>
                <dd>
                    <Badge :variant="statusVariant(call.status)">
                        {{ call.status_label }}
                    </Badge>
                </dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Időtartam</dt>
                <dd class="tabular-nums">
                    {{ formatDuration(call.duration_ms) }}
                </dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Agent</dt>
                <dd>
                    <span
                        v-if="call.prompt_run?.agent"
                        class="flex items-center gap-2 whitespace-nowrap"
                    >
                        <AgentAvatar
                            :name="call.prompt_run.agent.name"
                            :src="call.prompt_run.agent.avatar_url"
                            class="size-6 shrink-0"
                        />
                        {{ call.prompt_run.agent.name }}
                    </span>
                    <span v-else class="text-muted-foreground">—</span>
                </dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Projekt</dt>
                <dd>{{ call.prompt_run?.project?.name ?? '—' }}</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Időpont</dt>
                <dd class="whitespace-nowrap">
                    {{ formatDate(call.created_at) }}
                </dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Futtatás</dt>
                <dd>
                    <Link
                        v-if="call.prompt_run"
                        :href="promptRunShow(call.prompt_run.id).url"
                        class="hover:underline"
                    >
                        #{{ call.prompt_run.id }}
                    </Link>
                    <span v-else class="text-muted-foreground">—</span>
                </dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs text-muted-foreground">Kontextus</dt>
                <dd>
                    <Link
                        v-if="call.prompt_run"
                        :href="
                            agentContextShow(call.prompt_run.agent_context_id)
                                .url
                        "
                        class="hover:underline"
                    >
                        #{{ call.prompt_run.agent_context_id }}
                    </Link>
                    <span v-else class="text-muted-foreground">—</span>
                </dd>
            </div>
        </dl>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="flex min-w-0 flex-col gap-1.5">
                <h3 class="text-sm font-semibold">Argumentumok</h3>
                <pre
                    v-if="prettyArguments"
                    class="max-h-[32rem] overflow-auto rounded-md bg-muted p-3 text-xs break-words whitespace-pre-wrap"
                    >{{ prettyArguments }}</pre>
                <p
                    v-else
                    class="rounded-md bg-muted p-3 text-xs text-muted-foreground italic"
                >
                    Nincs argumentum.
                </p>
            </div>
            <div class="flex min-w-0 flex-col gap-1.5">
                <h3 class="text-sm font-semibold">Eredmény</h3>
                <pre
                    v-if="call.result"
                    class="max-h-[32rem] overflow-auto rounded-md bg-muted p-3 text-xs break-words whitespace-pre-wrap"
                    >{{ call.result }}</pre>
                <pre
                    v-if="call.error_message"
                    class="max-h-80 overflow-auto rounded-md bg-destructive/10 p-3 text-xs break-words whitespace-pre-wrap text-destructive"
                    >{{ call.error_message }}</pre>
                <p
                    v-if="!call.result && !call.error_message"
                    class="rounded-md bg-muted p-3 text-xs text-muted-foreground italic"
                >
                    Nincs eredmény.
                </p>
            </div>
        </div>

        <div>
            <Link
                :href="mcpToolCallsIndex().url"
                class="text-sm text-muted-foreground hover:underline"
            >
                ← Vissza az MCP hívásokhoz
            </Link>
        </div>
    </div>
</template>
