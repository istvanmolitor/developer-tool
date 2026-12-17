<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Pencil, Play, ScrollText, Zap } from '@lucide/vue';
import AgentAvatar from '@/components/AgentAvatar.vue';
import Heading from '@/components/Heading.vue';
import MarkdownMessage from '@/components/MarkdownMessage.vue';
import { Badge, type BadgeVariants } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogDescription,
    DialogHeader,
    DialogScrollContent,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import projects from '@/routes/projects';
import questionnaireRoutes from '@/routes/questionnaires';
import TaskChangeList from '../TaskChanges/TaskChangeList.vue';
import type { TaskChangeEntry } from '../TaskChanges/TaskChangeList.vue';
import TaskAttachments from './TaskAttachments.vue';
import type { TaskAttachment } from './TaskAttachments.vue';
import TaskComments from './TaskComments.vue';
import type { TaskComment } from './TaskComments.vue';
import TaskMessages from './TaskMessages.vue';
import type { TaskMessage } from './TaskMessages.vue';
import TaskLinks from './TaskLinks.vue';
import type { TaskLinks as TaskLinksData } from './TaskLinks.vue';

type Project = { id: number; name: string; path: string };

type Creator = {
    type: 'user' | 'agent' | null;
    name: string | null;
    avatar_url: string | null;
};

type Task = {
    id: number;
    title: string;
    type: string;
    description: string | null;
    status: string;
    auto_run: boolean;
    priority: string;
    due_date: string | null;
    created_at: string | null;
    updated_at: string | null;
    agent: { id: number; name: string; avatar_url: string | null } | null;
    sprint: { id: number; name: string; status: string } | null;
    creator: Creator;
};

type QuestionnaireRow = {
    id: number;
    title: string;
    status: string;
    status_label: string;
    recipient_email: string | null;
    questions_count: number;
};

const props = defineProps<{
    project: Project;
    task: Task;
    types: { value: string; label: string }[];
    history: TaskChangeEntry[];
    comments: TaskComment[];
    messages: TaskMessage[];
    attachments: TaskAttachment[];
    links: TaskLinksData;
    link_types: { value: string; label: string }[];
    questionnaires: QuestionnaireRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Projektek', href: projects.index().url }],
    },
});

const statusLabels: Record<string, string> = {
    draft: 'Piszkozat',
    todo: 'Teendő',
    in_progress: 'Folyamatban',
    done: 'Kész',
    closed: 'Lezárt',
};

const priorityLabels: Record<string, string> = {
    low: 'Alacsony',
    medium: 'Közepes',
    high: 'Magas',
};

function typeLabel(value: string): string {
    return props.types.find((o) => o.value === value)?.label ?? value;
}

function statusVariant(status: string): 'secondary' | 'default' | 'outline' {
    if (status === 'done' || status === 'closed') return 'secondary';
    if (status === 'in_progress') return 'default';
    return 'outline';
}

function priorityVariant(
    priority: string,
): 'destructive' | 'default' | 'outline' {
    if (priority === 'high') return 'destructive';
    if (priority === 'medium') return 'default';
    return 'outline';
}

function questionnaireStatusVariant(status: string): BadgeVariants['variant'] {
    switch (status) {
        case 'sent':
            return 'todo';
        case 'answered':
            return 'review';
        case 'approved':
            return 'done';
        default:
            return 'secondary';
    }
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleDateString('hu-HU') : '—';
}

function run(): void {
    if (!props.task.agent) return;

    router.post(
        projects.tasks.run({ project: props.project.name, task: props.task.id })
            .url,
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="`${task.title} — ${project.name}`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading :title="task.title" :description="project.name" />
            <div class="flex shrink-0 items-center gap-1">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="projects.tasks.index(project.name).url">
                        <ArrowLeft class="size-4" />
                        Vissza
                    </Link>
                </Button>
                <Button
                    v-if="task.status !== 'done' && task.status !== 'closed'"
                    size="sm"
                    :disabled="!task.agent"
                    :title="
                        task.agent
                            ? `Elindítás: ${task.agent.name} megkapja a feladatot`
                            : 'Rendelj hozzá egy agentet az elindításhoz'
                    "
                    @click="run"
                >
                    <Play class="size-4" />
                    Elindítás
                </Button>
                <Button size="sm" as-child>
                    <Link
                        :href="
                            projects.tasks.edit({
                                project: project.name,
                                task: task.id,
                            }).url
                        "
                    >
                        <Pencil class="size-4" />
                        Szerkesztés
                    </Link>
                </Button>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <!-- Bal oldal: a feladat és a kommentek -->
            <div class="flex flex-col gap-6 lg:col-span-2">
                <Card>
                    <CardHeader>
                        <CardTitle class="flex flex-wrap items-center gap-2">
                            <Badge :variant="statusVariant(task.status)">
                                {{ statusLabels[task.status] ?? task.status }}
                            </Badge>
                            <Badge
                                :variant="
                                    task.type === 'bug'
                                        ? 'destructive'
                                        : 'secondary'
                                "
                            >
                                {{ typeLabel(task.type) }}
                            </Badge>
                            <Badge :variant="priorityVariant(task.priority)">
                                {{
                                    priorityLabels[task.priority] ??
                                    task.priority
                                }}
                            </Badge>
                            <Badge
                                v-if="task.auto_run"
                                variant="outline"
                                class="gap-1"
                            >
                                <Zap class="size-3" />
                                Automatikus végrehajtás
                            </Badge>
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <MarkdownMessage
                            v-if="task.description"
                            class="text-foreground"
                            :content="task.description"
                        />
                        <p v-else class="text-sm text-muted-foreground">
                            Nincs leírás.
                        </p>
                    </CardContent>
                </Card>

                <section v-if="messages.length > 0" class="flex flex-col gap-3">
                    <h2 class="text-lg font-semibold">Átadó üzenetek</h2>
                    <TaskMessages :messages="messages" />
                </section>

                <section class="flex flex-col gap-3">
                    <h2 class="text-lg font-semibold">Hozzászólások</h2>
                    <TaskComments
                        :comments="comments"
                        :project-name="project.name"
                        :task-id="task.id"
                    />
                </section>
            </div>

            <!-- Jobb oldal: a többi -->
            <div class="flex flex-col gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-base">Részletek</CardTitle>
                    </CardHeader>
                    <CardContent class="flex flex-col gap-3 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-muted-foreground">Felelős</span>
                            <Badge
                                v-if="task.agent"
                                variant="secondary"
                                class="gap-1.5 py-0.5 pr-2 pl-0.5"
                            >
                                <AgentAvatar
                                    :name="task.agent.name"
                                    :src="task.agent.avatar_url"
                                    class="size-5 text-[0.625rem]"
                                />
                                {{ task.agent.name }}
                            </Badge>
                            <span v-else class="text-muted-foreground"
                                >Nincs</span
                            >
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-muted-foreground"
                                >Létrehozta</span
                            >
                            <Badge
                                v-if="task.creator.type"
                                variant="outline"
                                class="gap-1.5 py-0.5 pr-2 pl-0.5"
                            >
                                <AgentAvatar
                                    :name="task.creator.name ?? 'Ismeretlen'"
                                    :src="task.creator.avatar_url"
                                    class="size-5 text-[0.625rem]"
                                />
                                {{ task.creator.name ?? 'Ismeretlen' }}
                            </Badge>
                            <span v-else class="text-muted-foreground"
                                >Ismeretlen</span
                            >
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-muted-foreground">Határidő</span>
                            <span>{{ formatDate(task.due_date) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-muted-foreground">Sprint</span>
                            <Badge v-if="task.sprint" variant="outline">
                                {{ task.sprint.name }}
                            </Badge>
                            <span v-else class="text-muted-foreground">—</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-muted-foreground"
                                >Létrehozva</span
                            >
                            <span>{{ formatDate(task.created_at) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-muted-foreground">Frissítve</span>
                            <span>{{ formatDate(task.updated_at) }}</span>
                        </div>
                    </CardContent>
                </Card>

                <section class="flex flex-col gap-3">
                    <h2 class="text-lg font-semibold">Kapcsolatok</h2>
                    <TaskLinks
                        :links="links"
                        :link-types="link_types"
                        :project-name="project.name"
                        :task-id="task.id"
                    />
                </section>

                <section class="flex flex-col gap-3">
                    <h2 class="text-lg font-semibold">Csatolmányok</h2>
                    <TaskAttachments
                        :attachments="attachments"
                        :project-name="project.name"
                        :task-id="task.id"
                    />
                </section>

                <section
                    v-if="questionnaires.length > 0"
                    class="flex flex-col gap-3"
                >
                    <h2 class="text-lg font-semibold">Kérdőívek</h2>
                    <Link
                        v-for="questionnaire in questionnaires"
                        :key="questionnaire.id"
                        :href="questionnaireRoutes.show(questionnaire.id).url"
                        class="block"
                    >
                        <Card class="transition-colors hover:border-primary/50">
                            <CardContent class="flex flex-col gap-1 py-3">
                                <div class="flex items-center gap-2">
                                    <span
                                        class="truncate text-sm font-medium"
                                        >{{ questionnaire.title }}</span
                                    >
                                    <Badge
                                        :variant="
                                            questionnaireStatusVariant(
                                                questionnaire.status,
                                            )
                                        "
                                    >
                                        {{ questionnaire.status_label }}
                                    </Badge>
                                </div>
                                <p
                                    class="flex flex-wrap items-center gap-x-3 text-xs text-muted-foreground"
                                >
                                    <span
                                        v-if="questionnaire.recipient_email"
                                        >{{
                                            questionnaire.recipient_email
                                        }}</span
                                    >
                                    <span
                                        >{{
                                            questionnaire.questions_count
                                        }}
                                        kérdés</span
                                    >
                                </p>
                            </CardContent>
                        </Card>
                    </Link>
                </section>

                <Dialog>
                    <DialogTrigger as-child>
                        <Button variant="outline" class="w-full justify-start">
                            <ScrollText class="size-4" />
                            Változásnapló
                        </Button>
                    </DialogTrigger>
                    <DialogScrollContent class="sm:max-w-lg">
                        <DialogHeader>
                            <DialogTitle>Változásnapló</DialogTitle>
                            <DialogDescription>
                                A feladat státuszának, prioritásának, típusának,
                                felelősének és határidejének módosításai.
                            </DialogDescription>
                        </DialogHeader>
                        <TaskChangeList
                            v-if="history.length > 0"
                            :entries="history"
                            :project-name="project.name"
                        />
                        <p v-else class="text-sm text-muted-foreground">
                            Még nem változott a feladat státusza, prioritása,
                            típusa, felelőse vagy határideje.
                        </p>
                    </DialogScrollContent>
                </Dialog>
            </div>
        </div>
    </div>
</template>
