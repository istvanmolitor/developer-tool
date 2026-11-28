<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    BookText,
    FolderGit2,
    ListTodo,
    MessageSquare,
    Paperclip,
    Pencil,
    Trash2,
    TriangleAlert,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { useConfirm } from '@/composables/useConfirm';
import projects from '@/routes/projects';
import ProjectNav from './ProjectNav.vue';
import ProjectStatusBadge from './ProjectStatusBadge.vue';
import type { ProvisionStatus } from './ProjectStatusBadge.vue';

type Project = {
    id: number;
    name: string;
    path: string;
    git_url: string | null;
    description: string | null;
    exists: boolean;
    is_git_repository: boolean;
    is_system: boolean;
    provision_status: ProvisionStatus;
    provision_error: string | null;
    last_modified_at: string | null;
    tasks_count: number;
    documents_count: number;
    attachments_count: number;
    runs_count: number;
};

const props = defineProps<{
    project: Project;
    last_run_at: string | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Projektek', href: projects.index().url }],
    },
});

const { confirm } = useConfirm();

/**
 * The project's content in numbers; each tile opens the matching tab.
 */
const stats = computed<
    { label: string; value: number; href: string; icon: Component }[]
>(() => [
    {
        label: 'Feladat',
        value: props.project.tasks_count,
        href: projects.tasks.index(props.project.name).url,
        icon: ListTodo,
    },
    {
        label: 'Dokumentum',
        value: props.project.documents_count,
        href: projects.documents.index(props.project.name).url,
        icon: BookText,
    },
    {
        label: 'Csatolmány',
        value: props.project.attachments_count,
        href: projects.attachments.index(props.project.name).url,
        icon: Paperclip,
    },
    {
        label: 'Futtatás',
        value: props.project.runs_count,
        href: projects.prompts(props.project.name).url,
        icon: MessageSquare,
    },
]);

async function destroy(): Promise<void> {
    const confirmed = await confirm({
        title: 'Eltávolítod a projektet?',
        description: `A(z) „${props.project.name}” projekt lekerül a listáról. A lemezen lévő fájlok megmaradnak.`,
        confirmLabel: 'Eltávolítás',
    });

    if (!confirmed) {
        return;
    }

    router.delete(projects.destroy(props.project.name).url);
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : '—';
}
</script>

<template>
    <Head :title="`${project.name} — Projektek`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex min-w-0 flex-col gap-2">
                <Heading :title="project.name" />
                <div class="flex flex-wrap items-center gap-2">
                    <Badge v-if="project.is_system" variant="outline"
                        >Rendszerprojekt</Badge
                    >
                    <Badge v-if="project.is_git_repository" variant="outline">
                        <FolderGit2 />
                        Git
                    </Badge>
                    <ProjectStatusBadge
                        :status="project.provision_status"
                        :error="project.provision_error"
                        :exists="project.exists"
                        show-healthy
                    />
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-1">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="projects.edit(project.name).url">
                        <Pencil class="size-4" />
                        Szerkesztés
                    </Link>
                </Button>
                <Button
                    v-if="!project.is_system"
                    variant="ghost"
                    size="sm"
                    class="text-destructive hover:text-destructive"
                    @click="destroy"
                >
                    <Trash2 class="size-4" />
                    Törlés
                </Button>
            </div>
        </div>

        <ProjectNav :name="project.name" />

        <div
            v-if="!project.exists"
            class="flex items-center gap-2 rounded-lg border border-destructive/50 bg-destructive/10 px-3 py-2 text-sm text-destructive"
        >
            <TriangleAlert class="size-4 shrink-0" />
            A(z) <code class="font-mono">{{ project.path }}</code> könyvtár nem
            létezik — a promptok hibára futnak, amíg létre nem jön.
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Link
                v-for="stat in stats"
                :key="stat.label"
                :href="stat.href"
                class="flex items-center gap-3 rounded-xl border bg-card p-4 transition-colors hover:border-primary/50"
            >
                <component
                    :is="stat.icon"
                    class="size-5 shrink-0 text-muted-foreground"
                />
                <div class="min-w-0">
                    <p class="text-2xl leading-none font-semibold tabular-nums">
                        {{ stat.value }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ stat.label }}
                    </p>
                </div>
            </Link>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <Card class="lg:col-span-2">
                <CardHeader>
                    <CardTitle class="text-base">Leírás</CardTitle>
                </CardHeader>
                <CardContent class="text-sm whitespace-pre-line">
                    <template v-if="project.description">{{
                        project.description
                    }}</template>
                    <span v-else class="text-muted-foreground"
                        >Ehhez a projekthez még nincs leírás.</span
                    >
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-base">Adatok</CardTitle>
                </CardHeader>
                <CardContent>
                    <dl class="grid gap-4 text-sm">
                        <div>
                            <dt
                                class="text-xs font-medium text-muted-foreground"
                            >
                                Útvonal
                            </dt>
                            <dd class="mt-1 font-mono break-all">
                                {{ project.path }}
                            </dd>
                        </div>
                        <div v-if="project.git_url">
                            <dt
                                class="text-xs font-medium text-muted-foreground"
                            >
                                Git link
                            </dt>
                            <dd class="mt-1">
                                <a
                                    :href="project.git_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="font-mono break-all text-primary underline-offset-4 hover:underline"
                                >
                                    {{ project.git_url }}
                                </a>
                            </dd>
                        </div>
                        <div>
                            <dt
                                class="text-xs font-medium text-muted-foreground"
                            >
                                Mappa frissítve
                            </dt>
                            <dd class="mt-1">
                                {{ formatDate(project.last_modified_at) }}
                            </dd>
                        </div>
                        <div>
                            <dt
                                class="text-xs font-medium text-muted-foreground"
                            >
                                Utolsó futtatás
                            </dt>
                            <dd class="mt-1">{{ formatDate(last_run_at) }}</dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
