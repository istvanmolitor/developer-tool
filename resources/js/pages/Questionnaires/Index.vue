<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ClipboardList, FolderGit2 } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Badge, type BadgeVariants } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import questionnaireRoutes from '@/routes/questionnaires';

type QuestionnaireRow = {
    id: number;
    title: string;
    project: string | null;
    recipient_email: string;
    status: string;
    status_label: string;
    questions_count: number;
    created_at: string | null;
};

defineProps<{
    questionnaires: QuestionnaireRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Kérdőívek', href: questionnaireRoutes.index().url }],
    },
});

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

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : '—';
}
</script>

<template>
    <Head title="Kérdőívek" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="Kérdőívek"
            description="Az agentek által kiküldött kérdőívek. A kitöltött válaszokat itt nézheted át és hagyhatod jóvá."
        />

        <div
            v-if="questionnaires.length === 0"
            class="rounded-xl border border-dashed p-10 text-center"
        >
            <ClipboardList class="mx-auto mb-3 size-8 text-muted-foreground" />
            <p class="font-medium">Még nincs kérdőív</p>
            <p class="mt-1 text-sm text-muted-foreground">
                A kérdőíveket az agentek hozzák létre a kérdőív MCP-n keresztül.
            </p>
        </div>

        <div v-else class="flex flex-col gap-3">
            <Link
                v-for="questionnaire in questionnaires"
                :key="questionnaire.id"
                :href="questionnaireRoutes.show(questionnaire.id).url"
                class="block"
            >
                <Card class="transition-colors hover:border-primary/50">
                    <CardContent
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="truncate font-medium">{{
                                    questionnaire.title
                                }}</span>
                                <Badge :variant="statusVariant(questionnaire.status)">
                                    {{ questionnaire.status_label }}
                                </Badge>
                            </div>
                            <p
                                class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground"
                            >
                                <span>{{ questionnaire.recipient_email }}</span>
                                <span
                                    v-if="questionnaire.project"
                                    class="inline-flex items-center gap-1"
                                >
                                    <FolderGit2 class="size-3.5" />
                                    {{ questionnaire.project }}
                                </span>
                                <span
                                    >{{ questionnaire.questions_count }} kérdés</span
                                >
                            </p>
                        </div>
                        <span class="shrink-0 text-xs text-muted-foreground">
                            {{ formatDate(questionnaire.created_at) }}
                        </span>
                    </CardContent>
                </Card>
            </Link>
        </div>
    </div>
</template>
