<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    Activity,
    ArrowUpRight,
    CalendarClock,
    MessagesSquare,
    Terminal,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Card } from '@/components/ui/card';
import { index as analysis } from '@/routes/analysis';
import { index as agentContexts } from '@/routes/agent-contexts';
import { index as mcpToolCalls } from '@/routes/mcp-tool-calls';
import { index as promptRuns } from '@/routes/prompt-runs';
import { index as scheduledTaskRuns } from '@/routes/scheduled-task-runs';
import type { RouteDefinition } from '@/wayfinder';

type Tile = {
    title: string;
    description: string;
    href: RouteDefinition<'get'>;
    icon: LucideIcon;
};

const tiles: Tile[] = [
    {
        title: 'Prompt futások',
        description:
            'Minden prompt futás: szűrhető, rendezhető lista a futások állapotával, költségével és kimenetével.',
        href: promptRuns(),
        icon: Terminal,
    },
    {
        title: 'MCP hívások',
        description:
            'Minden MCP tool-hívás: melyik agent melyik eszközt hívta, milyen argumentumokkal és mit kapott vissza.',
        href: mcpToolCalls(),
        icon: Activity,
    },
    {
        title: 'Kontextusok',
        description:
            'Az agentek beszélgetési kontextusai: a futások mögötti üzenetváltások és azok előzményei.',
        href: agentContexts(),
        icon: MessagesSquare,
    },
    {
        title: 'Ütemezett futások',
        description:
            'Az ütemezett feladatok lefutásai: melyik feladat futott, melyik prompt futást hozta létre, és mikor.',
        href: scheduledTaskRuns(),
        icon: CalendarClock,
    },
];

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Elemzés', href: analysis().url }],
    },
});
</script>

<template>
    <Head title="Elemzés" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="Elemzés"
            description="A rendszer működésének áttekintése: prompt futások, MCP hívások és kontextusok egy helyen."
        />

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <Link
                v-for="tile in tiles"
                :key="tile.title"
                :href="tile.href"
                class="group rounded-xl focus:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
                <Card
                    class="h-full gap-4 p-6 transition-colors hover:border-primary/40 hover:bg-muted/50"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div
                            class="flex size-11 items-center justify-center rounded-lg bg-muted text-foreground"
                        >
                            <component :is="tile.icon" class="size-5" />
                        </div>
                        <ArrowUpRight
                            class="size-5 text-muted-foreground transition-colors group-hover:text-foreground"
                        />
                    </div>
                    <div class="flex flex-col gap-1">
                        <h3 class="text-lg font-semibold">
                            {{ tile.title }}
                        </h3>
                        <p class="text-sm text-muted-foreground">
                            {{ tile.description }}
                        </p>
                    </div>
                </Card>
            </Link>
        </div>
    </div>
</template>
