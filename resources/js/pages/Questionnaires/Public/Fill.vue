<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Check, Save } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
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

const initialAnswers: Record<number, string> = {};
for (const question of props.questionnaire.questions) {
    initialAnswers[question.id] = question.answer ?? '';
}

const form = useForm<{ answers: Record<number, string> }>({
    answers: initialAnswers,
});

function error(question: Question): string | undefined {
    return form.errors[`answers.${question.id}` as keyof typeof form.errors];
}

function save(): void {
    form.patch(questionnaireRoutes.save(props.token).url, { preserveScroll: true });
}

function submit(): void {
    form.post(questionnaireRoutes.submit(props.token).url, { preserveScroll: true });
}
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

            <div
                v-if="!editable"
                class="rounded-xl border bg-card p-8 text-center"
            >
                <Check class="mx-auto mb-3 size-8 text-status-done" />
                <p class="font-medium">Köszönjük, a válaszokat beküldted.</p>
                <p class="mt-1 text-sm text-muted-foreground">
                    A kérdőív lezárult, további módosításra nincs lehetőség.
                </p>
            </div>

            <form v-else class="flex flex-col gap-5" @submit.prevent="submit">
                <Card
                    v-for="question in questionnaire.questions"
                    :key="question.id"
                >
                    <CardHeader>
                        <CardTitle class="text-base font-medium">
                            {{ question.label }}
                            <span
                                v-if="question.required"
                                class="text-destructive"
                                aria-hidden="true"
                                >*</span
                            >
                        </CardTitle>
                    </CardHeader>
                    <CardContent class="flex flex-col gap-2">
                        <Label :for="`q-${question.id}`" class="sr-only">
                            {{ question.label }}
                        </Label>

                        <Textarea
                            v-if="question.type === 'textarea'"
                            :id="`q-${question.id}`"
                            v-model="form.answers[question.id]"
                            rows="4"
                        />

                        <Input
                            v-else-if="question.type === 'number'"
                            :id="`q-${question.id}`"
                            v-model="form.answers[question.id]"
                            type="number"
                        />

                        <select
                            v-else-if="question.type === 'boolean'"
                            :id="`q-${question.id}`"
                            v-model="form.answers[question.id]"
                            class="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <option value="">—</option>
                            <option value="Igen">Igen</option>
                            <option value="Nem">Nem</option>
                        </select>

                        <select
                            v-else-if="question.type === 'choice'"
                            :id="`q-${question.id}`"
                            v-model="form.answers[question.id]"
                            class="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <option value="">—</option>
                            <option
                                v-for="option in question.options ?? []"
                                :key="option"
                                :value="option"
                            >
                                {{ option }}
                            </option>
                        </select>

                        <Input
                            v-else
                            :id="`q-${question.id}`"
                            v-model="form.answers[question.id]"
                            type="text"
                        />

                        <InputError :message="error(question)" />
                    </CardContent>
                </Card>

                <div class="flex items-center gap-2">
                    <Button type="submit" :disabled="form.processing">
                        <Check class="size-4" />
                        {{ form.processing ? 'Beküldés…' : 'Beküldés' }}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        @click="save"
                    >
                        <Save class="size-4" />
                        Mentés piszkozatként
                    </Button>
                </div>
                <p class="text-xs text-muted-foreground">
                    A mentett válaszok nem váltanak ki semmit; csak a beküldés
                    után, egy belső jóváhagyással kerülnek feldolgozásra.
                </p>
            </form>
        </div>
    </div>
</template>
