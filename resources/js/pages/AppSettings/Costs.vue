<script setup lang="ts">
import { Head, useForm } from "@inertiajs/vue3";
import Heading from "@/components/Heading.vue";
import InputError from "@/components/InputError.vue";
import SettingsTabs from "@/components/SettingsTabs.vue";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { edit } from "@/routes/app-settings";
import { update } from "@/routes/app-settings/costs";

const props = defineProps<{
    settings: {
        daily_cost_limit_usd: string | null;
        weekly_cost_limit_usd: string | null;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: "Beállítások", href: edit().url },
            { title: "Költségkeret" },
        ],
    },
});

const form = useForm({
    daily_cost_limit_usd: props.settings.daily_cost_limit_usd ?? "",
    weekly_cost_limit_usd: props.settings.weekly_cost_limit_usd ?? "",
});

function submit(): void {
    form.patch(update().url, { preserveScroll: true });
}
</script>

<template>
    <Head title="Költségkeret" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="Beállítások"
            description="Az alkalmazás általános beállításai."
        />

        <SettingsTabs />

        <form class="max-w-2xl space-y-6 pt-2" @submit.prevent="submit">
            <div class="flex flex-col gap-3">
                <div>
                    <p class="text-sm font-medium">Költségkeret</p>
                    <p class="text-xs text-muted-foreground">
                        A promptok költése ezekhez mérve látszik a
                        vezérlőpulton. Üresen hagyva nincs limit.
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-2">
                        <Label for="daily_cost_limit_usd">
                            Napi limit (USD)
                        </Label>
                        <Input
                            id="daily_cost_limit_usd"
                            v-model="form.daily_cost_limit_usd"
                            type="number"
                            min="0"
                            step="0.01"
                            inputmode="decimal"
                            placeholder="pl. 10"
                        />
                        <InputError
                            :message="form.errors.daily_cost_limit_usd"
                        />
                    </div>

                    <div class="flex flex-col gap-2">
                        <Label for="weekly_cost_limit_usd">
                            Heti limit (USD)
                        </Label>
                        <Input
                            id="weekly_cost_limit_usd"
                            v-model="form.weekly_cost_limit_usd"
                            type="number"
                            min="0"
                            step="0.01"
                            inputmode="decimal"
                            placeholder="pl. 50"
                        />
                        <InputError
                            :message="form.errors.weekly_cost_limit_usd"
                        />
                    </div>
                </div>
            </div>

            <Button type="submit" :disabled="form.processing">Mentés</Button>
        </form>
    </div>
</template>
