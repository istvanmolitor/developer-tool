<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Bot, Check, FolderGit2, ListTodo, Mail, MessagesSquare, PencilLine, Send } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { useConfirm } from '@/composables/useConfirm';
import { Badge, type BadgeVariants } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import agentContexts from '@/routes/agent-contexts';
import promptRuns from '@/routes/prompt-runs';
import questionnaires from '@/routes/questionnaires';
import tasks from '@/routes/projects/tasks';

type Question = {
    id: number;
    label: string;
    type_label: string;
    required: boolean;
    answer: string | null;
};

type Questionnaire = {
    id: number;
    title: string;
    description: string | null;
    project: string | null;
    recipient_email: string;
    recipient_name: string | null;
    requires_login: boolean;
    status: string;
    status_label: string;
    prompt_run_id: number | null;
    sending_agent: string | null;
    approved_by: string | null;
    answered_at: string | null;
    approved_at: string | null;
    context_id: number | null;
    task_id: number | null;
    task_title: string | null;
    questions: Question[];
};

const props = defineProps<{
    questionnaire: Questionnaire;
    canApprove: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Kérdőívek', href: questionnaires.index().url }],
    },
});

const form = useForm({});
const { confirm } = useConfirm();

function approve(): void {
    form.post(questionnaires.approve(props.questionnaire.id).url, {
        preserveScroll: true,
    });
}

async function resend(): Promise<void> {
    const confirmed = await confirm({
        title: 'Újraküldöd a kérdőív linkjét?',
        description: `A kitöltő link újra kimegy a(z) ${props.questionnaire.recipient_email} címre.`,
        confirmLabel: 'Küldés',
        confirmVariant: 'default',
    });

    if (!confirmed) {
        return;
    }

    router.post(
        questionnaires.resend(props.questionnaire.id).url,
        {},
        { preserveScroll: true },
    );
}

function statusVariant(status: string): BadgeVariants['variant'] {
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
</script>

<template>
    <Head :title="questionnaire.title" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading :title="questionnaire.title" :description="questionnaire.description ?? undefined" />
            <Badge :variant="statusVariant(questionnaire.status)">
                {{ questionnaire.status_label }}
            </Badge>
        </div>

        <Card class="max-w-3xl">
            <CardContent class="grid gap-2 text-sm sm:grid-cols-2">
                <div class="flex items-center gap-2">
                    <Mail class="size-4 text-muted-foreground" />
                    <span>
                        {{ questionnaire.recipient_email }}
                        <template v-if="questionnaire.recipient_name">
                            ({{ questionnaire.recipient_name }})
                        </template>
                        <span class="text-muted-foreground">
                            — {{ questionnaire.requires_login ? 'belső felhasználó' : 'külső címzett' }}
                        </span>
                    </span>
                </div>
                <div v-if="questionnaire.project" class="flex items-center gap-2">
                    <FolderGit2 class="size-4 text-muted-foreground" />
                    <span>{{ questionnaire.project }}</span>
                </div>
                <div v-if="questionnaire.task_id" class="flex items-center gap-2">
                    <ListTodo class="size-4 text-muted-foreground" />
                    <span>
                        Feladat:
                        <Link
                            v-if="questionnaire.project"
                            :href="tasks.show({ project: questionnaire.project, task: questionnaire.task_id }).url"
                            class="underline underline-offset-4"
                        >
                            #{{ questionnaire.task_id }}{{ questionnaire.task_title ? ` – ${questionnaire.task_title}` : '' }}
                        </Link>
                        <template v-else>
                            #{{ questionnaire.task_id }}{{ questionnaire.task_title ? ` – ${questionnaire.task_title}` : '' }}
                        </template>
                    </span>
                </div>
                <div v-if="questionnaire.sending_agent" class="flex items-center gap-2">
                    <Bot class="size-4 text-muted-foreground" />
                    <span>Küldő agent: {{ questionnaire.sending_agent }}</span>
                </div>
                <div v-if="questionnaire.context_id" class="flex items-center gap-2">
                    <MessagesSquare class="size-4 text-muted-foreground" />
                    <span>
                        Beszélgetés:
                        <Link
                            :href="agentContexts.show(questionnaire.context_id).url"
                            class="underline underline-offset-4"
                        >
                            kontextus #{{ questionnaire.context_id }}
                        </Link>
                    </span>
                </div>
                <div v-if="questionnaire.approved_by" class="flex items-center gap-2">
                    <Check class="size-4 text-muted-foreground" />
                    <span>Jóváhagyta: {{ questionnaire.approved_by }}</span>
                </div>
            </CardContent>
        </Card>

        <Card class="max-w-3xl">
            <CardHeader>
                <CardTitle>Kérdések és válaszok</CardTitle>
            </CardHeader>
            <CardContent class="flex flex-col gap-5">
                <div
                    v-for="question in questionnaire.questions"
                    :key="question.id"
                    class="flex flex-col gap-1 rounded-lg border p-3"
                    :class="
                        question.answer
                            ? 'border-green-500 bg-green-500/5 dark:border-green-500'
                            : 'border-border'
                    "
                >
                    <div class="flex items-center gap-2">
                        <Check
                            v-if="question.answer"
                            class="size-4 shrink-0 text-green-600 dark:text-green-500"
                            aria-label="Kitöltve"
                        />
                        <span class="font-medium">{{ question.label }}</span>
                        <Badge v-if="question.required" variant="outline">kötelező</Badge>
                        <span class="text-xs text-muted-foreground">{{ question.type_label }}</span>
                    </div>
                    <p
                        class="rounded-md border bg-muted/40 px-3 py-2 text-sm"
                        :class="{ 'text-muted-foreground italic': !question.answer }"
                    >
                        {{ question.answer ?? 'Nincs válasz' }}
                    </p>
                </div>
            </CardContent>
        </Card>

        <div class="flex max-w-3xl flex-wrap items-center gap-3">
            <Button
                v-if="questionnaire.status !== 'approved'"
                variant="outline"
                as-child
            >
                <Link :href="questionnaires.fill(questionnaire.id).url">
                    <PencilLine class="size-4" />
                    {{ questionnaire.status === 'answered' ? 'Válaszok szerkesztése' : 'Kitöltés' }}
                </Link>
            </Button>
            <Button v-if="canApprove" :disabled="form.processing" @click="approve">
                <Check class="size-4" />
                {{ form.processing ? 'Jóváhagyás…' : 'Jóváhagyás és átadás az agentnek' }}
            </Button>
            <Button
                v-if="questionnaire.status !== 'approved'"
                variant="outline"
                @click="resend"
            >
                <Send class="size-4" />
                Link újraküldése
            </Button>
            <p v-else-if="questionnaire.status === 'approved'" class="text-sm text-muted-foreground">
                Jóváhagyva.
                <Link
                    v-if="questionnaire.prompt_run_id"
                    :href="promptRuns.index({ query: { id: questionnaire.prompt_run_id } }).url"
                    class="underline underline-offset-4"
                >
                    Az elindított futás (#{{ questionnaire.prompt_run_id }})
                </Link>
            </p>
            <p v-else class="text-sm text-muted-foreground">
                A kérdőív még nincs kitöltve, ezért nem hagyható jóvá.
            </p>
        </div>
    </div>
</template>
