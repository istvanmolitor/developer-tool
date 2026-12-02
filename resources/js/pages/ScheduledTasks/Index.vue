<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { CalendarClock, FolderGit2, Pencil, Plus, Trash2 } from '@lucide/vue';
import AgentAvatar from '@/components/AgentAvatar.vue';
import Heading from '@/components/Heading.vue';
import { useConfirm } from '@/composables/useConfirm';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import scheduledTaskRoutes from '@/routes/scheduled-tasks';

type ScheduledTask = {
    id: number;
    name: string;
    prompt: string;
    cron_expression: string;
    is_active: boolean;
    last_run_at: string | null;
    agent: { id: number; name: string; avatar_url: string | null } | null;
    project: { id: number; name: string } | null;
};

defineProps<{
    scheduledTasks: ScheduledTask[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Ütemezett feladatok',
                href: scheduledTaskRoutes.index().url,
            },
        ],
    },
});

const { confirm } = useConfirm();

const WEEKDAYS = [
    'vasárnap',
    'hétfő',
    'kedd',
    'szerda',
    'csütörtök',
    'péntek',
    'szombat',
];

/** A short Hungarian description of common cron presets; raw cron otherwise. */
function describeCron(expr: string): string {
    const parts = expr.trim().split(/\s+/);
    if (parts.length !== 5) return expr;

    const [m, h, dom, mon, dow] = parts;
    const num = (s: string) => /^\d+$/.test(s);
    const time = (hh: string, mm: string) =>
        `${hh.padStart(2, '0')}:${mm.padStart(2, '0')}`;

    if (mon === '*' && dom === '*' && dow === '*' && h === '*' && num(m)) {
        return `Óránként, a(z) ${m}. percben`;
    }
    if (mon === '*' && dom === '*' && dow === '*' && num(h) && num(m)) {
        return `Naponta ${time(h, m)}`;
    }
    if (mon === '*' && dom === '*' && num(dow) && num(h) && num(m)) {
        return `Hetente ${WEEKDAYS[Number(dow) % 7]}, ${time(h, m)}`;
    }
    if (mon === '*' && dow === '*' && num(dom) && num(h) && num(m)) {
        return `Havonta ${dom}-án/én, ${time(h, m)}`;
    }
    return expr;
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : 'még soha';
}

async function destroy(task: ScheduledTask): Promise<void> {
    const confirmed = await confirm({
        title: 'Törlöd az ütemezett feladatot?',
        description: `A(z) „${task.name}” feladat többé nem fut le.`,
    });

    if (!confirmed) {
        return;
    }

    router.delete(scheduledTaskRoutes.destroy(task.id).url, {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Ütemezett feladatok" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading
                title="Ütemezett feladatok"
                description="Egy prompt, ami egy projekten, egy agenttel, ütemezés szerint lefut."
            />
            <Button as-child>
                <Link :href="scheduledTaskRoutes.create().url">
                    <Plus class="size-4" />
                    Új ütemezett feladat
                </Link>
            </Button>
        </div>

        <div
            v-if="scheduledTasks.length === 0"
            class="rounded-xl border border-dashed p-10 text-center"
        >
            <CalendarClock class="mx-auto mb-3 size-8 text-muted-foreground" />
            <p class="font-medium">Még nincsenek ütemezett feladatok</p>
            <p class="mt-1 text-sm text-muted-foreground">
                Hozz létre egyet az
                <Link
                    :href="scheduledTaskRoutes.create().url"
                    class="font-medium underline"
                    >Új ütemezett feladat</Link
                >
                gombbal.
            </p>
        </div>

        <div
            v-else
            class="grid auto-rows-min gap-4 md:grid-cols-2 xl:grid-cols-3"
        >
            <Card
                v-for="task in scheduledTasks"
                :key="task.id"
                class="flex h-full flex-col transition-colors hover:border-primary/50"
            >
                <CardHeader
                    class="grid-cols-[auto_1fr] grid-rows-1 items-center gap-3"
                >
                    <AgentAvatar
                        v-if="task.agent"
                        :name="task.agent.name"
                        :src="task.agent.avatar_url"
                        class="size-11 shrink-0"
                    />
                    <span
                        v-else
                        class="flex size-11 shrink-0 items-center justify-center rounded-full bg-muted"
                        aria-hidden="true"
                    >
                        <CalendarClock class="size-5 text-muted-foreground" />
                    </span>
                    <div class="min-w-0">
                        <CardTitle class="min-w-0 truncate">
                            {{ task.name }}
                        </CardTitle>
                        <p class="text-sm text-muted-foreground">
                            {{ task.agent?.name ?? 'Nincs agent' }}
                        </p>
                    </div>
                </CardHeader>
                <CardContent
                    class="mt-auto flex flex-col gap-2 text-xs text-muted-foreground"
                >
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="flex min-w-0 items-center gap-1.5">
                            <CalendarClock
                                class="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            <span class="truncate">{{
                                describeCron(task.cron_expression)
                            }}</span>
                        </span>
                        <span
                            v-if="task.project"
                            class="flex min-w-0 items-center gap-1.5"
                        >
                            <FolderGit2
                                class="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            <span class="truncate">{{
                                task.project.name
                            }}</span>
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Badge
                            :variant="task.is_active ? 'secondary' : 'outline'"
                            >{{ task.is_active ? 'Aktív' : 'Inaktív' }}</Badge
                        >
                        <Badge variant="outline" class="font-mono">{{
                            task.cron_expression
                        }}</Badge>
                        <span
                            >Utolsó futás:
                            {{ formatDate(task.last_run_at) }}</span
                        >
                    </div>
                    <div class="flex items-center justify-end gap-1 pt-1">
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="scheduledTaskRoutes.edit(task.id).url">
                                <Pencil class="size-3.5" />
                                Szerkesztés
                            </Link>
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            class="text-destructive hover:text-destructive"
                            @click="destroy(task)"
                        >
                            <Trash2 class="size-3.5" />
                            Törlés
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
