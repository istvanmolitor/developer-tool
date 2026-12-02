<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
import { computed } from 'vue';
import AgentAvatar from '@/components/AgentAvatar.vue';
import FilterSelect from '@/components/FilterSelect.vue';
import Heading from '@/components/Heading.vue';
import ListSearchInput from '@/components/ListSearchInput.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import type { Paginator } from '@/components/PaginationBar.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
                            as-child
                            title="Részletek"
                        >
                            <Link :href="show(call.id).url">
                                <Info class="size-4" />
                                <span class="sr-only">Részletek</span>
                            </Link>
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
</template>
