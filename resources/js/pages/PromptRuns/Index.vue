<script setup lang="ts">
import { Head, router, useHttp, usePoll } from '@inertiajs/vue3';
import { ExternalLink, Info, Loader2, Trash2 } from '@lucide/vue';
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
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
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
import projects from '@/routes/projects';
import { index as analysisIndex } from '@/routes/analysis';
import { clear, index, show } from '@/routes/prompt-runs';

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

/** Egy MCP tool-hívás, amit a futtatás végzett. */
type McpCall = {
    id: number;
    server: string;
    tool: string;
    status: string;
    duration_ms: number | null;
    created_at: string | null;
};

/** A futtatás kimenete és MCP hívásai, külön kérve a részletek modalhoz. */
type RunAnswer = {
    id: number;
    output: string | null;
    error_output: string | null;
    mcp_calls: McpCall[];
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
    pending_count: number;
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

const selected = ref<PromptRun | null>(null);

// A válasz (kimenet) nem utazik a listával — megabájtos is lehet —, ezért a
// modal nyitásakor kérjük le a futtatás saját végpontjáról.
const answer = ref<RunAnswer | null>(null);
const answerLoading = ref(false);
const answerError = ref<string | null>(null);

const answerHttp = useHttp<Record<string, never>, RunAnswer>({});

const emptyAnswerLabel = computed(() => {
    if (selected.value?.status === 'pending') return 'Még nem futott le.';
    if (selected.value?.status === 'running') return 'Dolgozik…';

    return 'Nincs kimenet.';
});

async function openDetails(run: PromptRun): Promise<void> {
    selected.value = run;
    answer.value = null;
    answerError.value = null;
    answerLoading.value = true;

    try {
        answer.value = await answerHttp.get(show(run.id).url);
    } catch {
        answerError.value = 'A válasz betöltése nem sikerült.';
    } finally {
        answerLoading.value = false;
    }
}

function closeDetails(): void {
    answerHttp.cancel();
    selected.value = null;
}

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

function clearPending(): void {
    router.delete(clear().url, { preserveScroll: true });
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

// A futás hossza másodpercben, ha már elindult és be is fejeződött.
function formatDuration(run: PromptRun): string {
    if (run.started_at === null || run.finished_at === null) {
        return '—';
    }

    const seconds = Math.round(
        (new Date(run.finished_at).getTime() -
            new Date(run.started_at).getTime()) /
            1000,
    );

    return seconds < 60
        ? `${seconds} mp`
        : `${Math.floor(seconds / 60)} p ${seconds % 60} mp`;
}

// Egy MCP tool-hívás hossza ezredmásodpercben.
function formatMs(value: number | null): string {
    if (value === null) return '—';
    if (value < 1000) return `${value} ms`;

    return `${(value / 1000).toFixed(2)} s`;
}

function mcpStatusVariant(value: string): 'done' | 'destructive' | 'outline' {
    if (value === 'ok') return 'done';
    if (value === 'error') return 'destructive';
    return 'outline';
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

            <Dialog>
                <DialogTrigger as-child>
                    <Button
                        variant="destructive"
                        size="sm"
                        class="sm:ml-auto"
                        :disabled="props.pending_count === 0"
                    >
                        <Trash2 class="size-4" />
                        Sor kiürítése ({{ props.pending_count }})
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Biztosan kiüríted a sort?</DialogTitle>
                        <DialogDescription>
                            Minden sorban álló, még le nem futott prompt
                            véglegesen törlődik. Ez nem vonható vissza.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button variant="secondary">Mégse</Button>
                        </DialogClose>
                        <DialogClose as-child>
                            <Button variant="destructive" @click="clearPending">
                                Sor kiürítése
                            </Button>
                        </DialogClose>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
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
                            title="Részletek"
                            @click="openDetails(run)"
                        >
                            <Info class="size-4" />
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

    <Dialog
        :open="selected !== null"
        @update:open="(open) => !open && closeDetails()"
    >
        <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-4xl">
            <DialogHeader>
                <DialogTitle>Prompt futtatás #{{ selected?.id }}</DialogTitle>
                <DialogDescription>
                    {{ selected?.agent?.name ?? 'nincs agent' }} ·
                    {{ selected?.project?.name ?? '—' }} ·
                    {{ formatDate(selected?.created_at ?? null) }}
                </DialogDescription>
            </DialogHeader>
            <dl
                v-if="selected"
                class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm sm:grid-cols-4"
            >
                <div class="flex flex-col gap-0.5">
                    <dt class="text-xs text-muted-foreground">Státusz</dt>
                    <dd>
                        <Badge :variant="statusVariant(selected.status)">
                            {{ statusLabel(selected.status) }}
                        </Badge>
                    </dd>
                </div>
                <div class="flex flex-col gap-0.5">
                    <dt class="text-xs text-muted-foreground">Futásidő</dt>
                    <dd class="tabular-nums">{{ formatDuration(selected) }}</dd>
                </div>
                <div class="flex flex-col gap-0.5">
                    <dt class="text-xs text-muted-foreground">Költség</dt>
                    <dd class="tabular-nums">
                        {{ formatCost(selected.cost_usd) }}
                    </dd>
                </div>
                <div class="flex flex-col gap-0.5">
                    <dt class="text-xs text-muted-foreground">Kilépési kód</dt>
                    <dd class="tabular-nums">
                        {{ selected.exit_code ?? '—' }}
                    </dd>
                </div>
            </dl>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <h3 class="text-xs font-medium text-muted-foreground">
                        Prompt
                    </h3>
                    <pre
                        class="max-h-96 overflow-auto rounded-md bg-muted p-3 text-xs break-words whitespace-pre-wrap"
                        >{{ selected?.prompt }}</pre>
                </div>
                <div class="flex min-w-0 flex-col gap-1.5">
                    <h3 class="text-xs font-medium text-muted-foreground">
                        Válasz
                    </h3>
                    <p
                        v-if="answerLoading"
                        class="flex items-center gap-2 rounded-md bg-muted p-3 text-xs text-muted-foreground"
                    >
                        <Loader2 class="size-4 animate-spin" />
                        Válasz betöltése…
                    </p>
                    <p
                        v-else-if="answerError"
                        class="rounded-md bg-destructive/10 p-3 text-xs text-destructive"
                    >
                        {{ answerError }}
                    </p>
                    <template v-else>
                        <pre
                            v-if="answer?.output"
                            class="max-h-96 overflow-auto rounded-md bg-muted p-3 text-xs break-words whitespace-pre-wrap"
                            >{{ answer.output }}</pre>
                        <pre
                            v-if="answer?.error_output"
                            class="max-h-60 overflow-auto rounded-md bg-destructive/10 p-3 text-xs break-words whitespace-pre-wrap text-destructive"
                            >{{ answer.error_output }}</pre>
                        <p
                            v-if="!answer?.output && !answer?.error_output"
                            class="rounded-md bg-muted p-3 text-xs text-muted-foreground italic"
                        >
                            {{ emptyAnswerLabel }}
                        </p>
                    </template>
                </div>
            </div>

            <div v-if="answer?.mcp_calls?.length" class="flex flex-col gap-1.5">
                <h3 class="text-xs font-medium text-muted-foreground">
                    MCP hívások ({{ answer.mcp_calls.length }})
                </h3>
                <div class="overflow-x-auto rounded-md border">
                    <Table>
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <TableHead>Szerver</TableHead>
                                <TableHead>Tool</TableHead>
                                <TableHead>Státusz</TableHead>
                                <TableHead class="text-right">Idő</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="call in answer.mcp_calls"
                                :key="call.id"
                            >
                                <TableCell>
                                    <Badge variant="outline">
                                        {{ call.server }}
                                    </Badge>
                                </TableCell>
                                <TableCell class="font-medium whitespace-nowrap">
                                    {{ call.tool }}
                                </TableCell>
                                <TableCell>
                                    <Badge
                                        :variant="mcpStatusVariant(call.status)"
                                    >
                                        {{
                                            call.status === 'ok'
                                                ? 'Sikeres'
                                                : 'Hibás'
                                        }}
                                    </Badge>
                                </TableCell>
                                <TableCell
                                    class="text-right whitespace-nowrap text-muted-foreground tabular-nums"
                                >
                                    {{ formatMs(call.duration_ms) }}
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </div>
        </DialogContent>
    </Dialog>
</template>
