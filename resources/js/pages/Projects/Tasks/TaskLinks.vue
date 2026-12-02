<script setup lang="ts">
import { Link, router, useForm } from "@inertiajs/vue3";
import { Link2, Plus, TriangleAlert, X } from "@lucide/vue";
import { computed, ref } from "vue";
import InputError from "@/components/InputError.vue";
import TaskPicker, { type PickerTask } from "@/components/TaskPicker.vue";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { useConfirm } from "@/composables/useConfirm";
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from "@/components/ui/select";
import projects from "@/routes/projects";

export type TaskLinkEntry = {
    link_id: number;
    type: string;
    relation: string;
    task: {
        id: number;
        title: string;
        status: string;
        status_label: string;
    } | null;
};

export type TaskLinks = {
    outgoing: TaskLinkEntry[];
    incoming: TaskLinkEntry[];
    blocked: boolean;
    blocker_ids: number[];
};

type LinkType = { value: string; label: string };

const props = defineProps<{
    links: TaskLinks;
    linkTypes: LinkType[];
    projectName: string;
    taskId: number;
}>();

const hasLinks = computed(
    () => props.links.outgoing.length > 0 || props.links.incoming.length > 0,
);

const blockerIds = computed(() => new Set(props.links.blocker_ids));

const { confirm } = useConfirm();

// The task chosen in the picker modal; its id feeds the form on submit.
const picked = ref<PickerTask | null>(null);

const form = useForm<{ type: string; target_task_id: number | null }>({
    type: props.linkTypes[0]?.value ?? "",
    target_task_id: null,
});

function statusVariant(status: string): "secondary" | "default" | "outline" {
    if (status === "done" || status === "closed") return "secondary";
    if (status === "in_progress") return "default";
    return "outline";
}

function submit(): void {
    if (picked.value === null) {
        return;
    }

    form.target_task_id = picked.value.id;

    form.post(
        projects.tasks.links.store({
            project: props.projectName,
            task: props.taskId,
        }).url,
        {
            preserveScroll: true,
            onSuccess: () => {
                form.reset("target_task_id");
                picked.value = null;
            },
        },
    );
}

async function remove(link: TaskLinkEntry): Promise<void> {
    const confirmed = await confirm({
        title: "Törlöd a kapcsolatot?",
        description: link.task
            ? `A(z) „${link.task.title}” feladattal fennálló kapcsolat megszűnik.`
            : "A kapcsolat megszűnik a két feladat között.",
        confirmLabel: "Törlés",
    });

    if (!confirmed) {
        return;
    }

    router.delete(
        projects.tasks.links.destroy({
            project: props.projectName,
            task: props.taskId,
            link: link.link_id,
        }).url,
        { preserveScroll: true },
    );
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <div
            v-if="links.blocked"
            class="flex items-start gap-2 rounded-xl border border-amber-500/40 bg-amber-500/10 p-3 text-sm text-amber-700 dark:text-amber-400"
        >
            <TriangleAlert class="mt-0.5 size-4 shrink-0" />
            <span>
                Ez a feladat jelenleg blokkolva van: az automatikus indítás vár,
                amíg a még befejezetlen blokkoló feladatok el nem készülnek.
            </span>
        </div>

        <ul
            v-if="hasLinks"
            class="flex flex-col divide-y rounded-xl border bg-card"
        >
            <li
                v-for="link in [...links.outgoing, ...links.incoming]"
                :key="link.link_id"
                class="flex items-center gap-2 p-3 text-sm"
            >
                <Link2 class="size-4 shrink-0 text-muted-foreground" />
                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-1.5">
                    <span class="text-muted-foreground">{{
                        link.relation
                    }}</span>
                    <Link
                        v-if="link.task"
                        :href="
                            projects.tasks.show({
                                project: projectName,
                                task: link.task.id,
                            }).url
                        "
                        class="truncate font-medium hover:underline"
                        :class="{
                            'text-amber-700 dark:text-amber-400': blockerIds.has(
                                link.task.id,
                            ),
                        }"
                    >
                        {{ link.task.title }}
                    </Link>
                    <Badge
                        v-if="link.task"
                        :variant="statusVariant(link.task.status)"
                    >
                        {{ link.task.status_label }}
                    </Badge>
                </div>
                <Button
                    variant="ghost"
                    size="icon"
                    class="size-7 shrink-0"
                    title="Kapcsolat törlése"
                    @click="remove(link)"
                >
                    <X class="size-4" />
                </Button>
            </li>
        </ul>
        <p v-else class="text-sm text-muted-foreground">
            Nincs kapcsolat másik feladattal.
        </p>

        <form class="flex flex-col gap-2" @submit.prevent="submit">
            <div class="flex flex-wrap items-center gap-2">
                <Select v-model="form.type">
                    <SelectTrigger size="sm" class="w-44">
                        <SelectValue placeholder="Kapcsolat típusa" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="type in linkTypes"
                            :key="type.value"
                            :value="type.value"
                        >
                            {{ type.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <TaskPicker
                    v-model="picked"
                    class="min-w-52 flex-1"
                    :project="projectName"
                    :exclude-task-id="taskId"
                />
                <Button
                    type="submit"
                    size="sm"
                    :disabled="form.processing || picked === null"
                >
                    <Plus class="size-4" />
                    Hozzáadás
                </Button>
            </div>
            <InputError :message="form.errors.target_task_id" />
            <InputError :message="form.errors.type" />
        </form>
    </div>
</template>
