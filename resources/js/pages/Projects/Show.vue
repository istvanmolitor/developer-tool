<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3";
import { useClipboard } from "@vueuse/core";
import {
    BookText,
    Check,
    Container,
    Copy,
    ExternalLink,
    FolderGit2,
    History,
    ListTodo,
    Loader2,
    Lock,
    MessageSquare,
    Paperclip,
    Pencil,
    Play,
    Square,
    Trash2,
    TriangleAlert,
} from "@lucide/vue";
import type { Component } from "vue";
import { computed, onMounted, onUnmounted } from "vue";
import Heading from "@/components/Heading.vue";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { useConfirm } from "@/composables/useConfirm";
import projects from "@/routes/projects";
import ProjectNav from "./ProjectNav.vue";
import ProjectStatusBadge from "./ProjectStatusBadge.vue";
import type { ProvisionStatus } from "./ProjectStatusBadge.vue";

type ContainerStatus =
    "stopped" | "starting" | "running" | "stopping" | "error";

type AppRunStatus = ContainerStatus;

type Project = {
    id: number;
    name: string;
    path: string;
    git_url: string | null;
    legacy_git_url: string | null;
    description: string | null;
    exists: boolean;
    is_git_repository: boolean;
    provision_status: ProvisionStatus;
    provision_error: string | null;
    is_system: boolean;
    container_status: ContainerStatus;
    container_status_checked_at: string | null;
    app_port: number | null;
    app_run_status: AppRunStatus;
    app_run_status_checked_at: string | null;
    last_modified_at: string | null;
    tasks_count: number;
    documents_count: number;
    attachments_count: number;
    runs_count: number;
};

const props = defineProps<{
    project: Project;
    last_run_at: string | null;
    sandbox_enabled: boolean;
    claude_container: string;
    claude_container_command: string;
    run_enabled: boolean;
    app_runnable: boolean;
    app_url: string | null;
}>();

// Copy the "enter the container" docker command to the clipboard, with a short
// "copied" confirmation on the button.
const { copy, copied } = useClipboard({ copiedDuring: 1500 });

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Projektek", href: projects.index().url }],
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
        label: "Feladat",
        value: props.project.tasks_count,
        href: projects.tasks.index(props.project.name).url,
        icon: ListTodo,
    },
    {
        label: "Dokumentum",
        value: props.project.documents_count,
        href: projects.documents.index(props.project.name).url,
        icon: BookText,
    },
    {
        label: "Csatolmány",
        value: props.project.attachments_count,
        href: projects.attachments.index(props.project.name).url,
        icon: Paperclip,
    },
    {
        label: "Futtatás",
        value: props.project.runs_count,
        href: projects.prompts(props.project.name).url,
        icon: MessageSquare,
    },
]);

async function destroy(): Promise<void> {
    const confirmed = await confirm({
        title: "Eltávolítod a projektet?",
        description: `A(z) „${props.project.name}” projekt lekerül a listáról. A lemezen lévő fájlok megmaradnak.`,
        confirmLabel: "Eltávolítás",
    });

    if (!confirmed) {
        return;
    }

    router.delete(projects.destroy(props.project.name).url);
}

const containerLabels: Record<ContainerStatus, string> = {
    stopped: "Konténer: leállítva",
    starting: "Konténer: indul",
    running: "Konténer: fut",
    stopping: "Konténer: leáll",
    error: "Konténer: hiba",
};

const isContainerRunning = computed(
    () => props.project.container_status === "running",
);
const isContainerTransitioning = computed(
    () =>
        props.project.container_status === "starting" ||
        props.project.container_status === "stopping",
);
const containerBadgeVariant = computed(() => {
    if (props.project.container_status === "error") return "destructive";
    if (props.project.container_status === "running") return "default";
    return "outline";
});

function startSandbox(): void {
    router.post(
        projects.sandbox.start(props.project.name).url,
        {},
        { preserveScroll: true },
    );
}

function stopSandbox(): void {
    router.post(
        projects.sandbox.stop(props.project.name).url,
        {},
        { preserveScroll: true },
    );
}

// The project's runnable application (its own app, started via the DevOps
// agent's run.sh) — distinct from the sandbox container claude runs in.
const appLabels: Record<AppRunStatus, string> = {
    stopped: "App: leállítva",
    starting: "App: indul",
    running: "App: fut",
    stopping: "App: leáll",
    error: "App: hiba",
};

const isAppRunning = computed(() => props.project.app_run_status === "running");
const isAppTransitioning = computed(
    () =>
        props.project.app_run_status === "starting" ||
        props.project.app_run_status === "stopping",
);
const appBadgeVariant = computed(() => {
    if (props.project.app_run_status === "error") return "destructive";
    if (props.project.app_run_status === "running") return "default";
    return "outline";
});

function startApp(): void {
    router.post(
        projects.app.start(props.project.name).url,
        {},
        { preserveScroll: true },
    );
}

function stopApp(): void {
    router.post(
        projects.app.stop(props.project.name).url,
        {},
        { preserveScroll: true },
    );
}

// While the container is coming up or going down, refresh the project so the
// badge reflects what the queue job settled on, without a manual reload.
let poll: ReturnType<typeof setInterval> | null = null;
onMounted(() => {
    poll = setInterval(() => {
        const transitioning =
            (props.sandbox_enabled && isContainerTransitioning.value) ||
            (props.run_enabled && isAppTransitioning.value);
        if (transitioning) {
            router.reload({ only: ["project"] });
        }
    }, 2500);
});
onUnmounted(() => {
    if (poll !== null) {
        clearInterval(poll);
    }
});

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString("hu-HU") : "—";
}
</script>

<template>
    <Head :title="`${project.name} — Projektek`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex min-w-0 flex-col gap-2">
                <Heading :title="project.name" />
                <div class="flex flex-wrap items-center gap-2">
                    <Badge v-if="project.is_system" variant="secondary">
                        <Lock />
                        Rendszerprojekt
                    </Badge>
                    <Badge v-if="project.is_git_repository" variant="outline">
                        <FolderGit2 />
                        Git
                    </Badge>
                    <Badge v-if="project.legacy_git_url" variant="secondary">
                        <History />
                        Legacy modernizáció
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
                        <div v-if="project.legacy_git_url">
                            <dt
                                class="text-xs font-medium text-muted-foreground"
                            >
                                Legacy forrás (<code class="font-mono"
                                    >legacy/</code
                                >)
                            </dt>
                            <dd class="mt-1">
                                <a
                                    :href="project.legacy_git_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="font-mono break-all text-primary underline-offset-4 hover:underline"
                                >
                                    {{ project.legacy_git_url }}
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
                        <div>
                            <dt
                                class="text-xs font-medium text-muted-foreground"
                            >
                                Leírás
                            </dt>
                            <dd class="mt-1 whitespace-pre-line">
                                <template v-if="project.description">{{
                                    project.description
                                }}</template>
                                <span v-else class="text-muted-foreground"
                                    >Ehhez a projekthez még nincs leírás.</span
                                >
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader
                    class="flex flex-row items-center justify-between gap-2 space-y-0"
                >
                    <CardTitle class="flex items-center gap-1.5 text-base">
                        <Container class="size-4" />
                        Claude konténer
                    </CardTitle>
                    <Badge
                        v-if="sandbox_enabled"
                        :variant="containerBadgeVariant"
                    >
                        <Loader2
                            v-if="isContainerTransitioning"
                            class="size-3 animate-spin"
                        />
                        {{ containerLabels[project.container_status] }}
                    </Badge>
                </CardHeader>
                <CardContent class="flex flex-col gap-3 text-sm">
                    <div>
                        <p class="text-xs text-muted-foreground">
                            Ebben a konténerben fut a claude ennél a projektnél.
                        </p>
                        <p class="mt-1 font-mono break-all">
                            {{ claude_container }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">Belépés:</p>
                        <div
                            class="mt-1 flex items-center gap-2 rounded-md border bg-muted/50 p-2"
                        >
                            <code
                                class="min-w-0 flex-1 font-mono text-xs break-all"
                                >{{ claude_container_command }}</code
                            >
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="shrink-0"
                                :title="
                                    copied ? 'Vágólapra másolva' : 'Másolás'
                                "
                                @click="copy(claude_container_command)"
                            >
                                <Check
                                    v-if="copied"
                                    class="size-4 text-emerald-600"
                                />
                                <Copy v-else class="size-4" />
                                <span class="sr-only">Parancs másolása</span>
                            </Button>
                        </div>
                    </div>
                    <div v-if="sandbox_enabled" class="flex items-center gap-2">
                        <Button
                            v-if="!isContainerRunning"
                            variant="outline"
                            size="sm"
                            :disabled="isContainerTransitioning"
                            @click="startSandbox"
                        >
                            <Play class="size-4" />
                            Indítás
                        </Button>
                        <Button
                            v-else
                            variant="outline"
                            size="sm"
                            @click="stopSandbox"
                        >
                            <Square class="size-4" />
                            Leállítás
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <Card v-if="run_enabled && !project.is_system">
                <CardHeader
                    class="flex flex-row items-center justify-between gap-2 space-y-0"
                >
                    <CardTitle class="flex items-center gap-1.5 text-base">
                        <Play class="size-4" />
                        Projekt applikáció
                    </CardTitle>
                    <Badge
                        v-if="project.app_port !== null"
                        :variant="appBadgeVariant"
                    >
                        <Loader2
                            v-if="isAppTransitioning"
                            class="size-3 animate-spin"
                        />
                        {{ appLabels[project.app_run_status] }}
                    </Badge>
                </CardHeader>
                <CardContent class="flex flex-col gap-3 text-sm">
                    <div v-if="project.app_port !== null">
                        <p class="text-xs text-muted-foreground">Port</p>
                        <p class="mt-1 font-mono">:{{ project.app_port }}</p>
                    </div>
                    <p v-else class="text-xs text-muted-foreground">
                        Ehhez a projekthez még nincs futtatható applikáció
                        beállítva.
                    </p>
                    <div
                        v-if="app_runnable"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <Button
                            v-if="!isAppRunning"
                            variant="default"
                            size="sm"
                            :disabled="isAppTransitioning"
                            @click="startApp"
                        >
                            <Play class="size-4" />
                            Indítás
                        </Button>
                        <Button
                            v-else
                            variant="outline"
                            size="sm"
                            @click="stopApp"
                        >
                            <Square class="size-4" />
                            Leállítás
                        </Button>
                        <Button
                            v-if="isAppRunning && app_url"
                            variant="outline"
                            size="sm"
                            as-child
                        >
                            <a
                                :href="app_url ?? '#'"
                                target="_blank"
                                rel="noopener"
                            >
                                <ExternalLink class="size-4" />
                                Megnyitás
                            </a>
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
