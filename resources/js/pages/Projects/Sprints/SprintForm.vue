<script setup lang="ts">
import type { InertiaForm } from "@inertiajs/vue3";
import InputError from "@/components/InputError.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";

type Option = { value: string; label: string };

export type SprintFormData = {
    name: string;
    goal: string;
    status: string;
    start_date: string;
    end_date: string;
};

const props = defineProps<{
    form: InertiaForm<SprintFormData>;
    statuses: Option[];
    submitLabel: string;
    cancelHref: string;
}>();

const emit = defineEmits<{ submit: [] }>();

function labelFor(options: Option[], value: string): string | undefined {
    return options.find((option) => option.value === value)?.label;
}
</script>

<template>
    <form
        class="flex max-w-2xl flex-col gap-5"
        @submit.prevent="emit('submit')"
    >
        <div class="flex flex-col gap-2">
            <Label for="name">Név</Label>
            <Input
                id="name"
                v-model="form.name"
                type="text"
                placeholder="pl. Sprint 1 — Bejelentkezés"
                autocomplete="off"
            />
            <InputError :message="form.errors.name" />
        </div>

        <div class="flex flex-col gap-2">
            <Label for="status">Státusz</Label>
            <Select v-model="form.status">
                <SelectTrigger id="status" class="w-full sm:max-w-xs">
                    <SelectValue>
                        {{ labelFor(props.statuses, form.status) }}
                    </SelectValue>
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="option in statuses"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <InputError :message="form.errors.status" />
        </div>

        <div class="grid gap-5 sm:grid-cols-2">
            <div class="flex flex-col gap-2">
                <Label for="start_date"
                    >Kezdés
                    <span class="text-muted-foreground">(opcionális)</span>
                </Label>
                <Input
                    id="start_date"
                    v-model="form.start_date"
                    type="date"
                />
                <InputError :message="form.errors.start_date" />
            </div>

            <div class="flex flex-col gap-2">
                <Label for="end_date"
                    >Befejezés
                    <span class="text-muted-foreground">(opcionális)</span>
                </Label>
                <Input id="end_date" v-model="form.end_date" type="date" />
                <InputError :message="form.errors.end_date" />
            </div>
        </div>

        <div class="flex flex-col gap-2">
            <Label for="goal"
                >Cél
                <span class="text-muted-foreground">(opcionális)</span>
            </Label>
            <Textarea
                id="goal"
                v-model="form.goal"
                rows="4"
                placeholder="Mi a sprint célja, mire fókuszál?"
            />
            <InputError :message="form.errors.goal" />
        </div>

        <slot name="extra" />

        <div class="flex items-center gap-2">
            <Button type="submit" :disabled="form.processing">{{
                submitLabel
            }}</Button>
            <Button type="button" variant="ghost" as-child>
                <a :href="cancelHref">Mégse</a>
            </Button>
        </div>
    </form>
</template>
