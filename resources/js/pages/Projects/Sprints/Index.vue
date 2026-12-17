<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3";
import { CalendarRange, Pencil, Plus, Trash2 } from "@lucide/vue";
import Heading from "@/components/Heading.vue";
import { useConfirm } from "@/composables/useConfirm";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from "@/components/ui/table";
import projects from "@/routes/projects";
import ProjectNav from "../ProjectNav.vue";

type Option = { value: string; label: string };

type Sprint = {
    id: number;
    name: string;
    goal: string | null;
    status: string;
    start_date: string | null;
    end_date: string | null;
    tasks_count: number;
};

type Project = { id: number; name: string; path: string };

const props = defineProps<{
    project: Project;
    sprints: Sprint[];
    statuses: Option[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: "Projektek", href: projects.index().url }],
    },
});

const { confirm } = useConfirm();

function statusLabel(value: string): string {
    return props.statuses.find((o) => o.value === value)?.label ?? value;
}

function statusVariant(status: string): "secondary" | "default" | "outline" {
    if (status === "completed") return "secondary";
    if (status === "active") return "default";
    return "outline";
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleDateString("hu-HU") : "";
}

function dateRange(sprint: Sprint): string {
    const start = formatDate(sprint.start_date);
    const end = formatDate(sprint.end_date);
    if (start && end) return `${start} – ${end}`;
    return start || end || "—";
}

async function destroy(sprint: Sprint): Promise<void> {
    const confirmed = await confirm({
        title: "Törlöd a sprintet?",
        description:
            sprint.tasks_count > 0
                ? `A(z) „${sprint.name}” sprint ${sprint.tasks_count} feladatról leválik (a feladatok megmaradnak).`
                : `A(z) „${sprint.name}” sprint véglegesen törlődik.`,
    });

    if (!confirmed) {
        return;
    }

    router.delete(
        projects.sprints.destroy({
            project: props.project.name,
            sprint: sprint.id,
        }).url,
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="`Sprintek — ${project.name}`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                :title="project.name"
                description="A projekt sprintjei."
            />
            <Button size="sm" as-child>
                <Link :href="projects.sprints.create(project.name).url">
                    <Plus class="size-4" />
                    Új sprint
                </Link>
            </Button>
        </div>

        <ProjectNav :name="project.name" />

        <div
            v-if="sprints.length === 0"
            class="rounded-xl border border-dashed p-10 text-center"
        >
            <CalendarRange class="mx-auto mb-3 size-8 text-muted-foreground" />
            <p class="font-medium">Még nincsenek sprintek</p>
            <p class="mt-1 text-sm text-muted-foreground">
                Hozz létre egyet az <strong>Új sprint</strong> gombbal, majd
                rendeld hozzá a feladatokat.
            </p>
        </div>

        <Table v-else>
            <TableHeader>
                <TableRow class="hover:bg-transparent">
                    <TableHead>Név</TableHead>
                    <TableHead>Státusz</TableHead>
                    <TableHead>Időszak</TableHead>
                    <TableHead class="text-right">Feladatok</TableHead>
                    <TableHead class="text-right">
                        <span class="sr-only">Műveletek</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow v-for="sprint in sprints" :key="sprint.id">
                    <TableCell>
                        <div class="flex items-center gap-2">
                            <CalendarRange
                                class="size-4 shrink-0 text-muted-foreground"
                            />
                            <Link
                                :href="
                                    projects.sprints.edit({
                                        project: project.name,
                                        sprint: sprint.id,
                                    }).url
                                "
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ sprint.name }}</Link
                            >
                        </div>
                    </TableCell>
                    <TableCell>
                        <Badge :variant="statusVariant(sprint.status)">
                            {{ statusLabel(sprint.status) }}
                        </Badge>
                    </TableCell>
                    <TableCell class="text-sm text-muted-foreground">
                        {{ dateRange(sprint) }}
                    </TableCell>
                    <TableCell class="text-right tabular-nums">
                        {{ sprint.tasks_count }}
                    </TableCell>
                    <TableCell>
                        <div class="flex items-center justify-end gap-1">
                            <Button variant="ghost" size="icon-sm" as-child>
                                <Link
                                    :href="
                                        projects.sprints.edit({
                                            project: project.name,
                                            sprint: sprint.id,
                                        }).url
                                    "
                                    :title="`${sprint.name} szerkesztése`"
                                    :aria-label="`${sprint.name} szerkesztése`"
                                >
                                    <Pencil class="size-4" />
                                </Link>
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                class="text-destructive hover:text-destructive"
                                :title="`${sprint.name} törlése`"
                                :aria-label="`${sprint.name} törlése`"
                                @click="destroy(sprint)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>
    </div>
</template>
