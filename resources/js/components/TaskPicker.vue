<script setup lang="ts">
import { useHttp } from "@inertiajs/vue3";
import { Check, ListTodo, Loader2, Search, X } from "@lucide/vue";
import { useDebounceFn } from "@vueuse/core";
import { ref, watch } from "vue";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import projectRoutes from "@/routes/projects";

export type PickerTask = {
    id: number;
    title: string;
    status: string;
    status_label: string;
};

const props = withDefaults(
    defineProps<{
        /** Project the tasks belong to; the field is disabled without one. */
        project: string | null;
        /** A task to keep out of the results (e.g. the current one). */
        excludeTaskId?: number | null;
        placeholder?: string;
        disabled?: boolean;
    }>(),
    {
        excludeTaskId: null,
        placeholder: "Válassz feladatot…",
        disabled: false,
    },
);

// The selected task, exposed as v-model so the field can show its title.
const selected = defineModel<PickerTask | null>({ default: null });

const open = ref(false);
const tasks = ref<PickerTask[]>([]);
const loadError = ref<string | null>(null);

const http = useHttp<{ q: string; exclude: number | null }, { tasks: PickerTask[] }>({
    q: "",
    exclude: props.excludeTaskId,
});

const search = useDebounceFn(async () => {
    if (!props.project) {
        return;
    }

    loadError.value = null;
    http.cancel();
    http.exclude = props.excludeTaskId;

    try {
        const response = await http.get(projectRoutes.tasks.picker(props.project).url);
        tasks.value = response.tasks;
    } catch {
        // A cancelled lookup keeps the previous list; a real failure shows below.
        if (!http.processing) {
            loadError.value = "A feladatok betöltése nem sikerült.";
        }
    }
}, 200);

// Fetch when the modal opens (empty query → the most recent tasks) and on typing.
watch(open, (isOpen) => {
    if (isOpen) {
        search();
    }
});

watch(
    () => http.q,
    () => search(),
);

function statusVariant(status: string): "secondary" | "default" | "outline" {
    if (status === "done" || status === "closed") return "secondary";
    if (status === "in_progress") return "default";
    return "outline";
}

function choose(task: PickerTask): void {
    selected.value = task;
    open.value = false;
}

function clear(): void {
    selected.value = null;
}
</script>

<template>
    <div class="flex items-center gap-1">
        <Button
            type="button"
            variant="outline"
            class="min-w-0 flex-1 justify-start font-normal"
            :disabled="disabled || !project"
            :title="project ? undefined : 'Előbb válassz projektet'"
            @click="open = true"
        >
            <ListTodo class="size-4 shrink-0 text-muted-foreground" />
            <span v-if="selected" class="truncate">{{ selected.title }}</span>
            <span v-else class="truncate text-muted-foreground">{{
                placeholder
            }}</span>
        </Button>
        <Button
            v-if="selected"
            type="button"
            variant="ghost"
            size="icon"
            class="size-9 shrink-0"
            title="Kiválasztás törlése"
            @click="clear"
        >
            <X class="size-4" />
        </Button>

        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Feladat kiválasztása</DialogTitle>
                    <DialogDescription>
                        Keress rá a feladat címére, majd válaszd ki a listából.
                    </DialogDescription>
                </DialogHeader>

                <div class="flex min-w-0 flex-col gap-3">
                    <div class="relative">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <Input
                            v-model="http.q"
                            class="pl-9"
                            placeholder="Keresés cím alapján…"
                            autofocus
                        />
                    </div>

                    <div
                        v-if="http.processing"
                        class="flex items-center justify-center gap-2 py-8 text-sm text-muted-foreground"
                    >
                        <Loader2 class="size-4 animate-spin" />
                        Keresés…
                    </div>

                    <p
                        v-else-if="loadError"
                        class="py-8 text-center text-sm text-destructive"
                    >
                        {{ loadError }}
                    </p>

                    <div
                        v-else-if="tasks.length === 0"
                        class="flex flex-col items-center gap-2 py-8 text-center text-sm text-muted-foreground"
                    >
                        <ListTodo class="size-8" />
                        <p>Nincs találat.</p>
                    </div>

                    <ul
                        v-else
                        class="flex max-h-80 flex-col divide-y overflow-y-auto rounded-lg border"
                    >
                        <li v-for="task in tasks" :key="task.id">
                            <button
                                type="button"
                                class="flex w-full items-start gap-2 p-3 text-left text-sm transition-colors hover:bg-accent"
                                @click="choose(task)"
                            >
                                <Check
                                    v-if="selected?.id === task.id"
                                    class="mt-0.5 size-4 shrink-0 text-primary"
                                />
                                <span
                                    v-else
                                    class="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span
                                    class="min-w-0 flex-1 font-medium break-words"
                                >{{ task.title }}</span>
                                <Badge
                                    :variant="statusVariant(task.status)"
                                    class="mt-0.5 shrink-0"
                                >
                                    {{ task.status_label }}
                                </Badge>
                            </button>
                        </li>
                    </ul>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
