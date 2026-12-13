<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Layers, Pencil, Plus, Trash2 } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { useConfirm } from '@/composables/useConfirm';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import projects from '@/routes/projects';
import stackRoutes from '@/routes/stacks';

type Stack = {
    id: number;
    name: string;
    backend: string | null;
    frontend: string | null;
    database: string | null;
    testing: string | null;
    infra: string | null;
    projects_count: number;
};

defineProps<{
    stacks: Stack[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Projektek', href: projects.index().url },
            { title: 'Stackek', href: stackRoutes.index().url },
        ],
    },
});

const { confirm } = useConfirm();

/** The filled-in layer labels of a stack, for the compact summary column. */
function layers(stack: Stack): string[] {
    return [
        stack.backend,
        stack.frontend,
        stack.database,
        stack.testing,
        stack.infra,
    ].filter((value): value is string => !!value && value.trim() !== '');
}

async function destroy(stack: Stack): Promise<void> {
    const confirmed = await confirm({
        title: 'Törlöd a stacket?',
        description:
            stack.projects_count > 0
                ? `A(z) „${stack.name}” stack ${stack.projects_count} projektről leválik (a projektek megmaradnak).`
                : `A(z) „${stack.name}” stack véglegesen törlődik.`,
    });

    if (!confirmed) {
        return;
    }

    router.delete(stackRoutes.destroy(stack.id).url, { preserveScroll: true });
}
</script>

<template>
    <Head title="Stackek" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Stackek"
                description="Újrahasználható technológiai stack-presetek, amelyeket projektekhez rendelhetsz."
            />
            <Button as-child>
                <Link :href="stackRoutes.create().url">
                    <Plus class="size-4" />
                    Új stack
                </Link>
            </Button>
        </div>

        <div
            v-if="stacks.length === 0"
            class="rounded-xl border border-dashed p-10 text-center"
        >
            <Layers class="mx-auto mb-3 size-8 text-muted-foreground" />
            <p class="font-medium">Még nincsenek stackek</p>
            <p class="mt-1 text-sm text-muted-foreground">
                Hozz létre egyet az
                <Link :href="stackRoutes.create().url" class="font-medium underline"
                    >Új stack</Link
                >
                gombbal, majd rendeld hozzá a projektjeidhez.
            </p>
        </div>

        <Table v-else>
            <TableHeader>
                <TableRow class="hover:bg-transparent">
                    <TableHead>Név</TableHead>
                    <TableHead>Rétegek</TableHead>
                    <TableHead class="text-right">Projektek</TableHead>
                    <TableHead class="text-right">
                        <span class="sr-only">Műveletek</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow v-for="stack in stacks" :key="stack.id">
                    <TableCell>
                        <div class="flex items-center gap-2">
                            <Layers
                                class="size-4 shrink-0 text-muted-foreground"
                            />
                            <Link
                                :href="stackRoutes.edit(stack.id).url"
                                class="font-medium underline-offset-4 hover:underline"
                                >{{ stack.name }}</Link
                            >
                        </div>
                    </TableCell>
                    <TableCell>
                        <div class="flex flex-wrap gap-1">
                            <Badge
                                v-for="layer in layers(stack)"
                                :key="layer"
                                variant="secondary"
                                class="font-normal"
                                >{{ layer }}</Badge
                            >
                            <span
                                v-if="layers(stack).length === 0"
                                class="text-sm text-muted-foreground"
                                >—</span
                            >
                        </div>
                    </TableCell>
                    <TableCell class="text-right tabular-nums">
                        {{ stack.projects_count }}
                    </TableCell>
                    <TableCell>
                        <div class="flex items-center justify-end gap-1">
                            <Button variant="ghost" size="icon-sm" as-child>
                                <Link
                                    :href="stackRoutes.edit(stack.id).url"
                                    :title="`${stack.name} szerkesztése`"
                                    :aria-label="`${stack.name} szerkesztése`"
                                >
                                    <Pencil class="size-4" />
                                </Link>
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :title="`${stack.name} törlése`"
                                :aria-label="`${stack.name} törlése`"
                                @click="destroy(stack)"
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
