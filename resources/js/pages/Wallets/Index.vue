<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ArrowUpCircle,
    Lock,
    Pencil,
    Plus,
    Star,
    Unlock,
    Wallet as WalletIcon,
} from '@lucide/vue';
import { ref } from 'vue';
import WalletController from '@/actions/App/Http/Controllers/WalletController';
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
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatCurrency, formatSignedCurrency } from '@/lib/format';
import { index as walletsIndex } from '@/routes/wallets';
import type { TransactionItem, WalletItem } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Wallets',
                href: walletsIndex(),
            },
        ],
    },
});

defineProps<{
    totalBalance: string;
    wallets: WalletItem[];
    recentTransactions: TransactionItem[];
}>();

const createOpen = ref(false);
const topUpOpen = ref(false);
const editOpen = ref(false);
const selectedWallet = ref<WalletItem | null>(null);

const createForm = useForm({
    name: '',
    currency: 'USD',
    is_primary: false,
    initial_deposit: '',
});

const topUpForm = useForm({
    amount: '',
    description: 'Wallet Top-Up',
});

const editForm = useForm({
    name: '',
    status: 'active' as 'active' | 'frozen' | 'closed',
    is_primary: false,
});

function submitCreate(): void {
    createForm.post(WalletController.store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            createOpen.value = false;
            createForm.reset();
        },
    });
}

function openTopUp(wallet: WalletItem): void {
    selectedWallet.value = wallet;
    topUpForm.reset();
    topUpForm.description = 'Wallet Top-Up';
    topUpForm.clearErrors();
    topUpOpen.value = true;
}

function submitTopUp(): void {
    if (!selectedWallet.value) {
        return;
    }

    topUpForm.post(WalletController.topUp.url(selectedWallet.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            topUpOpen.value = false;
            topUpForm.reset();
        },
    });
}

function openEdit(wallet: WalletItem): void {
    selectedWallet.value = wallet;
    editForm.name = wallet.name;
    editForm.status = wallet.status;
    editForm.is_primary = wallet.is_primary;
    editForm.clearErrors();
    editOpen.value = true;
}

function submitEdit(): void {
    if (!selectedWallet.value) {
        return;
    }

    editForm.patch(WalletController.update.url(selectedWallet.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            editOpen.value = false;
        },
    });
}

function toggleFreeze(wallet: WalletItem): void {
    const nextStatus = wallet.status === 'active' ? 'frozen' : 'active';
    router.patch(
        WalletController.update.url(wallet.id),
        { status: nextStatus },
        { preserveScroll: true },
    );
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <Head title="Wallets" />

        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1 class="text-2xl font-bold tracking-tight">
                    Digital Wallets
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Manage your simulated virtual wallets, add funds, and review
                    ledger balance snapshots.
                </p>
            </div>

            <Button @click="createOpen = true">
                <Plus class="size-4" />
                New Wallet
            </Button>
        </div>

        <Card
            class="border-emerald-500/25 bg-gradient-to-r from-emerald-500/10 via-card to-card"
        >
            <CardHeader class="pb-2">
                <CardDescription>Combined Virtual Balance</CardDescription>
                <CardTitle class="text-3xl font-bold tabular-nums sm:text-4xl">
                    {{ formatCurrency(totalBalance) }}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <p class="text-xs text-muted-foreground">
                    All wallet balances are strictly reconciled against
                    PostgreSQL transaction records.
                </p>
            </CardContent>
        </Card>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <Card
                v-for="wallet in wallets"
                :key="wallet.id"
                class="flex flex-col justify-between"
            >
                <CardHeader>
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-2">
                                <CardTitle class="text-lg">{{
                                    wallet.name
                                }}</CardTitle>
                                <Badge v-if="wallet.is_primary">Primary</Badge>
                            </div>
                            <CardDescription class="mt-1">
                                {{ wallet.currency }} ·
                                {{ wallet.transactions_count ?? 0 }}
                                transactions
                            </CardDescription>
                        </div>

                        <Badge
                            :variant="
                                wallet.status === 'active'
                                    ? 'secondary'
                                    : 'destructive'
                            "
                            class="capitalize"
                        >
                            {{ wallet.status }}
                        </Badge>
                    </div>
                </CardHeader>

                <CardContent class="space-y-4">
                    <div>
                        <p class="text-xs text-muted-foreground">
                            Available Balance
                        </p>
                        <p class="text-2xl font-bold tabular-nums">
                            {{
                                formatCurrency(wallet.balance, wallet.currency)
                            }}
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <Button
                            size="sm"
                            :disabled="wallet.status !== 'active'"
                            @click="openTopUp(wallet)"
                        >
                            <ArrowUpCircle class="size-4" />
                            Top Up
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            @click="openEdit(wallet)"
                        >
                            <Pencil class="size-3.5" />
                            Edit
                        </Button>
                        <Button
                            v-if="!wallet.is_primary"
                            size="sm"
                            variant="ghost"
                            @click="toggleFreeze(wallet)"
                        >
                            <Lock
                                v-if="wallet.status === 'active'"
                                class="size-3.5"
                            />
                            <Unlock v-else class="size-3.5" />
                            {{
                                wallet.status === 'active'
                                    ? 'Freeze'
                                    : 'Activate'
                            }}
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle>Recent Wallet Ledger</CardTitle>
                <CardDescription>
                    Most recent balance-changing events across your wallets
                </CardDescription>
            </CardHeader>
            <CardContent>
                <EmptyState
                    v-if="recentTransactions.length === 0"
                    :icon="WalletIcon"
                    title="No wallet activity yet"
                    description="Top up a wallet or record an income transaction to start your ledger."
                />

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead
                            class="border-b border-border text-xs text-muted-foreground"
                        >
                            <tr>
                                <th class="pb-3 font-medium">Description</th>
                                <th class="pb-3 font-medium">Wallet</th>
                                <th class="pb-3 font-medium">Reference</th>
                                <th class="pb-3 font-medium">Date</th>
                                <th class="pb-3 text-right font-medium">
                                    Amount
                                </th>
                                <th class="pb-3 text-right font-medium">
                                    Balance After
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="tx in recentTransactions"
                                :key="tx.id"
                                class="hover:bg-muted/30"
                            >
                                <td class="py-3 pr-4">
                                    <p class="font-medium">
                                        {{ tx.description }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ tx.category?.name ?? tx.type_label }}
                                    </p>
                                </td>
                                <td class="py-3 pr-4 text-muted-foreground">
                                    {{ tx.wallet.name }}
                                </td>
                                <td
                                    class="py-3 pr-4 font-mono text-xs text-muted-foreground"
                                >
                                    {{ tx.reference }}
                                </td>
                                <td class="py-3 pr-4 text-muted-foreground">
                                    {{ tx.occurred_date }}
                                </td>
                                <td
                                    class="py-3 pr-4 text-right font-semibold tabular-nums"
                                    :class="
                                        tx.type === 'income' ||
                                        tx.type === 'transfer_in' ||
                                        tx.type === 'savings_withdrawal'
                                            ? 'text-emerald-600 dark:text-emerald-400'
                                            : 'text-foreground'
                                    "
                                >
                                    {{
                                        formatSignedCurrency(
                                            tx.amount,
                                            tx.type === 'income' ||
                                                tx.type === 'transfer_in' ||
                                                tx.type ===
                                                    'savings_withdrawal',
                                            tx.wallet.currency,
                                        )
                                    }}
                                </td>
                                <td
                                    class="py-3 text-right text-muted-foreground tabular-nums"
                                >
                                    {{
                                        tx.balance_after !== null
                                            ? formatCurrency(
                                                  tx.balance_after,
                                                  tx.wallet.currency,
                                              )
                                            : '—'
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </CardContent>
        </Card>

        <!-- Create Wallet Dialog -->
        <Dialog v-model:open="createOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Create New Wallet</DialogTitle>
                    <DialogDescription>
                        Organize your virtual funds into dedicated wallets.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitCreate">
                    <div class="grid gap-2">
                        <Label for="wallet-name">Wallet Name</Label>
                        <Input
                            id="wallet-name"
                            v-model="createForm.name"
                            placeholder="e.g., Daily Spending"
                            required
                        />
                        <InputError :message="createForm.errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="wallet-deposit"
                            >Initial Simulated Deposit (Optional)</Label
                        >
                        <Input
                            id="wallet-deposit"
                            v-model="createForm.initial_deposit"
                            type="number"
                            step="0.01"
                            min="0"
                            placeholder="0.00"
                        />
                        <InputError
                            :message="createForm.errors.initial_deposit"
                        />
                    </div>

                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="createForm.is_primary"
                            type="checkbox"
                            class="size-4 rounded border-input"
                        />
                        <span>Set as my primary wallet</span>
                    </label>

                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="createOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="createForm.processing">
                            <Spinner v-if="createForm.processing" />
                            Create Wallet
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Top Up Dialog -->
        <Dialog v-model:open="topUpOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        Top Up {{ selectedWallet?.name }}
                    </DialogTitle>
                    <DialogDescription>
                        Simulate adding virtual funds into your wallet. This
                        records a verified income transaction.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitTopUp">
                    <div class="grid gap-2">
                        <Label for="topup-amount">Amount (USD)</Label>
                        <Input
                            id="topup-amount"
                            v-model="topUpForm.amount"
                            type="number"
                            step="0.01"
                            min="0.01"
                            placeholder="100.00"
                            required
                        />
                        <InputError :message="topUpForm.errors.amount" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="topup-desc">Note</Label>
                        <Input
                            id="topup-desc"
                            v-model="topUpForm.description"
                            maxlength="255"
                            placeholder="Wallet Top-Up"
                        />
                        <InputError :message="topUpForm.errors.description" />
                    </div>

                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="topUpOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="topUpForm.processing">
                            <Spinner v-if="topUpForm.processing" />
                            Add Funds
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Edit Wallet Dialog -->
        <Dialog v-model:open="editOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Edit Wallet</DialogTitle>
                    <DialogDescription>
                        Update wallet name, status, or primary preference.
                    </DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submitEdit">
                    <div class="grid gap-2">
                        <Label for="edit-wallet-name">Wallet Name</Label>
                        <Input
                            id="edit-wallet-name"
                            v-model="editForm.name"
                            required
                        />
                        <InputError :message="editForm.errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="edit-wallet-status">Status</Label>
                        <select
                            id="edit-wallet-status"
                            v-model="editForm.status"
                            class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs"
                        >
                            <option value="active">Active</option>
                            <option value="frozen">Frozen</option>
                            <option value="closed">Closed</option>
                        </select>
                        <InputError :message="editForm.errors.status" />
                    </div>

                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="editForm.is_primary"
                            type="checkbox"
                            class="size-4 rounded border-input"
                        />
                        <Star class="size-3.5 text-amber-500" />
                        <span>Primary wallet for incoming transfers</span>
                    </label>

                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="editOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="editForm.processing">
                            <Spinner v-if="editForm.processing" />
                            Save Changes
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
