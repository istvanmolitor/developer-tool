<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Info } from '@lucide/vue';
import { computed } from 'vue';
import AgentAvatar from '@/components/AgentAvatar.vue';
import FilterSelect from '@/components/FilterSelect.vue';
import Heading from '@/components/Heading.vue';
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
import { show as promptRunShow } from '@/routes/prompt-runs';
import scheduledTasksRoutes from '@/routes/scheduled-tasks';

type Option = { value: string; label: string };

type ScheduledTaskRun = {
    id: number;
    created_at: string;
    scheduled_task: { id: number; name: string } | null;
    prompt_run: {
        id: number;
        status: string;
        project: { id: number; name: string } | null;
        agent: { id: number; name: string; avatar_url: string | null } | null;
    } | null;
};

type Filters = {
    scheduled_task: number | null;
    status: string | null;
    project: number | null;
    sort: string;
};

const STATUS_LABELS: Record<string, string> = {
    pending: 'Várakozik',
    running: 'Fut',
    completed: 'Kész',
    failed: 'Hibás',
};

const props = defineProps<{
    runs: Paginator & { data: ScheduledTaskRun[] };
    filters: Filters;
    scheduledTasks: { id: number; name: string }[];
    statuses: Option[];
    projects: { id: number; name: string }[];
    sorts: Option[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Elemzés', href: analysisIndex().url },
            {
                title: 'Ütemezett futások',
                href: '',
            },
        ],
    },
});

// A rendezés (sort) nem szűrő: mindig érvényes értéke van, ezért a
// „Szűrők törlése” gomb és az üres állapot nem veszi figyelembe.
const { filters } = useListFilters<Filters>({ ...props.filters });

const scheduledTaskOptions = props.scheduledTasks.map((task) => ({
    value: task.id,
    label: task.name,
}));

const projectOptions = props.projects.map((project) => ({
    value: project.id,
    label: project.name,
}));

const hasFilters = computed(
    () =>
        filters.scheduled_task !== null ||
        filters.status !== null ||
        filters.project !== null,
);

function clearFilters(): void {
    filters.scheduled_task = null;
    filters.status = null;
    filters.project = null;
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : '—';
}

function statusVariant(
    status: string,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'failed') return 'destructive';
    if (status === 'completed') return 'secondary';
    if (status === 'running') return 'default';
    return 'outline';
}

function statusLabel(status: string): string {
    return STATUS_LABELS[status] ?? status;
}
</script>

<template>
    <Head title="Ütemezett futások" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="Ütemezett futások"
            description="Minden ütemezett feladat lefutása: melyik feladat futott, melyik prompt futást hozta létre, és mikor."
        />

        <div class="flex flex-wrap items-center gap-2">
            <FilterSelect
                v-model="filters.scheduled_task"
                :options="scheduledTaskOptions"
                all-label="Minden feladat"
                label="Feladat"
            />
            <FilterSelect
                v-model="filters.status"
                :options="props.statuses"
                all-label="Minden státusz"
                label="Státusz"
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
                    <TableHead>Ütemezett feladat</TableHead>
                    <TableHead>Projekt</TableHead>
                    <TableHead>Agent</TableHead>
                    <TableHead>Prompt futás</TableHead>
                    <TableHead
                        ><span class="sr-only">Műveletek</span></TableHead
                    >
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableEmpty v-if="props.runs.data.length === 0" :colspan="6">
                    <template v-if="hasFilters">
                        Nincs a szűrésnek megfelelő futás.
                    </template>
                    <template v-else>
                        Még nincs egyetlen ütemezett futás sem.
                    </template>
                </TableEmpty>
                <TableRow v-for="run in props.runs.data" :key="run.id">
                    <TableCell class="whitespace-nowrap text-muted-foreground">
                        {{ formatDate(run.created_at) }}
                    </TableCell>
                    <TableCell class="font-medium">
                        <Link
                            v-if="run.scheduled_task"
                            :href="
                                scheduledTasksRoutes.edit(run.scheduled_task.id)
                                    .url
                            "
                            class="hover:underline"
                        >
                            {{ run.scheduled_task.name }}
                        </Link>
                        <span v-else class="text-muted-foreground">—</span>
                    </TableCell>
                    <TableCell>
                        {{ run.prompt_run?.project?.name ?? '—' }}
                    </TableCell>
                    <TableCell>
                        <span
                            v-if="run.prompt_run?.agent"
                            class="flex items-center gap-2 whitespace-nowrap"
                        >
                            <AgentAvatar
                                :name="run.prompt_run.agent.name"
                                :src="run.prompt_run.agent.avatar_url"
                                class="size-6 shrink-0"
                            />
                            {{ run.prompt_run.agent.name }}
                        </span>
                        <span v-else class="text-muted-foreground">—</span>
                    </TableCell>
                    <TableCell>
                        <Link
                            v-if="run.prompt_run"
                            :href="promptRunShow(run.prompt_run.id).url"
                            class="inline-flex"
                        >
                            <Badge
                                :variant="statusVariant(run.prompt_run.status)"
                            >
                                {{ statusLabel(run.prompt_run.status) }}
                            </Badge>
                        </Link>
                        <span v-else class="text-muted-foreground">—</span>
                    </TableCell>
                    <TableCell class="text-right">
                        <Button
                            v-if="run.prompt_run"
                            variant="ghost"
                            size="icon"
                            as-child
                            title="A futtatás részletei"
                        >
                            <Link :href="promptRunShow(run.prompt_run.id).url">
                                <Info class="size-4" />
                                <span class="sr-only"
                                    >A futtatás részletei</span
                                >
                            </Link>
                        </Button>
                        <span v-else class="text-muted-foreground">—</span>
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>

        <PaginationBar :paginator="props.runs" noun="futás" />
    </div>
</template>
