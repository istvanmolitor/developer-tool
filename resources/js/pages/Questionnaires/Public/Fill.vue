<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import QuestionnaireFillForm from '@/components/QuestionnaireFillForm.vue';
import questionnaireRoutes from '@/routes/questionnaire';

type Question = {
    id: number;
    label: string;
    type: string;
    options: string[] | null;
    required: boolean;
    answer: string | null;
};

type Questionnaire = {
    title: string;
    description: string | null;
    questions: Question[];
};

const props = defineProps<{
    token: string;
    questionnaire: Questionnaire;
    editable: boolean;
}>();
</script>

<template>
    <Head :title="questionnaire.title" />

    <div class="min-h-screen bg-background px-4 py-10 text-foreground">
        <div class="mx-auto flex max-w-2xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-semibold">{{ questionnaire.title }}</h1>
                <p
                    v-if="questionnaire.description"
                    class="mt-2 whitespace-pre-line text-muted-foreground"
                >
                    {{ questionnaire.description }}
                </p>
            </div>

            <QuestionnaireFillForm
                :questionnaire="questionnaire"
                :editable="editable"
                :save-url="questionnaireRoutes.save(props.token).url"
                :submit-url="questionnaireRoutes.submit(props.token).url"
            />
        </div>
    </div>
</template>
