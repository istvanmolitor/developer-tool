<script setup lang="ts">
import { CardAction, CardHeader, CardTitle } from '@/components/ui/card';

defineProps<{
    title: string;
}>();
</script>

<template>
    <CardHeader
        class="flex h-12 flex-row items-center justify-between gap-2 border-b py-0 [.border-b]:pb-0"
    >
        <CardTitle class="flex min-w-0 items-center gap-2 text-base">
            <slot name="icon" />
            <span class="truncate">{{ title }}</span>
        </CardTitle>
        <CardAction v-if="$slots.action" class="shrink-0 self-center">
            <slot name="action" />
        </CardAction>
    </CardHeader>
</template>
