<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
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
import { index, show } from '@/routes/agent-contexts';

type Option = { value: string; label: string };

type AgentContext = {
    id: number;
    session_id: string | null;
    task_id: number | null;
    created_at: string;
    // The context's first prompt, pulled as a title alias by the query.
    title: string | null;
    prompt_runs_count: number;
    prompt_runs_max_created_at: string | null;
    project: { id: number; name: string } | null;
    agent: { id: number; name: string; avatar_url: string | null } | null;
    user: { id: number; name: string } | null;
    task: { id: number; title: string } | null;
};

type Filters = {
    q: string;
    project: number | null;
    agent: number | null;
    type: string | null;
    sort: string;
};

const props = defineProps<{
    contexts: Paginator & { data: AgentContext[] };
    filters: Filters;
    types: Option[];
    projects: { id: number; name: string }[];
    agents: { id: number; name: string }[];
    sorts: Option[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Kontextusok', href: index().url }],
    },
});

// Keep the list fresh while contexts gain runs.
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
        filters.project !== null ||
        filters.agent !== null ||
        filters.type !== null,
);

function clearFilters(): void {
    filters.q = '';
    filters.project = null;
    filters.agent = null;
    filters.type = null;
}

function openContext(context: AgentContext): void {
    router.visit(show(context.id).url);
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : '—';
}

function truncate(value: string | null, max = 80): string {
    if (!value) return '—';
    const squished = value.replace(/\s+/g, ' ').trim();

    return squished.length > max ? `${squished.slice(0, max)}…` : squished;
}
</script>

<template>
    <Head title="Kontextusok" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="Kontextusok"
            description="Minden claude beszélgetés: melyik projektben, melyik agentként és melyik felhasználóval fut, hány prompt futott benne és mikor volt utoljára aktív."
        />

        <div class="flex flex-wrap items-center gap-2">
            <ListSearchInput
                v-model="filters.q"
                placeholder="Keresés prompt, session…"
            />
            <FilterSelect
                v-model="filters.type"
                :options="props.types"
                all-label="Minden típus"
                label="Típus"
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
                    class="w-full sm:w-52"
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
                    <TableHead>Indult</TableHead>
                    <TableHead>Típus</TableHead>
                    <TableHead>Cím</TableHead>
                    <TableHead>Agent</TableHead>
                    <TableHead>Projekt</TableHead>
                    <TableHead>Felhasználó</TableHead>
                    <TableHead class="text-right">Futások</TableHead>
                    <TableHead>Utolsó aktivitás</TableHead>
                    <TableHead
                        ><span class="sr-only">Megnyitás</span></TableHead
                    >
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow
                    v-for="context in props.contexts.data"
                    :key="context.id"
                    class="cursor-pointer"
                    @click="openContext(context)"
                >
                    <TableCell class="whitespace-nowrap text-muted-foreground">
                        {{ formatDate(context.created_at) }}
                    </TableCell>
                    <TableCell>
                        <Badge v-if="context.task" variant="outline">
                            Feladat
                        </Badge>
                        <Badge v-else variant="secondary">Csevegés</Badge>
                    </TableCell>
                    <TableCell class="max-w-xs">
                        <span class="block truncate">
                            {{ truncate(context.task?.title ?? context.title) }}
                        </span>
                    </TableCell>
                    <TableCell>
                        <span
                            v-if="context.agent"
                            class="flex items-center gap-2 whitespace-nowrap"
                        >
                            <AgentAvatar
                                :name="context.agent.name"
                                :src="context.agent.avatar_url"
                                class="size-6 shrink-0"
                            />
                            {{ context.agent.name }}
                        </span>
                        <span v-else class="text-muted-foreground">
                            nincs agent
                        </span>
                    </TableCell>
                    <TableCell>
                        {{ context.project?.name ?? '—' }}
                    </TableCell>
                    <TableCell class="whitespace-nowrap">
                        {{ context.user?.name ?? '—' }}
                    </TableCell>
                    <TableCell
                        class="text-right text-muted-foreground tabular-nums"
                    >
                        {{ context.prompt_runs_count }}
                    </TableCell>
                    <TableCell class="whitespace-nowrap text-muted-foreground">
                        {{ formatDate(context.prompt_runs_max_created_at) }}
                    </TableCell>
                    <TableCell class="text-right">
                        <Link
                            :href="show(context.id).url"
                            class="inline-flex"
                            @click.stop
                        >
                            <Button
                                variant="ghost"
                                size="icon"
                                title="Kontextus megnyitása"
                            >
                                <ChevronRight class="size-4" />
                            </Button>
                        </Link>
                    </TableCell>
                </TableRow>
                <TableEmpty
                    v-if="props.contexts.data.length === 0"
                    :colspan="9"
                >
                    <template v-if="hasFilters">
                        Nincs a szűrésnek megfelelő kontextus.
                    </template>
                    <template v-else>
                        Még nincs egyetlen kontextus sem.
                    </template>
                </TableEmpty>
            </TableBody>
        </Table>

        <PaginationBar :paginator="props.contexts" noun="kontextus" />
    </div>
</template>
