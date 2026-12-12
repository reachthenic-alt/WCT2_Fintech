<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ArrowDownLeft,
    ArrowUpRight,
    Send,
    ShieldCheck,
    UserCheck,
} from '@lucide/vue';
import { computed } from 'vue';
import TransferController from '@/actions/App/Http/Controllers/TransferController';
import EmptyState from '@/components/fintech/EmptyState.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatCurrency, formatSignedCurrency } from '@/lib/format';
import { index as transfersIndex } from '@/routes/transfers';
import type { Paginated, TransferRecord, WalletItem } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Transfers',
                href: transfersIndex(),
            },
        ],
    },
});

const props = defineProps<{
    transfers: Paginated<TransferRecord>;
    wallets: WalletItem[];
    recipients: {
        id: number;
        name: string;
        email: string;
    }[];
}>();

const defaultWallet = computed(
    () => props.wallets.find((w) => w.is_primary) ?? props.wallets[0],
);

const form = useForm({
    sender_wallet_id: defaultWallet.value ? String(defaultWallet.value.id) : '',
    recipient_email: '',
    amount: '',
    note: '',
});

const selectedWallet = computed(() =>
    props.wallets.find((w) => String(w.id) === form.sender_wallet_id),
);

function pickRecipient(email: string): void {
    form.recipient_email = email;
}

function submitTransfer(): void {
    form.post(TransferController.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('amount', 'note', 'recipient_email');
        },
    });
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <Head title="Simulated Transfers" />

        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-2xl font-bold tracking-tight">
                    User-to-User Transfers
                </h1>
                <Badge
                    variant="secondary"
                    class="gap-1 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300"
                >
                    <ShieldCheck class="size-3.5" />
                    Atomic Simulated Transfer
                </Badge>
            </div>
            <p class="mt-1 text-sm text-muted-foreground">
                Instantly send simulated virtual funds to another registered
                FinTech user inside an atomic database transaction.
            </p>
        </div>

        <div class="grid gap-6 lg:grid-cols-12">
            <!-- Send Form -->
            <Card class="lg:col-span-5">
                <CardHeader>
                    <CardTitle>Send Virtual Funds</CardTitle>
                    <CardDescription>
                        Debits your source wallet and credits the recipient's
                        active wallet simultaneously.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <form class="space-y-4" @submit.prevent="submitTransfer">
                        <div class="grid gap-2">
                            <Label for="transfer-wallet">From Wallet</Label>
                            <select
                                id="transfer-wallet"
                                v-model="form.sender_wallet_id"
                                class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs"
                                required
                            >
                                <option
                                    v-for="wallet in wallets"
                                    :key="wallet.id"
                                    :value="String(wallet.id)"
                                >
                                    {{ wallet.name }} —
                                    {{
                                        formatCurrency(
                                            wallet.balance,
                                            wallet.currency,
                                        )
                                    }}
                                </option>
                            </select>
                            <p
                                v-if="selectedWallet"
                                class="text-xs text-muted-foreground tabular-nums"
                            >
                                Available:
                                <span class="font-semibold text-foreground">{{
                                    formatCurrency(
                                        selectedWallet.balance,
                                        selectedWallet.currency,
                                    )
                                }}</span>
                            </p>
                            <InputError
                                :message="form.errors.sender_wallet_id"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="transfer-email"
                                >Recipient Email Address</Label
                            >
                            <Input
                                id="transfer-email"
                                v-model="form.recipient_email"
                                type="email"
                                placeholder="maya@fintech.demo"
                                required
                            />
                            <InputError
                                :message="form.errors.recipient_email"
                            />

                            <div
                                v-if="recipients.length > 0"
                                class="space-y-1.5 pt-1"
                            >
                                <p class="text-[11px] text-muted-foreground">
                                    Quick-select registered peer:
                                </p>
                                <div class="flex flex-wrap gap-1.5">
                                    <button
                                        v-for="peer in recipients"
                                        :key="peer.id"
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-xs transition"
                                        :class="
                                            form.recipient_email === peer.email
                                                ? 'border-emerald-500 bg-emerald-500/15 font-medium text-emerald-700 dark:text-emerald-300'
                                                : 'border-border bg-muted/40 hover:border-emerald-500/50 hover:bg-emerald-500/10'
                                        "
                                        @click="pickRecipient(peer.email)"
                                    >
                                        <UserCheck class="size-3" />
                                        {{ peer.name }}
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="grid gap-2">
                            <Label for="transfer-amount">Amount (USD)</Label>
                            <Input
                                id="transfer-amount"
                                v-model="form.amount"
                                type="number"
                                step="0.01"
                                min="0.01"
                                placeholder="50.00"
                                required
                            />
                            <p
                                v-if="
                                    selectedWallet &&
                                    Number(form.amount) >
                                        Number(selectedWallet.balance)
                                "
                                class="text-xs text-rose-600 dark:text-rose-400"
                            >
                                Amount exceeds your available balance of
                                {{
                                    formatCurrency(
                                        selectedWallet.balance,
                                        selectedWallet.currency,
                                    )
                                }}.
                            </p>
                            <InputError :message="form.errors.amount" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="transfer-note">Note (Optional)</Label>
                            <Input
                                id="transfer-note"
                                v-model="form.note"
                                maxlength="255"
                                placeholder="e.g., Dinner split"
                            />
                            <InputError :message="form.errors.note" />
                        </div>

                        <Button
                            type="submit"
                            class="w-full"
                            :disabled="form.processing"
                        >
                            <Spinner v-if="form.processing" />
                            <Send v-else class="size-4" />
                            Execute Transfer
                        </Button>
                    </form>
                </CardContent>
            </Card>

            <!-- Transfer History -->
            <Card class="lg:col-span-7">
                <CardHeader>
                    <CardTitle>Transfer History</CardTitle>
                    <CardDescription>
                        Immutable audit trail of sent and received internal
                        transfers
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <EmptyState
                        v-if="transfers.data.length === 0"
                        :icon="Send"
                        title="No transfers yet"
                        description="Send simulated funds to another user on the left to test atomic P2P transfers."
                    />

                    <div v-else class="space-y-4">
                        <div class="divide-y divide-border">
                            <div
                                v-for="transfer in transfers.data"
                                :key="transfer.id"
                                class="flex items-center justify-between gap-3 py-3.5 first:pt-0 last:pb-0"
                            >
                                <div class="flex min-w-0 items-start gap-3">
                                    <div
                                        class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-full"
                                        :class="
                                            transfer.direction === 'received'
                                                ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                                                : 'bg-sky-500/10 text-sky-600 dark:text-sky-400'
                                        "
                                    >
                                        <ArrowDownLeft
                                            v-if="
                                                transfer.direction ===
                                                'received'
                                            "
                                            class="size-4"
                                        />
                                        <ArrowUpRight v-else class="size-4" />
                                    </div>

                                    <div class="min-w-0">
                                        <div
                                            class="flex flex-wrap items-center gap-2"
                                        >
                                            <p
                                                class="truncate text-sm font-semibold"
                                            >
                                                {{
                                                    transfer.direction ===
                                                    'received'
                                                        ? `From ${transfer.sender?.name ?? 'User'}`
                                                        : `To ${transfer.receiver?.name ?? 'User'}`
                                                }}
                                            </p>
                                            <Badge
                                                variant="outline"
                                                class="font-mono text-[10px]"
                                            >
                                                {{ transfer.reference }}
                                            </Badge>
                                        </div>
                                        <p
                                            class="truncate text-xs text-muted-foreground"
                                        >
                                            {{
                                                transfer.direction ===
                                                'received'
                                                    ? transfer.sender?.email
                                                    : transfer.receiver?.email
                                            }}
                                            · {{ transfer.executed_at }}
                                        </p>
                                        <p
                                            v-if="transfer.note"
                                            class="mt-0.5 truncate text-xs text-foreground/80"
                                        >
                                            “{{ transfer.note }}”
                                        </p>
                                    </div>
                                </div>

                                <div class="shrink-0 text-right">
                                    <p
                                        class="text-sm font-bold tabular-nums"
                                        :class="
                                            transfer.direction === 'received'
                                                ? 'text-emerald-600 dark:text-emerald-400'
                                                : 'text-foreground'
                                        "
                                    >
                                        {{
                                            formatSignedCurrency(
                                                transfer.amount,
                                                transfer.direction ===
                                                    'received',
                                            )
                                        }}
                                    </p>
                                    <Badge
                                        variant="secondary"
                                        class="mt-1 text-[10px] capitalize"
                                    >
                                        {{ transfer.status_label }}
                                    </Badge>
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="transfers.last_page > 1"
                            class="flex flex-wrap items-center justify-end gap-1 border-t border-border pt-4"
                        >
                            <template
                                v-for="link in transfers.links"
                                :key="link.label"
                            >
                                <Button
                                    v-if="link.url"
                                    size="sm"
                                    :variant="
                                        link.active ? 'default' : 'outline'
                                    "
                                    as-child
                                >
                                    <Link
                                        :href="link.url"
                                        preserve-scroll
                                        preserve-state
                                    >
                                        <span v-html="link.label" />
                                    </Link>
                                </Button>
                                <Button
                                    v-else
                                    size="sm"
                                    variant="outline"
                                    disabled
                                >
                                    <span v-html="link.label" />
                                </Button>
                            </template>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
