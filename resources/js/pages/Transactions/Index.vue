<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    Lock,
    Pencil,
    Plus,
    RotateCcw,
    Search,
    Trash2,
} from '@lucide/vue';
import { reactive, ref } from 'vue';
import TransactionController from '@/actions/App/Http/Controllers/TransactionController';
import ConfirmDialog from '@/components/fintech/ConfirmDialog.vue';
import EmptyState from '@/components/fintech/EmptyState.vue';
import QuickTransactionModal from '@/components/fintech/QuickTransactionModal.vue';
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
import { formatCurrency, formatSignedCurrency } from '@/lib/format';
import { index as transactionsIndex } from '@/routes/transactions';
import type {
    CategoryItem,
    Paginated,
    TransactionItem,
    WalletItem,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Transactions',
                href: transactionsIndex(),
            },
        ],
    },
});

const props = defineProps<{
    transactions: Paginated<TransactionItem>;
    filters: {
        search: string;
        type: string;
        category_id: string;
        wallet_id: string;
        date_from: string;
        date_to: string;
        sort: string;
        direction: string;
    };
    filteredTotals: {
        income: string;
        expenses: string;
        net: string;
    };
    wallets: WalletItem[];
    categories: CategoryItem[];
}>();

const filterState = reactive({
    search: props.filters.search ?? '',
    type: props.filters.type ?? '',
    category_id: props.filters.category_id ?? '',
    wallet_id: props.filters.wallet_id ?? '',
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
    sort: props.filters.sort ?? 'occurred_at',
    direction: props.filters.direction ?? 'desc',
});

const modalOpen = ref(false);
const editingTransaction = ref<TransactionItem | null>(null);
const deleteDialogOpen = ref(false);
const deletingTransaction = ref<TransactionItem | null>(null);
const deleteProcessing = ref(false);

function applyFilters(): void {
    router.get(
        TransactionController.index.url(),
        {
            search: filterState.search || undefined,
            type: filterState.type || undefined,
            category_id: filterState.category_id || undefined,
            wallet_id: filterState.wallet_id || undefined,
            date_from: filterState.date_from || undefined,
            date_to: filterState.date_to || undefined,
            sort: filterState.sort,
            direction: filterState.direction,
        },
        {
            preserveState: true,
            preserveScroll: true,
        },
    );
}

function resetFilters(): void {
    filterState.search = '';
    filterState.type = '';
    filterState.category_id = '';
    filterState.wallet_id = '';
    filterState.date_from = '';
    filterState.date_to = '';
    filterState.sort = 'occurred_at';
    filterState.direction = 'desc';
    applyFilters();
}

function openCreate(): void {
    editingTransaction.value = null;
    modalOpen.value = true;
}

function openEdit(tx: TransactionItem): void {
    editingTransaction.value = tx;
    modalOpen.value = true;
}

function confirmDelete(tx: TransactionItem): void {
    deletingTransaction.value = tx;
    deleteDialogOpen.value = true;
}

function executeDelete(): void {
    if (!deletingTransaction.value) {
        return;
    }

    deleteProcessing.value = true;

    router.delete(
        TransactionController.destroy.url(deletingTransaction.value.id),
        {
            preserveScroll: true,
            onFinish: () => {
                deleteProcessing.value = false;
                deleteDialogOpen.value = false;
                deletingTransaction.value = null;
            },
        },
    );
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <Head title="Transactions" />

        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1 class="text-2xl font-bold tracking-tight">
                    Transaction History
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Search, filter, and manage every income, expense, and
                    transfer entry.
                </p>
            </div>

            <Button @click="openCreate">
                <Plus class="size-4" />
                New Transaction
            </Button>
        </div>

        <!-- Filtered Totals Strip -->
        <div class="grid gap-4 sm:grid-cols-3">
            <Card>
                <CardHeader class="pb-1">
                    <CardDescription>Filtered Inflow</CardDescription>
                    <CardTitle
                        class="text-xl font-bold text-emerald-600 tabular-nums dark:text-emerald-400"
                    >
                        +{{ formatCurrency(filteredTotals.income) }}
                    </CardTitle>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader class="pb-1">
                    <CardDescription>Filtered Outflow</CardDescription>
                    <CardTitle
                        class="text-xl font-bold text-rose-600 tabular-nums dark:text-rose-400"
                    >
                        -{{ formatCurrency(filteredTotals.expenses) }}
                    </CardTitle>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader class="pb-1">
                    <CardDescription>Filtered Net</CardDescription>
                    <CardTitle class="text-xl font-bold tabular-nums">
                        {{
                            formatSignedCurrency(
                                filteredTotals.net,
                                Number(filteredTotals.net) >= 0,
                            )
                        }}
                    </CardTitle>
                </CardHeader>
            </Card>
        </div>

        <!-- Filter Toolbar -->
        <Card>
            <CardContent class="pt-6">
                <form
                    class="grid gap-3 md:grid-cols-2 lg:grid-cols-4"
                    @submit.prevent="applyFilters"
                >
                    <div class="relative">
                        <Search
                            class="absolute top-2.5 left-3 size-4 text-muted-foreground"
                        />
                        <Input
                            v-model="filterState.search"
                            class="pl-9"
                            placeholder="Search description or reference..."
                        />
                    </div>

                    <select
                        v-model="filterState.type"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs"
                        @change="applyFilters"
                    >
                        <option value="">All Types</option>
                        <option value="income">Income</option>
                        <option value="expense">Expense</option>
                        <option value="transfer_in">Transfer In</option>
                        <option value="transfer_out">Transfer Out</option>
                        <option value="savings_deposit">Savings Deposit</option>
                        <option value="savings_withdrawal">
                            Savings Withdrawal
                        </option>
                    </select>

                    <select
                        v-model="filterState.category_id"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs"
                        @change="applyFilters"
                    >
                        <option value="">All Categories</option>
                        <option
                            v-for="cat in categories"
                            :key="cat.id"
                            :value="String(cat.id)"
                        >
                            {{ cat.name }} ({{ cat.type }})
                        </option>
                    </select>

                    <select
                        v-model="filterState.wallet_id"
                        class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs"
                        @change="applyFilters"
                    >
                        <option value="">All Wallets</option>
                        <option
                            v-for="wallet in wallets"
                            :key="wallet.id"
                            :value="String(wallet.id)"
                        >
                            {{ wallet.name }}
                        </option>
                    </select>

                    <Input
                        v-model="filterState.date_from"
                        type="date"
                        aria-label="Date from"
                        @change="applyFilters"
                    />

                    <Input
                        v-model="filterState.date_to"
                        type="date"
                        aria-label="Date to"
                        @change="applyFilters"
                    />

                    <div class="flex gap-2">
                        <select
                            v-model="filterState.sort"
                            class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs"
                            @change="applyFilters"
                        >
                            <option value="occurred_at">Sort: Date</option>
                            <option value="amount">Sort: Amount</option>
                        </select>
                        <select
                            v-model="filterState.direction"
                            class="flex h-9 w-28 rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs"
                            @change="applyFilters"
                        >
                            <option value="desc">Desc</option>
                            <option value="asc">Asc</option>
                        </select>
                    </div>

                    <div class="flex gap-2">
                        <Button type="submit" class="flex-1">Apply</Button>
                        <Button
                            type="button"
                            variant="outline"
                            @click="resetFilters"
                        >
                            <RotateCcw class="size-4" />
                            Reset
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>

        <!-- Transactions Ledger -->
        <Card>
            <CardContent class="pt-6">
                <EmptyState
                    v-if="transactions.data.length === 0"
                    :icon="ArrowLeftRight"
                    title="No matching transactions"
                    description="Try clearing your active filters or record a new transaction."
                >
                    <template #action>
                        <Button size="sm" @click="openCreate">
                            Record Transaction
                        </Button>
                    </template>
                </EmptyState>

                <div v-else class="space-y-4">
                    <!-- Mobile Card List -->
                    <div class="space-y-3 md:hidden">
                        <div
                            v-for="tx in transactions.data"
                            :key="`mobile-${tx.id}`"
                            class="rounded-lg border border-border bg-card p-3.5"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="truncate font-medium">
                                        {{ tx.description }}
                                    </p>
                                    <p
                                        class="mt-0.5 font-mono text-[11px] text-muted-foreground"
                                    >
                                        {{ tx.reference }}
                                    </p>
                                </div>
                                <p
                                    class="shrink-0 font-semibold tabular-nums"
                                    :class="
                                        tx.is_credit
                                            ? 'text-emerald-600 dark:text-emerald-400'
                                            : 'text-foreground'
                                    "
                                >
                                    {{
                                        formatSignedCurrency(
                                            tx.amount,
                                            Boolean(tx.is_credit),
                                            tx.wallet.currency,
                                        )
                                    }}
                                </p>
                            </div>
                            <div
                                class="mt-2.5 flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground"
                            >
                                <div class="flex items-center gap-2">
                                    <Badge
                                        v-if="tx.category"
                                        variant="outline"
                                        class="gap-1.5"
                                    >
                                        <span
                                            class="size-2 rounded-full"
                                            :style="{
                                                backgroundColor:
                                                    tx.category.color,
                                            }"
                                        />
                                        {{ tx.category.name }}
                                    </Badge>
                                    <Badge v-else variant="secondary">
                                        {{ tx.type_label }}
                                    </Badge>
                                    <span>{{ tx.wallet.name }}</span>
                                </div>
                                <span>{{ tx.occurred_date }}</span>
                            </div>
                            <div
                                class="mt-2.5 flex items-center justify-between border-t border-border pt-2 text-xs"
                            >
                                <span
                                    class="text-muted-foreground tabular-nums"
                                >
                                    {{
                                        tx.balance_after !== null
                                            ? `Bal ${formatCurrency(tx.balance_after, tx.wallet.currency)}`
                                            : ''
                                    }}
                                </span>
                                <div
                                    v-if="tx.is_editable"
                                    class="flex items-center gap-1"
                                >
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        @click="openEdit(tx)"
                                    >
                                        <Pencil class="size-3.5" />
                                        Edit
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        @click="confirmDelete(tx)"
                                    >
                                        <Trash2
                                            class="size-3.5 text-rose-500"
                                        />
                                        Delete
                                    </Button>
                                </div>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 text-muted-foreground"
                                >
                                    <Lock class="size-3" />
                                    Locked
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Desktop Ledger Table -->
                    <div class="hidden overflow-x-auto md:block">
                        <table class="w-full text-left text-sm">
                            <thead
                                class="border-b border-border text-xs text-muted-foreground"
                            >
                                <tr>
                                    <th class="pb-3 font-medium">
                                        Transaction
                                    </th>
                                    <th class="pb-3 font-medium">Category</th>
                                    <th class="pb-3 font-medium">Wallet</th>
                                    <th class="pb-3 font-medium">Date</th>
                                    <th class="pb-3 text-right font-medium">
                                        Amount
                                    </th>
                                    <th class="pb-3 text-right font-medium">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                <tr
                                    v-for="tx in transactions.data"
                                    :key="tx.id"
                                    class="hover:bg-muted/30"
                                >
                                    <td class="py-3.5 pr-4">
                                        <p class="font-medium text-foreground">
                                            {{ tx.description }}
                                        </p>
                                        <p
                                            class="font-mono text-[11px] text-muted-foreground"
                                        >
                                            {{ tx.reference }}
                                        </p>
                                    </td>
                                    <td class="py-3.5 pr-4">
                                        <Badge
                                            v-if="tx.category"
                                            variant="outline"
                                            class="gap-1.5"
                                        >
                                            <span
                                                class="size-2 rounded-full"
                                                :style="{
                                                    backgroundColor:
                                                        tx.category.color,
                                                }"
                                            />
                                            {{ tx.category.name }}
                                        </Badge>
                                        <Badge v-else variant="secondary">
                                            {{ tx.type_label }}
                                        </Badge>
                                    </td>
                                    <td
                                        class="py-3.5 pr-4 text-muted-foreground"
                                    >
                                        {{ tx.wallet.name }}
                                    </td>
                                    <td
                                        class="py-3.5 pr-4 text-muted-foreground"
                                    >
                                        <div>{{ tx.occurred_date }}</div>
                                        <div class="text-xs">
                                            {{ tx.occurred_time }}
                                        </div>
                                    </td>
                                    <td class="py-3.5 pr-4 text-right">
                                        <p
                                            class="font-semibold tabular-nums"
                                            :class="
                                                tx.is_credit
                                                    ? 'text-emerald-600 dark:text-emerald-400'
                                                    : 'text-foreground'
                                            "
                                        >
                                            {{
                                                formatSignedCurrency(
                                                    tx.amount,
                                                    Boolean(tx.is_credit),
                                                    tx.wallet.currency,
                                                )
                                            }}
                                        </p>
                                        <p
                                            v-if="tx.balance_after !== null"
                                            class="text-[11px] text-muted-foreground tabular-nums"
                                        >
                                            Bal
                                            {{
                                                formatCurrency(
                                                    tx.balance_after,
                                                    tx.wallet.currency,
                                                )
                                            }}
                                        </p>
                                    </td>
                                    <td class="py-3.5 text-right">
                                        <div
                                            v-if="tx.is_editable"
                                            class="inline-flex items-center gap-1"
                                        >
                                            <Button
                                                size="icon-sm"
                                                variant="ghost"
                                                aria-label="Edit transaction"
                                                @click="openEdit(tx)"
                                            >
                                                <Pencil class="size-3.5" />
                                            </Button>
                                            <Button
                                                size="icon-sm"
                                                variant="ghost"
                                                aria-label="Delete transaction"
                                                @click="confirmDelete(tx)"
                                            >
                                                <Trash2
                                                    class="size-3.5 text-rose-500"
                                                />
                                            </Button>
                                        </div>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 text-xs text-muted-foreground"
                                            title="Transfer and savings ledger entries are immutable"
                                        >
                                            <Lock class="size-3" />
                                            Locked
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div
                        v-if="transactions.last_page > 1"
                        class="flex flex-col items-center justify-between gap-3 border-t border-border pt-4 sm:flex-row"
                    >
                        <p class="text-xs text-muted-foreground">
                            Showing {{ transactions.from }}–{{
                                transactions.to
                            }}
                            of {{ transactions.total }} entries
                        </p>
                        <div class="flex flex-wrap items-center gap-1">
                            <template
                                v-for="link in transactions.links"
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
                </div>
            </CardContent>
        </Card>

        <QuickTransactionModal
            v-model:open="modalOpen"
            :wallets="wallets"
            :categories="categories"
            :editing-transaction="editingTransaction"
        />

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete Transaction?"
            description="Removing this transaction will automatically reverse its impact on your wallet balance."
            confirm-label="Delete Transaction"
            :processing="deleteProcessing"
            @confirm="executeDelete"
        />
    </div>
</template>
