<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { ExternalLink, Info } from '@lucide/vue';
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
import projects from '@/routes/projects';
import { index as analysisIndex } from '@/routes/analysis';
import { index, show } from '@/routes/prompt-runs';

type Option = { value: string; label: string };

type PromptRun = {
    id: number;
    prompt: string;
    status: string;
    exit_code: number | null;
    cost_usd: string | null;
    started_at: string | null;
    finished_at: string | null;
    created_at: string;
    project: { id: number; name: string } | null;
    agent: { id: number; name: string; avatar_url: string | null } | null;
    task: { id: number; title: string } | null;
};

type Filters = {
    q: string;
    status: string | null;
    project: number | null;
    agent: number | null;
    sort: string;
};

const props = defineProps<{
    runs: Paginator & { data: PromptRun[] };
    filters: Filters;
    statuses: Option[];
    projects: { id: number; name: string }[];
    agents: { id: number; name: string }[];
    sorts: Option[];
    paused: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Elemzés', href: analysisIndex().url },
            { title: 'Prompt futások', href: index().url },
        ],
    },
});

// Keep the list fresh while the user watches the queue drain.
usePoll(5000);

// A rendezés (sort) nem szűrő: mindig érvényes értéke van, ezért a
// „Szűrők törlése” gomb és az üres állapot nem veszi figyelembe.
const { filters } = useListFilters<Filters>({ ...props.filters });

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
        filters.status !== null ||
        filters.project !== null ||
        filters.agent !== null,
);

function clearFilters(): void {
    filters.q = '';
    filters.status = null;
    filters.project = null;
    filters.agent = null;
}

function statusLabel(value: string): string {
    return props.statuses.find((o) => o.value === value)?.label ?? value;
}

function statusVariant(
    value: string,
): 'todo' | 'ai' | 'done' | 'destructive' | 'outline' {
    if (value === 'pending') return 'todo';
    if (value === 'running') return 'ai';
    if (value === 'completed') return 'done';
    if (value === 'failed') return 'destructive';
    return 'outline';
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : '—';
}

function formatCost(value: string | null): string {
    return value === null ? '—' : `$${Number(value).toFixed(4)}`;
}

// A feladathoz tartozó futtatások a feladat saját oldalára mutatnak; a chatek
// (amelyek nem feladatból indultak) nem.
function taskUrl(run: PromptRun): string | null {
    if (run.task === null || run.project === null) {
        return null;
    }

    return projects.tasks.show({
        project: run.project.name,
        task: run.task.id,
    }).url;
}
</script>

<template>
    <Head title="Promptok" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="Promptok"
            description="Minden prompt futtatás: a sorban állók és a már lefutottak is."
        />

        <Badge v-if="props.paused" variant="secondary" class="w-fit">
            A futtatás szüneteltetve
        </Badge>

        <div class="flex flex-wrap items-center gap-2">
            <ListSearchInput
                v-model="filters.q"
                placeholder="Keresés a promptokban…"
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
                    <TableHead>#</TableHead>
                    <TableHead>Státusz</TableHead>
                    <TableHead>Agent</TableHead>
                    <TableHead>Projekt</TableHead>
                    <TableHead>Feladat</TableHead>
                    <TableHead class="text-right">Költség</TableHead>
                    <TableHead>Létrehozva</TableHead>
                    <TableHead
                        ><span class="sr-only">Műveletek</span></TableHead
                    >
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow v-for="run in props.runs.data" :key="run.id">
                    <TableCell class="text-muted-foreground">
                        {{ run.id }}
                    </TableCell>
                    <TableCell>
                        <Badge :variant="statusVariant(run.status)">
                            {{ statusLabel(run.status) }}
                        </Badge>
                    </TableCell>
                    <TableCell>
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
                    </TableCell>
                    <TableCell>
                        {{ run.project?.name ?? '—' }}
                    </TableCell>
                    <TableCell class="max-w-xs">
                        <a
                            v-if="taskUrl(run)"
                            :href="taskUrl(run) ?? undefined"
                            target="_blank"
                            rel="noopener"
                            class="flex items-center gap-1 hover:underline"
                            :title="run.task?.title"
                        >
                            <span class="truncate">{{ run.task?.title }}</span>
                            <ExternalLink class="size-3 shrink-0" />
                        </a>
                        <span v-else class="text-muted-foreground">—</span>
                    </TableCell>
                    <TableCell
                        class="text-right whitespace-nowrap text-muted-foreground tabular-nums"
                    >
                        {{ formatCost(run.cost_usd) }}
                    </TableCell>
                    <TableCell class="whitespace-nowrap text-muted-foreground">
                        {{ formatDate(run.created_at) }}
                    </TableCell>
                    <TableCell class="text-right">
                        <Button
                            variant="ghost"
                            size="icon"
                            as-child
                            title="Részletek"
                        >
                            <Link :href="show(run.id).url">
                                <Info class="size-4" />
                                <span class="sr-only">Részletek</span>
                            </Link>
                        </Button>
                    </TableCell>
                </TableRow>
                <TableEmpty v-if="props.runs.data.length === 0" :colspan="8">
                    <template v-if="hasFilters">
                        Nincs a szűrésnek megfelelő prompt.
                    </template>
                    <template v-else> Még nincs egyetlen prompt sem. </template>
                </TableEmpty>
            </TableBody>
        </Table>

        <PaginationBar :paginator="props.runs" noun="prompt" />
    </div>
</template>
