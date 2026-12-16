<script setup lang="ts">
import { ArrowRight, Send } from '@lucide/vue';
import MarkdownMessage from '@/components/MarkdownMessage.vue';

export type TaskMessage = {
    id: number;
    task_id: number | null;
    from: string | null;
    to: string;
    body: string;
    is_read: boolean;
    read_at: string | null;
    created_at: string | null;
};

defineProps<{
    messages: TaskMessage[];
}>();

function formatDateTime(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : '—';
}
</script>

<template>
    <ul
        v-if="messages.length > 0"
        class="flex flex-col divide-y rounded-xl border border-primary/30 bg-primary/5"
    >
        <li
            v-for="message in messages"
            :id="`message-${message.id}`"
            :key="message.id"
            class="flex flex-col gap-2 p-4 text-sm"
        >
            <div
                class="flex flex-wrap items-center gap-x-3 gap-y-1 text-muted-foreground"
            >
                <span
                    class="flex items-center gap-1.5 font-medium text-foreground"
                >
                    <Send class="size-4 text-primary" />
                    {{ message.from ?? 'Törölt agent' }}
                    <ArrowRight class="size-3.5 text-muted-foreground" />
                    {{ message.to }}
                </span>
                <span>{{ formatDateTime(message.created_at) }}</span>
                <span class="text-xs text-primary/80">átadó üzenet</span>
            </div>
            <MarkdownMessage class="text-foreground" :content="message.body" />
        </li>
    </ul>
    <p v-else class="text-sm text-muted-foreground">
        Nincs átadó üzenet ennél a feladatnál.
    </p>
</template>
