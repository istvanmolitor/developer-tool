<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import QuestionnaireFillForm from '@/components/QuestionnaireFillForm.vue';
import { Button } from '@/components/ui/button';
import questionnaires from '@/routes/questionnaires';

type Question = {
    id: number;
    label: string;
    type: string;
    options: string[] | null;
    required: boolean;
    answer: string | null;
};

type Questionnaire = {
    id: number;
    title: string;
    description: string | null;
    questions: Question[];
};

const props = defineProps<{
    questionnaire: Questionnaire;
    editable: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Kérdőívek', href: questionnaires.index().url }],
    },
});
</script>

<template>
    <Head :title="questionnaire.title" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="questionnaire.title"
                :description="questionnaire.description ?? undefined"
            />
            <Button variant="outline" as-child>
                <Link :href="questionnaires.show(questionnaire.id).url">
                    <ArrowLeft class="size-4" />
                    Vissza az áttekintéshez
                </Link>
            </Button>
        </div>

        <div class="max-w-2xl">
            <QuestionnaireFillForm
                :questionnaire="questionnaire"
                :editable="editable"
                :save-url="questionnaires.fill.save(props.questionnaire.id).url"
                :submit-url="questionnaires.fill.submit(props.questionnaire.id).url"
            />
        </div>
    </div>
</template>
