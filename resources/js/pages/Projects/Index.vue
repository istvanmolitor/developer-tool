<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    Folder,
    FolderGit2,
    Layers,
    MessageSquare,
    Pencil,
    Plus,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import ListSearchInput from '@/components/ListSearchInput.vue';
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
import projectRoutes from '@/routes/projects';
import stackRoutes from '@/routes/stacks';
import ProjectStatusBadge from './ProjectStatusBadge.vue';
import type { ProvisionStatus } from './ProjectStatusBadge.vue';

type Project = {
    id: number;
    name: string;
    path: string;
    description: string | null;
    exists: boolean;
    is_git_repository: boolean;
    is_system: boolean;
    provision_status: ProvisionStatus;
    provision_error: string | null;
    last_modified_at: string | null;
    runs_count: number;
    last_run_at: string | null;
};

type SortKey =
    | 'name'
    | 'status'
    | 'runs_count'
    | 'last_run_at'
    | 'last_modified_at';

const props = defineProps<{
    projects: Project[];
    projects_path: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Projektek', href: projectRoutes.index().url }],
    },
});

const columns: { key: SortKey; label: string; numeric?: boolean }[] = [
    { key: 'name', label: 'Projekt' },
    { key: 'status', label: 'Állapot' },
    { key: 'runs_count', label: 'Futások', numeric: true },
    { key: 'last_run_at', label: 'Utolsó futás' },
    { key: 'last_modified_at', label: 'Mappa frissítve' },
];

const search = ref('');
const sort = ref<SortKey>('name');
const direction = ref<'asc' | 'desc'>('asc');

/**
 * Sort by a column; clicking the active column flips the direction.
 */
function toggleSort(key: SortKey): void {
    if (sort.value === key) {
        direction.value = direction.value === 'asc' ? 'desc' : 'asc';
    } else {
        sort.value = key;
        direction.value = 'asc';
    }
}

/**
 * Ascending status order puts the projects that need attention on top.
 */
function statusRank(project: Project): number {
    if (project.provision_status === 'failed') {
        return 0;
    }

    if (
        project.provision_status === 'pending' ||
        project.provision_status === 'provisioning'
    ) {
        return 1;
    }

    return project.exists ? 3 : 2;
}

function timestamp(value: string | null): number {
    return value ? Date.parse(value) : 0;
}

function compare(a: Project, b: Project, key: SortKey): number {
    switch (key) {
        case 'name':
            return a.name.localeCompare(b.name, 'hu');
        case 'status':
            return statusRank(a) - statusRank(b);
        case 'runs_count':
            return a.runs_count - b.runs_count;
        default:
            return timestamp(a[key]) - timestamp(b[key]);
    }
}

const visibleProjects = computed<Project[]>(() => {
    const term = search.value.trim().toLocaleLowerCase('hu');

    const matching =
        term === ''
            ? [...props.projects]
            : props.projects.filter((project) =>
                  [project.name, project.path, project.description ?? '']
                      .join(' ')
                      .toLocaleLowerCase('hu')
                      .includes(term),
              );

    const factor = direction.value === 'asc' ? 1 : -1;

    // Equal rows keep a stable, alphabetical order whatever the column is.
    return matching.sort(
        (a, b) =>
            compare(a, b, sort.value) * factor ||
            a.name.localeCompare(b.name, 'hu'),
    );
});

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : '—';
}
</script>

<template>
    <Head title="Projektek" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Projektek"
                :description="`A regisztrált projektjeid (import gyökér: ${projects_path})`"
            />
            <div class="flex items-center gap-2">
                <Button variant="outline" as-child>
                    <Link :href="stackRoutes.index().url">
                        <Layers class="size-4" />
                        Stackek
                    </Link>
                </Button>
                <Button as-child>
                    <Link :href="projectRoutes.create().url">
                        <Plus class="size-4" />
                        Új projekt
                    </Link>
                </Button>
            </div>
        </div>

        <div
            v-if="projects.length === 0"
            class="rounded-xl border border-dashed p-10 text-center"
        >
            <Folder class="mx-auto mb-3 size-8 text-muted-foreground" />
            <p class="font-medium">Még nincsenek projektek</p>
            <p class="mt-1 text-sm text-muted-foreground">
                Adj hozzá egyet az
                <Link
                    :href="projectRoutes.create().url"
                    class="font-medium underline"
                    >Új projekt</Link
                >
                gombbal, vagy importáld a(z)
                <code class="rounded bg-muted px-1 py-0.5">{{
                    projects_path
                }}</code>
                alatti könyvtárakat a
                <code class="rounded bg-muted px-1 py-0.5"
                    >php artisan projects:import</code
                >
                paranccsal.
            </p>
        </div>

        <template v-else>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <ListSearchInput
                    v-model="search"
                    placeholder="Keresés név vagy útvonal szerint…"
                />
                <p class="text-sm text-muted-foreground">
                    {{ visibleProjects.length }} / {{ projects.length }} projekt
                </p>
            </div>

            <Table>
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead
                            v-for="column in columns"
                            :key="column.key"
                            :class="column.numeric ? 'text-right' : undefined"
                        >
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-foreground focus-visible:outline-none"
                                :class="
                                    sort === column.key
                                        ? 'text-foreground'
                                        : 'text-muted-foreground'
                                "
                                @click="toggleSort(column.key)"
                            >
                                {{ column.label }}
                                <ArrowUp
                                    v-if="
                                        sort === column.key &&
                                        direction === 'asc'
                                    "
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                <ArrowDown
                                    v-else-if="sort === column.key"
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                <ArrowUpDown
                                    v-else
                                    class="size-3.5 opacity-50"
                                    aria-hidden="true"
                                />
                            </button>
                        </TableHead>
                        <TableHead class="text-right">
                            <span class="sr-only">Műveletek</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty
                        v-if="visibleProjects.length === 0"
                        :colspan="columns.length + 1"
                    >
                        Nincs a(z) „{{ search }}” keresésnek megfelelő projekt.
                    </TableEmpty>
                    <TableRow
                        v-for="project in visibleProjects"
                        :key="project.id"
                    >
                        <TableCell>
                            <div class="flex items-start gap-2">
                                <component
                                    :is="
                                        project.is_git_repository
                                            ? FolderGit2
                                            : Folder
                                    "
                                    class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                />
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <Link
                                            :href="
                                                projectRoutes.show(project.name)
                                                    .url
                                            "
                                            class="font-medium break-all underline-offset-4 hover:underline"
                                            >{{ project.name }}</Link
                                        >
                                        <Badge
                                            v-if="project.is_system"
                                            variant="secondary"
                                            >Rendszer</Badge
                                        >
                                    </div>
                                    <p
                                        class="truncate font-mono text-xs text-muted-foreground"
                                        :title="project.path"
                                    >
                                        {{ project.path }}
                                    </p>
                                </div>
                            </div>
                        </TableCell>
                        <TableCell>
                            <ProjectStatusBadge
                                :status="project.provision_status"
                                :error="project.provision_error"
                                :exists="project.exists"
                            />
                        </TableCell>
                        <TableCell class="text-right tabular-nums">
                            {{ project.runs_count }}
                        </TableCell>
                        <TableCell
                            class="whitespace-nowrap text-muted-foreground"
                        >
                            {{ formatDate(project.last_run_at) }}
                        </TableCell>
                        <TableCell
                            class="whitespace-nowrap text-muted-foreground"
                        >
                            {{ formatDate(project.last_modified_at) }}
                        </TableCell>
                        <TableCell>
                            <div class="flex items-center justify-end gap-1">
                                <Button variant="ghost" size="icon-sm" as-child>
                                    <Link
                                        :href="
                                            projectRoutes.prompts(project.name)
                                                .url
                                        "
                                        :title="`Chat a(z) ${project.name} projekten`"
                                        :aria-label="`Chat a(z) ${project.name} projekten`"
                                    >
                                        <MessageSquare class="size-4" />
                                    </Link>
                                </Button>
                                <Button variant="ghost" size="icon-sm" as-child>
                                    <Link
                                        :href="
                                            projectRoutes.edit(project.name).url
                                        "
                                        :title="`${project.name} szerkesztése`"
                                        :aria-label="`${project.name} szerkesztése`"
                                    >
                                        <Pencil class="size-4" />
                                    </Link>
                                </Button>
                            </div>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </template>
    </div>
</template>
