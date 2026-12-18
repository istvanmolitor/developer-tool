<script setup lang="ts">
import type { Component } from "vue";

defineProps<{
    label: string;
    value: string | number;
    hint?: string;
    icon?: Component;
}>();
</script>

<template>
    <div class="rounded-xl border bg-card p-4">
        <div class="flex items-center justify-between gap-2">
            <p class="text-sm text-muted-foreground">{{ label }}</p>
            <component
                :is="icon"
                v-if="icon"
                class="size-4 shrink-0 text-muted-foreground"
            />
        </div>
        <p class="mt-1 text-2xl font-semibold tabular-nums">{{ value }}</p>
        <p v-if="hint" class="mt-0.5 text-xs text-muted-foreground">
            {{ hint }}
        </p>
    </div>
</template>
