<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    BookOpenCheck,
    Check,
    Download,
    Inbox,
    Paperclip,
    Reply as ReplyIcon,
    Trash2,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import MailboxController from '@/actions/App/Http/Controllers/MailboxController';
import FilterSelect from '@/components/FilterSelect.vue';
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
    agent: { id: number; name: string } | null;
    project: { id: number; name: string } | null;
};

type Attachment = {
    id: number;
    filename: string;
};

type Reply = {
    id: number;
    status: 'draft' | 'sent' | 'failed';
};

type IncomingEmail = {
    id: number;
    from_address: string | null;
    from_name: string | null;
    subject: string | null;
    received_at: string | null;
    read_at: string | null;
    attachments: Attachment[];
    replies: Reply[];
};

const props = defineProps<{
    mailbox: Mailbox;
    incomingEmails: Paginator & { data: IncomingEmail[] };
    incomingEmailsCount: number;
    unreadEmailsCount: number;
    outgoingEmailsCount: number;
    mailAddressIds: Record<string, number>;
    filters: { q: string; read: string | null };
    search_degraded: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Postafiókok', href: mailboxes.index().url }],
    },
});

const { filters, isFiltered } = useListFilters({ ...props.filters });
const { confirm } = useConfirm();

const readOptions = [
    { value: 'unread', label: 'Olvasatlan' },
    { value: 'read', label: 'Olvasott' },
];

const fetching = ref(false);
const deletingAll = ref(false);
const readingEmailId = ref<number | null>(null);

const canAgentRead = computed(
    () => props.mailbox.agent !== null && props.mailbox.project !== null,
);

/**
 * The message in the sender's conversation: opening a row scrolls that thread
 * to this mail and highlights it, instead of expanding the row in place.
 */
function messageUrl(email: IncomingEmail): string | null {
    if (!email.from_address) {
        return null;
    }

    const id = props.mailAddressIds[email.from_address.toLowerCase()];

    return id ? `${mailAddresses.show(id).url}#msg-in-${email.id}` : null;
}

function hasPendingReply(email: IncomingEmail): boolean {
    return email.replies.some((reply) => reply.status !== 'sent');
}

function fetchMail(): void {
    router.post(
        mailboxes.fetch(props.mailbox.id).url,
        {},
        {
            preserveScroll: true,
            onStart: () => (fetching.value = true),
            onFinish: () => (fetching.value = false),
        },
    );
}

/**
 * Hand the message to the mailbox's agent: it receives it as a prompt on the mailbox's project.
 */
function sendToAgent(email: IncomingEmail): void {
    router.post(
        mailboxes.emails.read({
            mailbox: props.mailbox.id,
            incomingEmail: email.id,
        }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (readingEmailId.value = email.id),
            onFinish: () => (readingEmailId.value = null),
        },
    );
}

async function destroyEmail(email: IncomingEmail): Promise<void> {
    const confirmed = await confirm({
        title: 'Törlöd a levelet?',
        description: `A(z) „${email.subject || '(nincs tárgy)'}” levél a postafiókból és a levelezőszerverről is véglegesen törlődik.`,
    });

    if (!confirmed) {
        return;
    }

    router.delete(
        mailboxes.emails.destroy({
            mailbox: props.mailbox.id,
            incomingEmail: email.id,
        }).url,
        { preserveScroll: true },
    );
}

/**
 * Empty the whole mailbox: every incoming message goes from the mailbox and the
 * levelezőszerver alike. Guarded by a confirmation because it cannot be undone.
 */
async function destroyAll(): Promise<void> {
    const confirmed = await confirm({
        title: 'Törlöd az összes levelet?',
        description: `A postafiók mind a(z) ${props.incomingEmailsCount} bejövő levele véglegesen törlődik a postafiókból és a levelezőszerverről is. Ez a művelet nem vonható vissza.`,
    });

    if (!confirmed) {
        return;
    }

    router.delete(MailboxController.destroyIncoming(props.mailbox.id).url, {
        preserveScroll: true,
        onStart: () => (deletingAll.value = true),
        onFinish: () => (deletingAll.value = false),
    });
}

function formatDate(value: string | null): string {
    return value ? new Date(value).toLocaleString('hu-HU') : '—';
}
</script>

<template>
    <Head :title="`Bejövő — ${mailbox.name}`" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading title="Bejövő levelek" :description="mailbox.name" />
            <div class="flex flex-wrap items-center gap-2">
                <Button
                    v-if="incomingEmailsCount > 0"
                    size="sm"
                    variant="outline"
                    class="text-destructive hover:text-destructive"
                    :disabled="deletingAll"
                    @click="destroyAll"
                >
                    <Trash2 class="size-4" />
                    {{ deletingAll ? 'Törlés…' : 'Postafiók kiürítése' }}
                </Button>
                <Button size="sm" :disabled="fetching" @click="fetchMail">
                    <Download class="size-4" />
                    {{ fetching ? 'Letöltés…' : 'Levelek letöltése' }}
                </Button>
            </div>
        </div>

        <MailboxTabs
            :mailbox-id="mailbox.id"
            active="incoming"
            :incoming-count="incomingEmailsCount"
            :unread-count="unreadEmailsCount"
            :outgoing-count="outgoingEmailsCount"
        />

        <p v-if="!canAgentRead" class="text-sm text-muted-foreground">
            Ahhoz, hogy az agent elolvashassa a leveleket, állíts be agentet és
            projektet a postafiók
            <Link
                :href="mailboxes.edit(mailbox.id).url"
                class="font-medium underline"
                >szerkesztésénél</Link
            >.
        </p>

        <div class="flex flex-wrap items-center gap-2">
            <ListSearchInput
                v-model="filters.q"
                placeholder="Keresés a levelekben…"
            />
            <FilterSelect
                v-model="filters.read"
                :options="readOptions"
                all-label="Minden levél"
                label="Olvasottság"
            />
        </div>

        <SearchUnavailableAlert v-if="search_degraded" />

        <div
            v-if="incomingEmails.data.length === 0"
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            <Inbox class="mx-auto mb-2 size-6" />
            {{
                isFiltered()
                    ? 'Nincs a szűrésnek megfelelő levél.'
                    : 'Még nincs letöltött levél.'
            }}
        </div>

        <Table v-else>
            <TableHeader>
                <TableRow class="hover:bg-transparent">
                    <TableHead class="w-8">
                        <span class="sr-only">Olvasottság</span>
                    </TableHead>
                    <TableHead class="sm:w-56">Feladó</TableHead>
                    <TableHead>Tárgy</TableHead>
                    <TableHead class="w-20">
                        <span class="sr-only">Csatolmány</span>
                    </TableHead>
                    <TableHead class="w-44">Érkezett</TableHead>
                    <TableHead class="w-20 text-right">
                        <span class="sr-only">Műveletek</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow
                    v-for="email in incomingEmails.data"
                    :id="`email-${email.id}`"
                    :key="email.id"
                >
                    <TableCell>
                        <span
                            class="flex size-3.5 items-center justify-center"
                            :title="email.read_at ? 'Olvasott' : 'Olvasatlan'"
                        >
                            <Check
                                v-if="email.read_at"
                                class="size-3.5 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <span
                                v-else
                                class="size-2 rounded-full bg-primary"
                                aria-hidden="true"
                            />
                            <span class="sr-only">{{
                                email.read_at ? 'Olvasott' : 'Olvasatlan'
                            }}</span>
                        </span>
                    </TableCell>
                    <TableCell
                        class="max-w-56 truncate"
                        :class="
                            email.read_at
                                ? 'text-muted-foreground'
                                : 'font-semibold'
                        "
                    >
                        {{ email.from_name || email.from_address || '—' }}
                    </TableCell>
                    <TableCell class="max-w-0">
                        <div class="flex items-center gap-2">
                            <Link
                                v-if="messageUrl(email)"
                                :href="messageUrl(email)!"
                                class="truncate underline-offset-4 hover:underline"
                                :class="{ 'font-semibold': !email.read_at }"
                                :title="email.subject || '(nincs tárgy)'"
                                >{{ email.subject || '(nincs tárgy)' }}
                                <span v-if="!email.read_at" class="sr-only"
                                    >(az agent még nem olvasta)</span
                                ></Link
                            >
                            <span
                                v-else
                                class="truncate"
                                :class="{ 'font-semibold': !email.read_at }"
                                >{{ email.subject || '(nincs tárgy)' }}</span
                            >
                            <Badge
                                v-if="hasPendingReply(email)"
                                variant="outline"
                                class="shrink-0 gap-1"
                            >
                                <ReplyIcon class="size-3" aria-hidden="true" />
                                Válasz vár
                            </Badge>
                        </div>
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
                        {{ formatDate(email.received_at) }}
                    </TableCell>
                    <TableCell>
                        <div class="flex items-center justify-end gap-1">
                            <Button
                                v-if="!email.read_at"
                                variant="ghost"
                                size="icon"
                                class="size-8 text-muted-foreground hover:text-primary"
                                :disabled="
                                    !canAgentRead || readingEmailId === email.id
                                "
                                :aria-label="`„${email.subject || '(nincs tárgy)'}” levél elolvastatása az agenttel`"
                                :title="
                                    canAgentRead
                                        ? `Olvassa el ${mailbox.agent?.name} a(z) ${mailbox.project?.name} projekten`
                                        : 'Előbb állíts be agentet és projektet a postafióknál'
                                "
                                @click="sendToAgent(email)"
                            >
                                <BookOpenCheck class="size-3.5" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-8 text-muted-foreground hover:text-destructive"
                                :aria-label="`„${email.subject || '(nincs tárgy)'}” levél törlése`"
                                title="Levél törlése"
                                @click="destroyEmail(email)"
                            >
                                <Trash2 class="size-3.5" />
                            </Button>
                        </div>
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>

        <PaginationBar :paginator="incomingEmails" noun="levél" />
    </div>
</template>
