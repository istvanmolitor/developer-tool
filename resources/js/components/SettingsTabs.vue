<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Gauge, ScrollText, SlidersHorizontal, Wallet } from '@lucide/vue';
import { computed } from 'vue';
import appSettings from '@/routes/app-settings';
import promptRoutes from '@/routes/prompts';

const page = usePage();

const items = computed(() => [
    {
        title: 'Futtatás',
        icon: SlidersHorizontal,
        href: appSettings.edit().url,
        component: 'AppSettings/Running',
    },
    {
        title: 'Költségkeret',
        icon: Wallet,
        href: appSettings.costs.edit().url,
        component: 'AppSettings/Costs',
    },
    {
        title: 'Claude fiók',
        icon: Gauge,
        href: appSettings.claude().url,
        component: 'AppSettings/Claude',
    },
    {
        title: 'Promptok',
        icon: ScrollText,
        href: promptRoutes.index().url,
        // The prompt editor is reached from this list, so keep the tab active there too.
        component: 'Prompts/Index',
        also: ['Prompts/Edit'],
    },
]);

function isActive(item: { component: string; also?: string[] }): boolean {
    return [item.component, ...(item.also ?? [])].some(
        (component) =>
            page.component === component ||
            page.component.startsWith(`${component}/`),
    );
}
</script>

<template>
    <nav class="flex items-center gap-1 border-b" aria-label="Beállítások">
        <Link
            v-for="item in items"
            :key="item.component"
            :href="item.href"
            :aria-current="isActive(item) ? 'page' : undefined"
            class="-mb-px flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium transition-colors"
            :class="
                isActive(item)
                    ? 'border-primary text-foreground'
                    : 'border-transparent text-muted-foreground hover:text-foreground'
            "
        >
            <component :is="item.icon" class="size-4" />
            {{ item.title }}
        </Link>
    </nav>
</template>
