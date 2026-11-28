<script setup lang="ts">
import { CircleCheck, LoaderCircle, TriangleAlert } from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import type { BadgeVariants } from '@/components/ui/badge';

export type ProvisionStatus = 'ready' | 'pending' | 'provisioning' | 'failed';

type State = {
    label: string;
    variant: BadgeVariants['variant'];
    icon: Component;
    spin: boolean;
};

const props = withDefaults(
    defineProps<{
        status: ProvisionStatus;
        error?: string | null;
        exists: boolean;
        /**
         * Render a quiet "Rendben" badge for a healthy project instead of
         * nothing — the detail page wants a state, the list does not.
         */
        showHealthy?: boolean;
    }>(),
    { error: null, showHealthy: false },
);

const state = computed<State | null>(() => {
    if (props.status === 'failed') {
        return {
            label: 'Létrehozás sikertelen',
            variant: 'destructive',
            icon: TriangleAlert,
            spin: false,
        };
    }

    if (props.status === 'pending' || props.status === 'provisioning') {
        return {
            label: 'Létrehozás folyamatban',
            variant: 'secondary',
            icon: LoaderCircle,
            spin: true,
        };
    }

    if (!props.exists) {
        return {
            label: 'Hiányzó mappa',
            variant: 'destructive',
            icon: TriangleAlert,
            spin: false,
        };
    }

    return props.showHealthy
        ? {
              label: 'Rendben',
              variant: 'outline',
              icon: CircleCheck,
              spin: false,
          }
        : null;
});
</script>

<template>
    <Badge
        v-if="state"
        :variant="state.variant"
        :title="status === 'failed' ? (error ?? undefined) : undefined"
    >
        <component
            :is="state.icon"
            :class="state.spin ? 'animate-spin' : undefined"
        />
        {{ state.label }}
    </Badge>
    <span v-else class="text-muted-foreground">—</span>
</template>
