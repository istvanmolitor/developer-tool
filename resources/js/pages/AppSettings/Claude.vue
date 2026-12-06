<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CircleUser, Clock, Gauge, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import SettingsTabs from '@/components/SettingsTabs.vue';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { edit } from '@/routes/app-settings';

interface UsageWindow {
    key: string;
    label: string;
    description: string;
    used_percent: number;
    remaining_percent: number;
    severity: 'normal' | 'warning' | 'critical';
    resets_at: string | null;
    locked_reason: string | null;
}

interface BreakdownRow {
    label: string;
    percent_of_limit: number;
    share_percent: number;
}

interface ClaudeStatus {
    home: string;
    config_readable: boolean;
    logged_in: boolean;
    account: {
        email: string | null;
        name: string | null;
        plan: string | null;
        organization: string | null;
        role: string | null;
        extra_usage_enabled: boolean;
    } | null;
    windows: UsageWindow[];
    breakdown: BreakdownRow[];
    fetched_at: string | null;
    token_expired: boolean;
    needs_relogin: boolean;
    token_expires_at: string | null;
}

const props = defineProps<{ status: ClaudeStatus }>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Beállítások', href: edit().url }],
    },
});

// Tailwind classes per severity for the progress bar fill and the remaining-%
// headline. "normal" stays on the brand primary, warning turns amber, critical red.
const BAR_FILL: Record<UsageWindow['severity'], string> = {
    normal: 'bg-primary',
    warning: 'bg-amber-500',
    critical: 'bg-destructive',
};

function barFill(severity: UsageWindow['severity']): string {
    return BAR_FILL[severity];
}

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleString('hu-HU', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

// "még 3 ó 12 p" style countdown to a reset timestamp.
function countdown(iso: string | null): string | null {
    if (!iso) {
        return null;
    }

    const ms = new Date(iso).getTime() - Date.now();

    if (ms <= 0) {
        return 'most frissül';
    }

    const minutes = Math.floor(ms / 60000);
    const days = Math.floor(minutes / 1440);
    const hours = Math.floor((minutes % 1440) / 60);
    const mins = minutes % 60;

    if (days > 0) {
        return `még ${days} n ${hours} ó`;
    }

    if (hours > 0) {
        return `még ${hours} ó ${mins} p`;
    }

    return `még ${mins} p`;
}

// Relative "x perce / órája / napja" for the cache freshness note.
const fetchedAgo = computed<string | null>(() => {
    if (!props.status.fetched_at) {
        return null;
    }

    const ms = Date.now() - new Date(props.status.fetched_at).getTime();
    const minutes = Math.floor(ms / 60000);

    if (minutes < 1) {
        return 'épp most';
    }
    if (minutes < 60) {
        return `${minutes} perce`;
    }

    const hours = Math.floor(minutes / 60);
    if (hours < 24) {
        return `${hours} órája`;
    }

    return `${Math.floor(hours / 24)} napja`;
});
</script>

<template>
    <Head title="Claude fiók" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <Heading
            title="Claude fiók"
            description="A headless claude -p futtatásokhoz használt fiók és a megmaradt usage keret."
        />

        <SettingsTabs />

        <div class="max-w-2xl space-y-6 pt-2">
            <!-- Config exists but is not readable (e.g. rewritten root-owned 0600) -->
            <Card v-if="!status.config_readable">
                <CardContent class="flex items-start gap-3 py-4 text-sm">
                    <TriangleAlert class="mt-0.5 size-5 shrink-0 text-destructive" />
                    <div>
                        <p class="font-medium">A Claude config nem olvasható</p>
                        <p class="text-muted-foreground">
                            A(z)
                            <code class="rounded bg-muted px-1">{{ status.home }}/.claude.json</code>
                            létezik, de nincs olvasási jog rá (valószínűleg egy
                            root-ként futó folyamat írta felül). A megoldás:
                            <code class="rounded bg-muted px-1">chown 1000:1000</code>
                            a fájlra, és a claude-ot következetesen a sail (uid 1000)
                            felhasználóval futtatni.
                        </p>
                    </div>
                </CardContent>
            </Card>

            <!-- Not logged in -->
            <Card v-else-if="!status.logged_in">
                <CardContent class="flex items-start gap-3 py-4 text-sm">
                    <TriangleAlert class="mt-0.5 size-5 shrink-0 text-amber-500" />
                    <div>
                        <p class="font-medium">Nincs bejelentkezve Claude fiók</p>
                        <p class="text-muted-foreground">
                            A(z)
                            <code class="rounded bg-muted px-1">{{ status.home }}/.claude.json</code>
                            nem tartalmaz bejelentkezett fiókot. Jelentkezz be a
                            claude CLI-vel ebben a HOME könyvtárban.
                        </p>
                    </div>
                </CardContent>
            </Card>

            <template v-else>
                <!-- Session died: the token was wiped / never refreshed. A fresh
                     login is required; runs would fail auth and usage can't load. -->
                <Card v-if="status.needs_relogin" class="border-destructive/50">
                    <CardContent class="flex items-start gap-3 py-4 text-sm">
                        <TriangleAlert class="mt-0.5 size-5 shrink-0 text-destructive" />
                        <div class="space-y-2">
                            <p class="font-medium">
                                A Claude munkamenet lejárt — új bejelentkezés szükséges
                            </p>
                            <p class="text-muted-foreground">
                                A fiók be van jelentkezve, de a hozzáférési token
                                elveszett és nem volt frissíthető. Emiatt a usage keret
                                nem kérhető le, és a claude -p futtatások is auth hibát
                                kapnának. Jelentkezz be újra a konténerben a
                                <strong>sail</strong> felhasználóval, egy
                                <strong>valódi terminálban</strong> (nem a Claude Code
                                <code class="rounded bg-muted px-1">!</code> promptján
                                át — ahhoz terminál kell):
                            </p>
                            <pre class="overflow-x-auto rounded bg-muted px-2 py-1.5 text-xs"><code>docker compose exec -u sail laravel.test claude auth login</code></pre>
                            <p class="text-muted-foreground">
                                Kövesd a kiírt URL-t, engedélyezd a böngészőben, majd
                                illeszd vissza a kódot. Utána ellenőrizd:
                                <code class="rounded bg-muted px-1">claude auth status</code>.
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <!-- Token expired but still present: the next run refreshes it. -->
                <Card v-else-if="status.token_expired">
                    <CardContent class="flex items-start gap-3 py-4 text-sm">
                        <TriangleAlert class="mt-0.5 size-5 shrink-0 text-amber-500" />
                        <div class="space-y-1">
                            <p class="font-medium">A hozzáférési token lejárt</p>
                            <p class="text-muted-foreground">
                                A usage keret csak érvényes tokennel kérhető le. A
                                következő claude futtatás automatikusan frissíti a
                                tokent; ha a frissítés is elbukik, új bejelentkezés kell.
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <!-- Logged-in account -->
                <Card>
                    <CardHeader>
                        <CardTitle class="flex items-center gap-2">
                            <CircleUser class="size-5 text-muted-foreground" />
                            Bejelentkezett fiók
                        </CardTitle>
                        <CardDescription>
                            Ezzel a fiókkal futnak a claude -p promptok.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-muted-foreground">Név</span>
                            <span class="font-medium">{{ status.account?.name ?? '—' }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-muted-foreground">E-mail</span>
                            <span class="font-medium">{{ status.account?.email ?? '—' }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-muted-foreground">Csomag</span>
                            <Badge v-if="status.account?.plan" variant="ai">
                                {{ status.account.plan }}
                            </Badge>
                            <span v-else class="font-medium">—</span>
                        </div>
                        <div
                            v-if="status.account?.organization"
                            class="flex items-center justify-between gap-2"
                        >
                            <span class="text-muted-foreground">Szervezet</span>
                            <span class="font-medium">{{ status.account.organization }}</span>
                        </div>
                        <div
                            v-if="status.token_expires_at"
                            class="flex items-center justify-between gap-2"
                        >
                            <span class="text-muted-foreground">Token lejár</span>
                            <span class="font-medium">{{ formatDateTime(status.token_expires_at) }}</span>
                        </div>
                    </CardContent>
                </Card>

                <!-- Usage windows with progress bars -->
                <Card>
                    <CardHeader>
                        <CardTitle class="flex items-center gap-2">
                            <Gauge class="size-5 text-muted-foreground" />
                            Megmaradt keret
                        </CardTitle>
                        <CardDescription>
                            Előfizetési usage ablakok. A sáv a felhasznált részt
                            mutatja, a nagy szám a megmaradt keretet.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-6">
                        <p
                            v-if="status.windows.length === 0 && status.token_expired"
                            class="text-sm text-muted-foreground"
                        >
                            A usage keret nem kérhető le lejárt token mellett — lásd a
                            fenti figyelmeztetést.
                        </p>
                        <p
                            v-else-if="status.windows.length === 0"
                            class="text-sm text-muted-foreground"
                        >
                            Még nincs gyorsítótárazott usage adat. Az adat az első
                            claude futtatás után jelenik meg.
                        </p>

                        <div
                            v-for="window in status.windows"
                            :key="window.key"
                            class="space-y-2"
                        >
                            <div class="flex items-end justify-between gap-2">
                                <div>
                                    <p class="text-sm font-medium">{{ window.label }}</p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ window.description }}
                                    </p>
                                </div>
                                <div class="text-right">
                                    <p
                                        class="text-2xl font-semibold tabular-nums"
                                        :class="{
                                            'text-amber-600 dark:text-amber-500':
                                                window.severity === 'warning',
                                            'text-destructive':
                                                window.severity === 'critical',
                                        }"
                                    >
                                        {{ window.remaining_percent }}%
                                    </p>
                                    <p class="text-xs text-muted-foreground">szabad</p>
                                </div>
                            </div>

                            <div class="h-2.5 w-full overflow-hidden rounded-full bg-muted">
                                <div
                                    class="h-full rounded-full transition-all"
                                    :class="barFill(window.severity)"
                                    :style="{ width: `${window.used_percent}%` }"
                                />
                            </div>

                            <div class="flex items-center justify-between text-xs text-muted-foreground">
                                <span>{{ window.used_percent }}% felhasználva</span>
                                <span v-if="window.resets_at" class="flex items-center gap-1">
                                    <Clock class="size-3" />
                                    {{ countdown(window.resets_at) }}
                                    · {{ formatDateTime(window.resets_at) }}
                                </span>
                            </div>

                            <p
                                v-if="window.locked_reason"
                                class="text-xs font-medium text-destructive"
                            >
                                Zárolva: {{ window.locked_reason }}
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <!-- Weekly breakdown by surface -->
                <Card v-if="status.breakdown.length > 0">
                    <CardHeader>
                        <CardTitle>Heti keret megoszlása</CardTitle>
                        <CardDescription>
                            Melyik felület mennyit visz el a heti keretből.
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div
                            v-for="row in status.breakdown"
                            :key="row.label"
                            class="space-y-1.5"
                        >
                            <div class="flex items-center justify-between text-sm">
                                <span>{{ row.label }}</span>
                                <span class="tabular-nums text-muted-foreground">
                                    {{ row.percent_of_limit }}%
                                </span>
                            </div>
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                                <div
                                    class="h-full rounded-full bg-primary/70"
                                    :style="{ width: `${row.percent_of_limit}%` }"
                                />
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <p v-if="fetchedAgo" class="text-xs text-muted-foreground">
                    Az usage adatokat a claude CLI gyorsítótárazza; utolsó frissítés:
                    {{ fetchedAgo }} ({{ formatDateTime(status.fetched_at) }}).
                </p>
            </template>
        </div>
    </div>
</template>
