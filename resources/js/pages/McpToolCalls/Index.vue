<script setup lang="ts">
import { Head, useHttp, usePoll } from '@inertiajs/vue3';
import { Info, Loader2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import AgentAvatar from '@/components/AgentAvatar.vue';
import FilterSelect from '@/components/FilterSelect.vue';
import Heading from '@/components/Heading.vue';
import ListSearchInput from '@/components/ListSearchInput.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import type { Paginator } from '@/components/PaginationBar.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useListFilters } from '@/composables/useListFilters';
import { index as analysisIndex } from '@/routes/analysis';
import { index, show } from '@/routes/mcp-tool-calls';

type Option = { value: string; label: string };

type McpToolCall = {
    id: number;
    prompt_run_id: number | null;
    server: string;
    tool: string;
    status: string;
    duration_ms: number | null;
    created_at: string;
    // Agent and project come from the run's context, not the call itself.
    prompt_run: {
        id: number;
        agent: { id: number; name: string; avatar_url: string | null } | null;
        project: { id: number; name: string } | null;
    } | null;
};

/** A hívás nagy mezői, külön kérve a részletek modalhoz. */
type CallDetails = {
    id: number;
    arguments: Record<string, unknown> | null;
    result: string | null;
    error_message: string | null;
};

type Filters = {
    q: string;
    server: string | null;
    tool: string | null;
    status: string | null;
    project: number | null;
    agent: number | null;
    sort: string;
};

const props = defineProps<{
    calls: Paginator & { data: McpToolCall[] };
    filters: Filters;
    servers: string[];
    tools: string[];
    statuses: Option[];
    projects: { id: number; name: string }[];
    agents: { id: number; name: string }[];
    sorts: Option[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Elemzés', href: analysisIndex().url },
            { title: 'MCP hívások', href: index().url },
        ],
    },
});

// Keep the list fresh while new calls land.
usePoll(5000);

// A rendezés (sort) nem szűrő: mindig érvényes értéke van, ezért a
// „Szűrők törlése” gomb és az üres állapot nem veszi figyelembe.
const { filters } = useListFilters<Filters>({ ...props.filters });

const serverOptions = computed(() =>
    props.servers.map((server) => ({ value: server, label: server })),
);

const toolOptions = computed(() =>
    props.tools.map((tool) => ({ value: tool, label: tool })),
);

const projectOptions = props.projects.map((project) => ({
    value: project.id,
    label: project.name,
}));

const agentOptions = props.agents.map((agent) => ({
    value: agent.id,
    label: agent.name,
}));

const hasFilters = computed(
    () =>
        filters.q !== '' ||
        filters.server !== null ||
        filters.tool !== null ||
        filters.status !== null ||
        filters.project !== null ||
        filters.agent !== null,
);

function clearFilters(): void {
    filters.q = '';
    filters.server = null;
    filters.tool = null;
    filters.status = null;
    filters.project = null;
    filters.agent = null;
}

const selected = ref<McpToolCall | null>(null);

// A hívás argumentumai és eredménye nem utaznak a listával — nagyok lehetnek —,
// ezért a modal nyitásakor kérjük le a hívás saját végpontjáról.
const details = ref<CallDetails | null>(null);
const detailsLoading = ref(false);
const detailsError = ref<string | null>(null);

const detailsHttp = useHttp<Record<string, never>, CallDetails>({});

const prettyArguments = computed(() => {
    const args = details.value?.arguments;

    if (args === null || args === undefined || Object.keys(args).length === 0) {
        return null;
    }

    return JSON.stringify(args, null, 2);
});

async function openDetails(call: McpToolCall): Promise<void> {
    selected.value = call;
    details.value = null;
    detailsError.value = null;
    detailsLoading.value = true;

    try {
        details.value = await detailsHttp.get(show(call.id).url);
    } catch {
        detailsError.value = 'A részletek betöltése nem sikerült.';
    } finally {
        detailsLoading.value = false;
    }
}

function closeDetails(): void {
    detailsHttp.cancel();
    selected.value = null;
}

function statusLabel(value: string): string {
    return props.statuses.find((o) => o.value === value)?.label ?? value;
}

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
</script>

<template>
    <Head title="MCP hívások" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="MCP hívások"
            description="Minden MCP tool-hívás: melyik agent melyik eszközt hívta, milyen argumentumokkal és mit kapott vissza."
        />

        <div class="flex flex-wrap items-center gap-2">
            <ListSearchInput
                v-model="filters.q"
                placeholder="Keresés tool, szerver, argumentum…"
            />
            <FilterSelect
                v-model="filters.server"
                :options="serverOptions"
                all-label="Minden szerver"
                label="Szerver"
            />
            <FilterSelect
                v-model="filters.tool"
                :options="toolOptions"
                all-label="Minden tool"
                label="Tool"
            />
            <FilterSelect
                v-model="filters.status"
                :options="props.statuses"
                all-label="Minden státusz"
                label="Státusz"
            />
            <FilterSelect
                v-model="filters.agent"
                :options="agentOptions"
                all-label="Minden agent"
                label="Agent"
            />
            <FilterSelect
                v-model="filters.project"
                :options="projectOptions"
                all-label="Minden projekt"
                label="Projekt"
            />
            <Select v-model="filters.sort">
                <SelectTrigger
                    size="sm"
                    class="w-full sm:w-48"
                    aria-label="Rendezés"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="option in props.sorts"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <Button
                v-if="hasFilters"
                variant="ghost"
                size="sm"
                @click="clearFilters"
            >
                Szűrők törlése
            </Button>
        </div>

        <Table>
            <TableHeader>
                <TableRow class="hover:bg-transparent">
                    <TableHead>Időpont</TableHead>
                    <TableHead>Szerver</TableHead>
                    <TableHead>Tool</TableHead>
                    <TableHead>Agent</TableHead>
                    <TableHead>Projekt</TableHead>
                    <TableHead>Státusz</TableHead>
                    <TableHead class="text-right">Idő</TableHead>
                    <TableHead
                        ><span class="sr-only">Műveletek</span></TableHead
                    >
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow v-for="call in props.calls.data" :key="call.id">
                    <TableCell class="whitespace-nowrap text-muted-foreground">
                        {{ formatDate(call.created_at) }}
                    </TableCell>
                    <TableCell>
                        <Badge variant="outline">{{ call.server }}</Badge>
                    </TableCell>
                    <TableCell class="font-medium whitespace-nowrap">
                        {{ call.tool }}
                    </TableCell>
                    <TableCell>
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
                    </TableCell>
                    <TableCell>
                        {{ call.prompt_run?.project?.name ?? '—' }}
                    </TableCell>
                    <TableCell>
                        <Badge :variant="statusVariant(call.status)">
                            {{ statusLabel(call.status) }}
                        </Badge>
                    </TableCell>
                    <TableCell
                        class="text-right whitespace-nowrap text-muted-foreground tabular-nums"
                    >
                        {{ formatDuration(call.duration_ms) }}
                    </TableCell>
                    <TableCell class="text-right">
                        <Button
                            variant="ghost"
                            size="icon"
                            title="Részletek"
                            @click="openDetails(call)"
                        >
                            <Info class="size-4" />
                        </Button>
                    </TableCell>
                </TableRow>
                <TableEmpty v-if="props.calls.data.length === 0" :colspan="8">
                    <template v-if="hasFilters">
                        Nincs a szűrésnek megfelelő hívás.
                    </template>
                    <template v-else>
                        Még nincs egyetlen MCP hívás sem.
                    </template>
                </TableEmpty>
            </TableBody>
        </Table>

        <PaginationBar :paginator="props.calls" noun="hívás" />
    </div>

    <Dialog
        :open="selected !== null"
        @update:open="(open) => !open && closeDetails()"
    >
        <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-4xl">
            <DialogHeader>
                <DialogTitle>
                    {{ selected?.server }} · {{ selected?.tool }}
                </DialogTitle>
                <DialogDescription>
                    {{ selected?.prompt_run?.agent?.name ?? 'nincs agent' }} ·
                    {{ selected?.prompt_run?.project?.name ?? '—' }} ·
                    {{ formatDate(selected?.created_at ?? null) }} ·
                    {{ formatDuration(selected?.duration_ms ?? null) }}
                </DialogDescription>
            </DialogHeader>

            <p
                v-if="detailsLoading"
                class="flex items-center gap-2 rounded-md bg-muted p-3 text-xs text-muted-foreground"
            >
                <Loader2 class="size-4 animate-spin" />
                Részletek betöltése…
            </p>
            <p
                v-else-if="detailsError"
                class="rounded-md bg-destructive/10 p-3 text-xs text-destructive"
            >
                {{ detailsError }}
            </p>
            <div v-else class="grid gap-4 md:grid-cols-2">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <h3 class="text-xs font-medium text-muted-foreground">
                        Argumentumok
                    </h3>
                    <pre
                        v-if="prettyArguments"
                        class="max-h-96 overflow-auto rounded-md bg-muted p-3 text-xs break-words whitespace-pre-wrap"
                        >{{ prettyArguments }}</pre>
                    <p
                        v-else
                        class="rounded-md bg-muted p-3 text-xs text-muted-foreground italic"
                    >
                        Nincs argumentum.
                    </p>
                </div>
                <div class="flex min-w-0 flex-col gap-1.5">
                    <h3 class="text-xs font-medium text-muted-foreground">
                        Eredmény
                    </h3>
                    <pre
                        v-if="details?.result"
                        class="max-h-96 overflow-auto rounded-md bg-muted p-3 text-xs break-words whitespace-pre-wrap"
                        >{{ details.result }}</pre>
                    <pre
                        v-if="details?.error_message"
                        class="max-h-60 overflow-auto rounded-md bg-destructive/10 p-3 text-xs break-words whitespace-pre-wrap text-destructive"
                        >{{ details.error_message }}</pre>
                    <p
                        v-if="!details?.result && !details?.error_message"
                        class="rounded-md bg-muted p-3 text-xs text-muted-foreground italic"
                    >
                        Nincs eredmény.
                    </p>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
