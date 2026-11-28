<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Check,
    Paperclip,
    Reply as ReplyIcon,
    Send,
    SendHorizontal,
    SquarePen,
    Trash2,
} from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import ListSearchInput from '@/components/ListSearchInput.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import type { Paginator } from '@/components/PaginationBar.vue';
import SearchUnavailableAlert from '@/components/SearchUnavailableAlert.vue';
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
import { useConfirm } from '@/composables/useConfirm';
import { useListFilters } from '@/composables/useListFilters';
import mailAddresses from '@/routes/mail-addresses';
import mailboxes from '@/routes/mailboxes';
import MailboxTabs from './MailboxTabs.vue';

type Mailbox = {
    id: number;
    name: string;
    email: string;
};

type Attachment = {
    id: number;
    filename: string;
};

type OutgoingEmail = {
    id: number;
    incoming_email_id: number | null;
    to: string[];
    subject: string | null;
    status: 'draft' | 'sent' | 'failed';
    sent_at: string | null;
    created_at: string;
    attachments: Attachment[];
};

const props = defineProps<{
    mailbox: Mailbox;
    outgoingEmails: Paginator & { data: OutgoingEmail[] };
    incomingEmailsCount: number;
    unreadEmailsCount: number;
    outgoingEmailsCount: number;
    mailAddressIds: Record<string, number>;
    filters: { q: string };
    search_degraded: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Postafiókok', href: mailboxes.index().url }],
    },
});

const { filters, isFiltered } = useListFilters({ ...props.filters });

const { confirm } = useConfirm();

const sendingOutgoingId = ref<number | null>(null);

const statusLabels: Record<OutgoingEmail['status'], string> = {
    draft: 'Piszkozat — jóváhagyásra vár',
    sent: 'Elküldve',
    failed: 'A küldés nem sikerült',
};

/**
 * The message in the recipient's conversation: opening a row scrolls that
 * thread to this mail and highlights it, instead of expanding the row in place.
 */
function messageUrl(email: OutgoingEmail): string | null {
    const recipient = email.to[0];

    if (!recipient) {
        return null;
    }

    const id = props.mailAddressIds[recipient.toLowerCase()];

    return id ? `${mailAddresses.show(id).url}#msg-out-${email.id}` : null;
}

/**
 * Send (or retry) an outgoing message that is still a draft or failed — e.g. a
 * mail the agent composed while automatic sending was off.
 */
function sendOutgoing(email: OutgoingEmail): void {
    router.post(
        mailboxes.replies.send({
            mailbox: props.mailbox.id,
            outgoingEmail: email.id,
        }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (sendingOutgoingId.value = email.id),
            onFinish: () => (sendingOutgoingId.value = null),
        },
    );
}

async function discardOutgoing(email: OutgoingEmail): Promise<void> {
    const confirmed = await confirm({
        title: 'Elveted a levelet?',
        description: `A(z) „${email.subject || '(nincs tárgy)'}” levél törlődik, és nem megy ki a címzettnek.`,
        confirmLabel: 'Elvetés',
    });

    if (!confirmed) {
        return;
    }

    router.delete(
        mailboxes.replies.destroy({
            mailbox: props.mailbox.id,
            outgoingEmail: email.id,
        }).url,
        { preserveScroll: true },
    );
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : '—';
}
</script>

<template>
    <Head :title="`Kimenő — ${mailbox.name}`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading title="Kimenő levelek" :description="mailbox.name" />
            <Button size="sm" as-child>
                <Link :href="mailboxes.compose(mailbox.id).url">
                    <SquarePen class="size-4" />
                    Új levél
                </Link>
            </Button>
        </div>

        <MailboxTabs
            :mailbox-id="mailbox.id"
            active="outgoing"
            :incoming-count="incomingEmailsCount"
            :unread-count="unreadEmailsCount"
            :outgoing-count="outgoingEmailsCount"
        />

        <ListSearchInput
            v-model="filters.q"
            placeholder="Keresés a levelekben…"
        />

        <SearchUnavailableAlert v-if="search_degraded" />

        <div
            v-if="outgoingEmails.data.length === 0"
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            <SendHorizontal class="mx-auto mb-2 size-6" />
            {{
                isFiltered()
                    ? 'Nincs a szűrésnek megfelelő levél.'
                    : 'Még nincs kimenő levél.'
            }}
        </div>

        <Table v-else>
            <TableHeader>
                <TableRow class="hover:bg-transparent">
                    <TableHead class="sm:w-56">Címzett</TableHead>
                    <TableHead>Tárgy</TableHead>
                    <TableHead class="w-48">Állapot</TableHead>
                    <TableHead class="w-20">
                        <span class="sr-only">Csatolmány</span>
                    </TableHead>
                    <TableHead class="w-44">Dátum</TableHead>
                    <TableHead class="w-20 text-right">
                        <span class="sr-only">Műveletek</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow
                    v-for="email in outgoingEmails.data"
                    :id="`outgoing-${email.id}`"
                    :key="email.id"
                >
                    <TableCell class="max-w-56 text-muted-foreground">
                        <span class="flex items-center gap-2">
                            <ReplyIcon
                                v-if="email.incoming_email_id"
                                class="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            <span class="truncate">{{
                                email.to.join(', ') || '—'
                            }}</span>
                        </span>
                    </TableCell>
                    <TableCell class="max-w-0">
                        <Link
                            v-if="messageUrl(email)"
                            :href="messageUrl(email)!"
                            class="block truncate underline-offset-4 hover:underline"
                            :title="email.subject || '(nincs tárgy)'"
                            >{{ email.subject || '(nincs tárgy)' }}</Link
                        >
                        <span v-else class="block truncate">{{
                            email.subject || '(nincs tárgy)'
                        }}</span>
                    </TableCell>
                    <TableCell>
                        <span
                            v-if="email.status === 'sent'"
                            class="flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <Check class="size-4" aria-hidden="true" />
                            {{ statusLabels.sent }}
                        </span>
                        <Badge
                            v-else
                            :variant="
                                email.status === 'failed'
                                    ? 'destructive'
                                    : 'outline'
                            "
                            >{{ statusLabels[email.status] }}</Badge
                        >
                    </TableCell>
                    <TableCell class="text-xs text-muted-foreground">
                        <span
                            v-if="email.attachments.length > 0"
                            class="flex items-center gap-0.5"
                            :title="`${email.attachments.length} csatolmány`"
                        >
                            <Paperclip class="size-3.5" aria-hidden="true" />
                            <span class="sr-only">Csatolmány:</span>
                            {{ email.attachments.length }}
                        </span>
                    </TableCell>
                    <TableCell
                        class="text-xs whitespace-nowrap text-muted-foreground"
                    >
                        {{ formatDate(email.sent_at || email.created_at) }}
                    </TableCell>
                    <TableCell>
                        <div class="flex items-center justify-end gap-1">
                            <template v-if="email.status !== 'sent'">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="size-8 text-muted-foreground hover:text-primary"
                                    :disabled="sendingOutgoingId === email.id"
                                    :aria-label="`„${email.subject || '(nincs tárgy)'}” levél küldése`"
                                    :title="
                                        email.status === 'failed'
                                            ? 'Újraküldés'
                                            : 'Küldés'
                                    "
                                    @click="sendOutgoing(email)"
                                >
                                    <Send class="size-3.5" />
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="size-8 text-muted-foreground hover:text-destructive"
                                    :aria-label="`„${email.subject || '(nincs tárgy)'}” levél elvetése`"
                                    title="Levél elvetése"
                                    @click="discardOutgoing(email)"
                                >
                                    <Trash2 class="size-3.5" />
                                </Button>
                            </template>
                        </div>
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>

        <PaginationBar :paginator="outgoingEmails" noun="levél" />
    </div>
</template>
