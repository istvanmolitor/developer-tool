<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    BookOpenCheck,
    Inbox,
    Paperclip,
    Pencil,
    Send,
    Trash2,
} from '@lucide/vue';
import { nextTick, onMounted, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useConfirm } from '@/composables/useConfirm';
import mailAddresses from '@/routes/mail-addresses';
import mailboxes from '@/routes/mailboxes';

type MailAddress = {
    id: number;
    mail: string;
    name: string | null;
    is_spam: boolean;
};

type Attachment = {
    id: number;
    filename: string;
    mime_type: string;
    size: number;
};

type ConversationMessage = {
    id: string;
    email_id: number;
    direction: 'incoming' | 'outgoing';
    subject: string | null;
    body: string | null;
    status: 'draft' | 'sent' | 'failed' | null;
    error: string | null;
    read_at: string | null;
    prompt_run: { id: number; status: string } | null;
    attachments: Attachment[];
    mailbox: { id: number; name: string; email: string } | null;
    date: string | null;
};

const props = defineProps<{
    mailAddress: MailAddress;
    conversation: ConversationMessage[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'E-mail címek', href: mailAddresses.index().url },
        ],
    },
});

const statusLabels: Record<'draft' | 'sent' | 'failed', string> = {
    draft: 'Piszkozat — jóváhagyásra vár',
    sent: 'Elküldve',
    failed: 'A küldés nem sikerült',
};

const promptRunStatusLabels: Record<string, string> = {
    pending: 'sorban áll',
    running: 'fut',
    completed: 'kész',
    failed: 'sikertelen',
};

/** The message the list linked to, highlighted so it is findable in a long thread. */
const { confirm } = useConfirm();

const focusedId = ref<string | null>(null);
const sendingId = ref<number | null>(null);

/**
 * A mail row links here with the message's anchor in the hash; bring it into
 * view once the thread is rendered, since the browser cannot scroll to a
 * fragment that did not exist at navigation time.
 */
onMounted(async () => {
    const hash = window.location.hash.replace(/^#/, '');

    if (
        hash === '' ||
        !props.conversation.some((m) => `msg-${m.id}` === hash)
    ) {
        return;
    }

    focusedId.value = hash.replace(/^msg-/, '');

    await nextTick();

    document
        .getElementById(hash)
        ?.scrollIntoView({ block: 'center', behavior: 'smooth' });
});

function attachmentUrl(
    message: ConversationMessage,
    attachment: Attachment,
): string | null {
    if (message.direction !== 'incoming' || !message.mailbox) {
        return null;
    }

    return mailboxes.emails.attachments.download({
        mailbox: message.mailbox.id,
        incomingEmail: message.email_id,
        attachment: attachment.id,
    }).url;
}

/**
 * Approve the message the agent composed: send it (or retry a failed send).
 */
function send(message: ConversationMessage): void {
    if (!message.mailbox) {
        return;
    }

    router.post(
        mailboxes.replies.send({
            mailbox: message.mailbox.id,
            outgoingEmail: message.email_id,
        }).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (sendingId.value = message.email_id),
            onFinish: () => (sendingId.value = null),
        },
    );
}

async function discard(message: ConversationMessage): Promise<void> {
    if (!message.mailbox) {
        return;
    }

    const confirmed = await confirm({
        title: 'Elveted a levelet?',
        description: `A(z) „${message.subject || '(nincs tárgy)'}” levél törlődik, és nem megy ki a címzettnek.`,
        confirmLabel: 'Elvetés',
    });

    if (!confirmed) {
        return;
    }

    router.delete(
        mailboxes.replies.destroy({
            mailbox: message.mailbox.id,
            outgoingEmail: message.email_id,
        }).url,
        { preserveScroll: true },
    );
}

function formatSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    const units = ['KB', 'MB', 'GB'];
    let size = bytes / 1024;
    let unit = 0;

    while (size >= 1024 && unit < units.length - 1) {
        size /= 1024;
        unit++;
    }

    return `${size.toLocaleString('hu-HU', { maximumFractionDigits: 1 })} ${units[unit]}`;
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : '—';
}
</script>

<template>
    <Head :title="`${mailAddress.mail} — üzenetváltás`" />

    <div class="mx-auto flex h-full w-full max-w-3xl flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="mailAddress.name || mailAddress.mail"
                :description="
                    mailAddress.name ? mailAddress.mail : 'Üzenetváltás'
                "
            />
            <div class="flex shrink-0 items-center gap-2">
                <Badge v-if="mailAddress.is_spam" variant="destructive"
                    >Spam</Badge
                >
                <Button variant="outline" size="sm" as-child>
                    <Link :href="mailAddresses.edit(mailAddress.id).url">
                        <Pencil class="size-4" />
                        Szerkesztés
                    </Link>
                </Button>
            </div>
        </div>

        <div
            v-if="conversation.length === 0"
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            <Inbox class="mx-auto mb-2 size-6" />
            Ezzel a címmel még nincs levélváltás.
        </div>

        <ol v-else class="flex flex-col gap-3">
            <li
                v-for="message in conversation"
                :id="`msg-${message.id}`"
                :key="message.id"
                class="flex scroll-mt-20"
                :class="
                    message.direction === 'outgoing'
                        ? 'justify-end'
                        : 'justify-start'
                "
            >
                <div
                    class="max-w-[85%] rounded-2xl border px-4 py-2.5 transition-shadow sm:max-w-[75%]"
                    :class="[
                        message.direction === 'outgoing'
                            ? 'rounded-br-sm bg-primary/10'
                            : 'rounded-bl-sm bg-muted',
                        focusedId === message.id
                            ? 'border-primary ring-2 ring-primary'
                            : '',
                    ]"
                    :aria-current="
                        focusedId === message.id ? 'true' : undefined
                    "
                >
                    <div
                        class="mb-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground"
                    >
                        <span class="font-medium text-foreground">
                            {{
                                message.direction === 'outgoing'
                                    ? message.mailbox?.name || 'Mi'
                                    : mailAddress.name || mailAddress.mail
                            }}
                        </span>
                        <Badge
                            v-if="message.status"
                            :variant="
                                message.status === 'failed'
                                    ? 'destructive'
                                    : message.status === 'sent'
                                      ? 'secondary'
                                      : 'outline'
                            "
                            >{{ statusLabels[message.status] }}</Badge
                        >
                        <span>{{ formatDate(message.date) }}</span>
                    </div>
                    <p class="text-sm font-medium">
                        {{ message.subject || '(nincs tárgy)' }}
                    </p>
                    <pre
                        class="mt-1 max-h-80 overflow-auto font-sans text-sm whitespace-pre-wrap"
                        >{{ message.body || '(nincs szöveges tartalom)' }}</pre>

                    <p
                        v-if="message.error"
                        class="mt-2 text-xs text-destructive"
                    >
                        {{ message.error }}
                    </p>

                    <ul
                        v-if="message.attachments.length > 0"
                        class="mt-2 flex flex-wrap gap-2"
                        aria-label="Csatolmányok"
                    >
                        <li
                            v-for="attachment in message.attachments"
                            :key="attachment.id"
                        >
                            <component
                                :is="
                                    attachmentUrl(message, attachment)
                                        ? 'a'
                                        : 'span'
                                "
                                :href="attachmentUrl(message, attachment)"
                                class="flex max-w-xs items-center gap-1.5 rounded-md border bg-card px-2 py-1 text-xs"
                                :class="
                                    attachmentUrl(message, attachment)
                                        ? 'hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none'
                                        : ''
                                "
                                :title="
                                    attachmentUrl(message, attachment)
                                        ? `${attachment.filename} letöltése`
                                        : attachment.filename
                                "
                            >
                                <Paperclip
                                    class="size-3.5 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <span class="truncate">{{
                                    attachment.filename
                                }}</span>
                                <span class="shrink-0 text-muted-foreground">{{
                                    formatSize(attachment.size)
                                }}</span>
                            </component>
                        </li>
                    </ul>

                    <p
                        v-if="message.read_at"
                        class="mt-2 flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground"
                    >
                        <BookOpenCheck
                            class="size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        Az agent elolvasta: {{ formatDate(message.read_at) }}
                        <template v-if="message.prompt_run">
                            · futás:
                            {{
                                promptRunStatusLabels[
                                    message.prompt_run.status
                                ] ?? message.prompt_run.status
                            }}
                        </template>
                    </p>

                    <div
                        v-if="
                            message.direction === 'outgoing' &&
                            message.status !== 'sent' &&
                            message.mailbox
                        "
                        class="mt-2 flex items-center justify-end gap-1"
                    >
                        <Button
                            size="sm"
                            :disabled="sendingId === message.email_id"
                            :title="
                                message.status === 'failed'
                                    ? 'Újraküldés'
                                    : 'Küldés'
                            "
                            @click="send(message)"
                        >
                            <Send class="size-3.5" />
                            {{
                                message.status === 'failed'
                                    ? 'Újraküldés'
                                    : 'Küldés'
                            }}
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            class="text-muted-foreground hover:text-destructive"
                            title="Levél elvetése"
                            @click="discard(message)"
                        >
                            <Trash2 class="size-3.5" />
                            Elvetés
                        </Button>
                    </div>

                    <p
                        v-if="message.mailbox"
                        class="mt-1 text-xs text-muted-foreground"
                    >
                        {{ message.mailbox.name }} ({{ message.mailbox.email }})
                    </p>
                </div>
            </li>
        </ol>
    </div>
</template>
