<script setup lang="ts">
import type { InertiaForm } from '@inertiajs/vue3';
import { onMounted, reactive, watch } from 'vue';
import AgentSelect from '@/components/AgentSelect.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';

type NamedOption = { id: number; name: string };
type AgentOption = NamedOption & { avatar_url?: string | null };

export type ScheduledTaskFormFields = {
    agent_id: string;
    project_id: string;
    name: string;
    prompt: string;
    cron_expression: string;
    is_active: boolean;
};

type Frequency = 'hourly' | 'daily' | 'weekly' | 'monthly' | 'custom';

const props = defineProps<{
    form: InertiaForm<ScheduledTaskFormFields>;
    agents: AgentOption[];
    projects: NamedOption[];
    submitLabel: string;
    cancelHref: string;
}>();

const emit = defineEmits<{ submit: [] }>();

const UNASSIGNED = 'none';

const FREQUENCIES: { value: Frequency; label: string }[] = [
    { value: 'hourly', label: 'Óránként' },
    { value: 'daily', label: 'Naponta' },
    { value: 'weekly', label: 'Hetente' },
    { value: 'monthly', label: 'Havonta' },
    { value: 'custom', label: 'Egyéni cron' },
];

const WEEKDAYS: { value: number; label: string }[] = [
    { value: 1, label: 'Hétfő' },
    { value: 2, label: 'Kedd' },
    { value: 3, label: 'Szerda' },
    { value: 4, label: 'Csütörtök' },
    { value: 5, label: 'Péntek' },
    { value: 6, label: 'Szombat' },
    { value: 0, label: 'Vasárnap' },
];

// Local-only builder state. Only `form.cron_expression` is submitted; these drive it.
const builder = reactive({
    frequency: 'daily' as Frequency,
    minute: 0, // hourly: the minute past the hour
    time: '06:00', // daily/weekly/monthly: HH:MM
    weekday: 1, // weekly: 0=Sun … 6=Sat
    dayOfMonth: 1, // monthly
});

function pad(value: number): string {
    return String(value).padStart(2, '0');
}

/** The HH:MM time field split into [hour, minute]. */
function timeParts(): [number, number] {
    const [h, m] = builder.time.split(':').map((part) => Number(part));
    return [Number.isFinite(h) ? h : 0, Number.isFinite(m) ? m : 0];
}

/** Build a cron expression from the current builder state. */
function buildCron(): string {
    const [h, m] = timeParts();
    switch (builder.frequency) {
        case 'hourly':
            return `${builder.minute} * * * *`;
        case 'daily':
            return `${m} ${h} * * *`;
        case 'weekly':
            return `${m} ${h} * * ${builder.weekday}`;
        case 'monthly':
            return `${m} ${h} ${builder.dayOfMonth} * *`;
        default:
            return props.form.cron_expression;
    }
}

/**
 * Seed the builder from an existing cron expression. Matches the known presets in
 * order of specificity; anything else falls back to "Egyéni cron" with the raw
 * string, so every expression round-trips losslessly.
 */
function parseCron(expr: string): void {
    const parts = expr.trim().split(/\s+/);
    const num = (s: string) => /^\d+$/.test(s);

    if (parts.length === 5) {
        const [m, h, dom, mon, dow] = parts;

        if (mon === '*' && dom === '*' && dow === '*' && h === '*' && num(m)) {
            builder.frequency = 'hourly';
            builder.minute = Number(m);
            return;
        }
        if (mon === '*' && dom === '*' && dow === '*' && num(h) && num(m)) {
            builder.frequency = 'daily';
            builder.time = `${pad(Number(h))}:${pad(Number(m))}`;
            return;
        }
        if (mon === '*' && dom === '*' && num(dow) && num(h) && num(m)) {
            builder.frequency = 'weekly';
            builder.weekday = Number(dow);
            builder.time = `${pad(Number(h))}:${pad(Number(m))}`;
            return;
        }
        if (mon === '*' && dow === '*' && num(dom) && num(h) && num(m)) {
            builder.frequency = 'monthly';
            builder.dayOfMonth = Number(dom);
            builder.time = `${pad(Number(h))}:${pad(Number(m))}`;
            return;
        }
    }

    builder.frequency = 'custom';
}

onMounted(() => parseCron(props.form.cron_expression));

// Keep the submitted cron in sync with the builder, except in custom mode where the
// text field is bound straight to form.cron_expression.
watch(
    builder,
    () => {
        if (builder.frequency !== 'custom') {
            props.form.cron_expression = buildCron();
        }
    },
    { immediate: true },
);

function frequencyLabel(value: Frequency): string {
    return FREQUENCIES.find((f) => f.value === value)?.label ?? value;
}

function weekdayLabel(value: number): string {
    return WEEKDAYS.find((d) => d.value === value)?.label ?? String(value);
}

function projectLabel(value: string): string {
    if (value === '' || value === UNASSIGNED) return 'Válassz projektet';
    return (
        props.projects.find((p) => String(p.id) === value)?.name ??
        'Válassz projektet'
    );
}
</script>

<template>
    <form
        class="flex max-w-2xl flex-col gap-6"
        @submit.prevent="emit('submit')"
    >
        <div class="flex flex-col gap-2">
            <Label for="name">Név</Label>
            <Input
                id="name"
                v-model="form.name"
                type="text"
                placeholder="Napi összefoglaló"
                autocomplete="off"
            />
            <InputError :message="form.errors.name" />
        </div>

        <div class="flex flex-col gap-2">
            <Label for="agent">Agent</Label>
            <AgentSelect
                id="agent"
                :model-value="form.agent_id === '' ? UNASSIGNED : form.agent_id"
                :agents="agents"
                trigger-class="w-full sm:max-w-xs"
                @update:model-value="
                    (value) =>
                        (form.agent_id = value === UNASSIGNED ? '' : value)
                "
            />
            <p class="text-xs text-muted-foreground">
                Ez az agent futtatja az ütemezett promptot.
            </p>
            <InputError :message="form.errors.agent_id" />
        </div>

        <div class="flex flex-col gap-2">
            <Label for="project">Projekt</Label>
            <Select
                :model-value="
                    form.project_id === '' ? UNASSIGNED : form.project_id
                "
                @update:model-value="
                    (value) =>
                        (form.project_id =
                            String(value) === UNASSIGNED ? '' : String(value))
                "
            >
                <SelectTrigger id="project" class="w-full sm:max-w-xs">
                    <SelectValue>{{
                        projectLabel(form.project_id)
                    }}</SelectValue>
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="project in projects"
                        :key="project.id"
                        :value="String(project.id)"
                    >
                        {{ project.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <p class="text-xs text-muted-foreground">
                Ezen a projekten fut a prompt.
            </p>
            <InputError :message="form.errors.project_id" />
        </div>

        <div class="flex flex-col gap-2">
            <Label for="prompt">Prompt</Label>
            <Textarea
                id="prompt"
                v-model="form.prompt"
                rows="6"
                placeholder="Mit csináljon az agent, amikor az ütemezés elindítja?"
            />
            <p class="text-xs text-muted-foreground">
                Ez a szöveg kerül be a prompt futások közé minden ütemezett
                indításkor.
            </p>
            <InputError :message="form.errors.prompt" />
        </div>

        <fieldset class="flex flex-col gap-4">
            <legend class="mb-2 text-sm font-semibold">Ütemezés</legend>

            <div class="flex flex-col gap-2">
                <Label for="frequency">Gyakoriság</Label>
                <Select v-model="builder.frequency">
                    <SelectTrigger id="frequency" class="w-full sm:max-w-xs">
                        <SelectValue>{{
                            frequencyLabel(builder.frequency)
                        }}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="option in FREQUENCIES"
                            :key="option.value"
                            :value="option.value"
                            >{{ option.label }}</SelectItem
                        >
                    </SelectContent>
                </Select>
            </div>

            <div
                v-if="builder.frequency === 'hourly'"
                class="flex flex-col gap-2"
            >
                <Label for="minute">Perc (az óra hányadik percében)</Label>
                <Input
                    id="minute"
                    v-model.number="builder.minute"
                    type="number"
                    min="0"
                    max="59"
                    class="w-full sm:max-w-[7rem]"
                />
            </div>

            <div
                v-if="builder.frequency === 'weekly'"
                class="flex flex-col gap-2"
            >
                <Label for="weekday">Nap</Label>
                <Select v-model.number="builder.weekday">
                    <SelectTrigger id="weekday" class="w-full sm:max-w-xs">
                        <SelectValue>{{
                            weekdayLabel(builder.weekday)
                        }}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="day in WEEKDAYS"
                            :key="day.value"
                            :value="day.value"
                            >{{ day.label }}</SelectItem
                        >
                    </SelectContent>
                </Select>
            </div>

            <div
                v-if="builder.frequency === 'monthly'"
                class="flex flex-col gap-2"
            >
                <Label for="day_of_month">A hónap napja</Label>
                <Input
                    id="day_of_month"
                    v-model.number="builder.dayOfMonth"
                    type="number"
                    min="1"
                    max="31"
                    class="w-full sm:max-w-[7rem]"
                />
            </div>

            <div
                v-if="
                    ['daily', 'weekly', 'monthly'].includes(builder.frequency)
                "
                class="flex flex-col gap-2"
            >
                <Label for="time">Időpont</Label>
                <Input
                    id="time"
                    v-model="builder.time"
                    type="time"
                    class="w-full sm:max-w-[9rem]"
                />
            </div>

            <div
                v-if="builder.frequency === 'custom'"
                class="flex flex-col gap-2"
            >
                <Label for="cron">Cron kifejezés</Label>
                <Input
                    id="cron"
                    v-model="form.cron_expression"
                    type="text"
                    placeholder="*/15 * * * *"
                    autocomplete="off"
                    class="w-full font-mono sm:max-w-xs"
                />
                <p class="text-xs text-muted-foreground">
                    Öt mező: perc, óra, hónap napja, hónap, hét napja.
                </p>
            </div>

            <p class="text-xs text-muted-foreground">
                A tárolt cron:
                <code class="rounded bg-muted px-1.5 py-0.5 font-mono">{{
                    form.cron_expression || '—'
                }}</code>
            </p>
            <InputError :message="form.errors.cron_expression" />
        </fieldset>

        <div class="flex items-center gap-2">
            <Checkbox
                id="is_active"
                :model-value="form.is_active"
                @update:model-value="
                    (value) => (form.is_active = value === true)
                "
            />
            <Label for="is_active">Aktív (az ütemezés szerint fut)</Label>
        </div>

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
