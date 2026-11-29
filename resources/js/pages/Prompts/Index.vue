<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Pencil } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import promptRoutes from '@/routes/prompts';

type Prompt = {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    updated_at: string | null;
};

defineProps<{
    prompts: Prompt[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Promptok', href: promptRoutes.index().url }],
    },
});

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : '—';
}
</script>

<template>
    <Head title="Promptok" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="Promptok"
            description="Az agenteknek küldött szövegek. A kód a slug alapján kéri ki őket, ezért a promptok csak szerkeszthetők — újat felvenni vagy törölni itt nem lehet."
        />

        <Table>
            <TableHeader>
                <TableRow class="hover:bg-transparent">
                    <TableHead>Név</TableHead>
                    <TableHead>Slug</TableHead>
                    <TableHead>Mire való</TableHead>
                    <TableHead class="whitespace-nowrap">Módosítva</TableHead>
                    <TableHead class="text-right">
                        <span class="sr-only">Műveletek</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableEmpty v-if="prompts.length === 0" :colspan="5">
                    Nincs egyetlen prompt sem. Futtasd a PromptSeeder seedert.
                </TableEmpty>
                <TableRow v-for="prompt in prompts" :key="prompt.id">
                    <TableCell class="align-top">
                        <Link
                            :href="promptRoutes.edit(prompt.slug).url"
                            class="font-medium underline-offset-4 hover:underline"
                            >{{ prompt.name }}</Link
                        >
                    </TableCell>
                    <TableCell class="align-top">
                        <code
                            class="rounded bg-muted px-1.5 py-0.5 text-xs break-all"
                            >{{ prompt.slug }}</code
                        >
                    </TableCell>
                    <TableCell
                        class="max-w-xl align-top text-sm text-muted-foreground"
                    >
                        {{ prompt.description || '—' }}
                    </TableCell>
                    <TableCell
                        class="align-top whitespace-nowrap text-muted-foreground"
                    >
                        {{ formatDate(prompt.updated_at) }}
                    </TableCell>
                    <TableCell class="align-top">
                        <div class="flex items-center justify-end">
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-8"
                                as-child
                            >
                                <Link
                                    :href="promptRoutes.edit(prompt.slug).url"
                                    :aria-label="`${prompt.name} szerkesztése`"
                                    title="Szerkesztés"
                                >
                                    <Pencil class="size-4" />
                                </Link>
                            </Button>
                        </div>
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>
    </div>
</template>
