<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';

export type Paginator = {
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

const props = withDefaults(
    defineProps<{ paginator: Paginator; noun?: string; numbered?: boolean }>(),
    {
        noun: 'találat',
        numbered: false,
    },
);

// A windowed list of page numbers (with ellipses) for the numbered pager:
// always the first and last page, plus the current page and its neighbours.
const pageItems = computed<(number | 'ellipsis')[]>(() => {
    const { current_page: current, last_page: last } = props.paginator;
    if (last <= 1) return [];

    const wanted = new Set<number>([1, last]);
    for (let page = current - 1; page <= current + 1; page++) {
        if (page >= 1 && page <= last) wanted.add(page);
    }

    const items: (number | 'ellipsis')[] = [];
    let previous = 0;
    for (const page of [...wanted].sort((a, b) => a - b)) {
        if (previous && page - previous > 1) items.push('ellipsis');
        items.push(page);
        previous = page;
    }
    return items;
});

// Build the URL for a given page by swapping the `page` query param on an
// existing page URL — keeps every other filter in the query string intact.
function urlForPage(page: number): string | null {
    const reference = props.paginator.next_page_url ?? props.paginator.prev_page_url;
    if (!reference) return null;

    const url = new URL(reference, 'http://localhost');
    url.searchParams.set('page', String(page));
    return url.pathname + url.search;
}
</script>

<template>
    <div
        class="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground"
    >
        <span>
            {{ paginator.total }} {{ noun }}
            <template v-if="paginator.last_page > 1">
                · {{ paginator.current_page }} / {{ paginator.last_page }}
                oldal
            </template>
        </span>
        <div v-if="paginator.last_page > 1" class="flex items-center gap-1">
            <Button
                variant="outline"
                size="sm"
                :disabled="!paginator.prev_page_url"
                :as-child="!!paginator.prev_page_url"
            >
                <Link
                    v-if="paginator.prev_page_url"
                    :href="paginator.prev_page_url"
                    preserve-state
                >
                    <ChevronLeft class="size-4" /> Előző
                </Link>
                <template v-else>
                    <ChevronLeft class="size-4" /> Előző
                </template>
            </Button>

            <template v-if="numbered">
                <template v-for="(item, index) in pageItems">
                    <span
                        v-if="item === 'ellipsis'"
                        :key="`ellipsis-${index}`"
                        class="px-1 text-muted-foreground select-none"
                    >
                        …
                    </span>
                    <Button
                        v-else
                        :key="`page-${item}`"
                        size="sm"
                        class="min-w-9 tabular-nums"
                        :variant="
                            item === paginator.current_page
                                ? 'default'
                                : 'outline'
                        "
                        :disabled="item === paginator.current_page"
                        :as-child="item !== paginator.current_page"
                        :aria-current="
                            item === paginator.current_page ? 'page' : undefined
                        "
                    >
                        <Link
                            v-if="item !== paginator.current_page"
                            :href="urlForPage(item) ?? ''"
                            preserve-state
                        >
                            {{ item }}
                        </Link>
                        <template v-else>{{ item }}</template>
                    </Button>
                </template>
            </template>

            <Button
                variant="outline"
                size="sm"
                :disabled="!paginator.next_page_url"
                :as-child="!!paginator.next_page_url"
            >
                <Link
                    v-if="paginator.next_page_url"
                    :href="paginator.next_page_url"
                    preserve-state
                >
                    Következő <ChevronRight class="size-4" />
                </Link>
                <template v-else>
                    Következő <ChevronRight class="size-4" />
                </template>
            </Button>
        </div>
    </div>
</template>
