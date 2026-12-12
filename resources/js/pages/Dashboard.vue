<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowDownLeft,
    ArrowRight,
    ArrowUpRight,
    MinusCircle,
    PieChart,
    PlusCircle,
    Send,
    Target,
    TrendingDown,
    TrendingUp,
    Wallet,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CashflowChart from '@/components/fintech/CashflowChart.vue';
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
import {
    formatCurrency,
    formatPercentage,
    formatSignedCurrency,
} from '@/lib/format';
import { dashboard } from '@/routes';
import { index as budgetsIndex } from '@/routes/budgets';
import { index as savingsIndex } from '@/routes/savings';
import { index as transactionsIndex } from '@/routes/transactions';
import { index as transfersIndex } from '@/routes/transfers';
import { index as walletsIndex } from '@/routes/wallets';
import type { CategoryItem, DashboardSummary } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

const props = defineProps<{
    summary: DashboardSummary;
    categories: CategoryItem[];
}>();

const modalOpen = ref(false);
const modalDefaultType = ref<'income' | 'expense'>('expense');

function openQuickModal(type: 'income' | 'expense'): void {
    modalDefaultType.value = type;
    modalOpen.value = true;
}

const netIsPositive = computed(() => Number(props.summary.kpis.netChange) >= 0);
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <Head title="Dashboard" />

        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <div class="flex items-center gap-2.5">
                    <h1 class="text-2xl font-bold tracking-tight">
                        Financial Overview
                    </h1>
                    <Badge variant="secondary">{{ summary.periodLabel }}</Badge>
                </div>
                <p class="mt-1 text-sm text-muted-foreground">
                    Live summary of your virtual wallets, cashflow, budgets, and
                    savings progress.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button
                    size="sm"
                    variant="outline"
                    @click="openQuickModal('income')"
                >
                    <PlusCircle class="size-4 text-emerald-600" />
                    Add Income
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    @click="openQuickModal('expense')"
                >
                    <MinusCircle class="size-4 text-rose-600" />
                    Add Expense
                </Button>
                <Button size="sm" as-child>
                    <Link :href="transfersIndex()">
                        <Send class="size-4" />
                        Send Transfer
                    </Link>
                </Button>
            </div>
        </div>

        <!-- KPI Strip -->
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Card
                class="border-emerald-500/20 bg-gradient-to-br from-emerald-500/10 via-card to-card"
            >
                <CardHeader class="pb-2">
                    <CardDescription class="flex items-center justify-between">
                        <span>Total Wallet Balance</span>
                        <Wallet class="size-4 text-emerald-600" />
                    </CardDescription>
                    <CardTitle class="text-3xl font-bold tabular-nums">
                        {{ formatCurrency(summary.kpis.totalBalance) }}
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-xs text-muted-foreground">
                        Across {{ summary.kpis.walletCount }}
                        {{
                            summary.kpis.walletCount === 1
                                ? 'wallet'
                                : 'wallets'
                        }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="pb-2">
                    <CardDescription class="flex items-center justify-between">
                        <span>Monthly Inflow</span>
                        <ArrowDownLeft class="size-4 text-emerald-600" />
                    </CardDescription>
                    <CardTitle
                        class="text-2xl font-bold text-emerald-600 tabular-nums dark:text-emerald-400"
                    >
                        {{ formatCurrency(summary.kpis.monthlyIncome) }}
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-xs text-muted-foreground tabular-nums">
                        Income {{ formatCurrency(summary.kpis.directIncome) }} ·
                        Transfers {{ formatCurrency(summary.kpis.transfersIn) }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="pb-2">
                    <CardDescription class="flex items-center justify-between">
                        <span>Monthly Outflow</span>
                        <ArrowUpRight class="size-4 text-rose-600" />
                    </CardDescription>
                    <CardTitle
                        class="text-2xl font-bold text-rose-600 tabular-nums dark:text-rose-400"
                    >
                        {{ formatCurrency(summary.kpis.monthlyExpenses) }}
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-xs text-muted-foreground tabular-nums">
                        Expenses
                        {{ formatCurrency(summary.kpis.directExpenses) }} · Sent
                        {{ formatCurrency(summary.kpis.transfersOut) }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="pb-2">
                    <CardDescription class="flex items-center justify-between">
                        <span>Net Cashflow</span>
                        <TrendingUp
                            v-if="netIsPositive"
                            class="size-4 text-emerald-600"
                        />
                        <TrendingDown v-else class="size-4 text-rose-600" />
                    </CardDescription>
                    <CardTitle
                        class="text-2xl font-bold tabular-nums"
                        :class="
                            netIsPositive
                                ? 'text-emerald-600 dark:text-emerald-400'
                                : 'text-rose-600 dark:text-rose-400'
                        "
                    >
                        {{
                            formatSignedCurrency(
                                summary.kpis.netChange,
                                netIsPositive,
                            )
                        }}
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-xs text-muted-foreground">
                        {{ summary.periodLabel }} net position
                    </p>
                </CardContent>
            </Card>
        </div>

        <!-- Primary Analytics & Activity Grid -->
        <div class="grid gap-6 lg:grid-cols-12">
            <!-- Left 7 cols: Cashflow + Recent Transactions -->
            <div class="space-y-6 lg:col-span-7">
                <Card>
                    <CardHeader>
                        <CardTitle>6-Month Cashflow</CardTitle>
                        <CardDescription>
                            Monthly inflow versus outflow across all wallets
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <CashflowChart :data="summary.cashflowTrend" />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between"
                    >
                        <div>
                            <CardTitle>Recent Transactions</CardTitle>
                            <CardDescription>
                                Latest wallet movements and transfers
                            </CardDescription>
                        </div>
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="transactionsIndex()">
                                View all
                                <ArrowRight class="size-4" />
                            </Link>
                        </Button>
                    </CardHeader>
                    <CardContent>
                        <EmptyState
                            v-if="summary.recentTransactions.length === 0"
                            :icon="Wallet"
                            title="No transactions yet"
                            description="Record your first income or expense to populate your financial ledger."
                        >
                            <template #action>
                                <Button
                                    size="sm"
                                    @click="openQuickModal('income')"
                                >
                                    Record First Entry
                                </Button>
                            </template>
                        </EmptyState>

                        <div v-else class="divide-y divide-border">
                            <div
                                v-for="tx in summary.recentTransactions"
                                :key="tx.id"
                                class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                            >
                                <div class="flex min-w-0 items-center gap-3">
                                    <span
                                        class="size-2.5 shrink-0 rounded-full"
                                        :style="{
                                            backgroundColor:
                                                tx.category?.color ??
                                                (tx.type === 'transfer_in' ||
                                                tx.type === 'savings_withdrawal'
                                                    ? '#10B981'
                                                    : '#0284C7'),
                                        }"
                                    />
                                    <div class="min-w-0">
                                        <p
                                            class="truncate text-sm font-medium text-foreground"
                                        >
                                            {{ tx.description }}
                                        </p>
                                        <p
                                            class="truncate text-xs text-muted-foreground"
                                        >
                                            {{
                                                tx.category?.name ??
                                                tx.type_label
                                            }}
                                            · {{ tx.wallet.name }} ·
                                            {{ tx.occurred_date }}
                                        </p>
                                    </div>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p
                                        class="text-sm font-semibold tabular-nums"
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
                                    </p>
                                    <p
                                        v-if="tx.balance_after !== null"
                                        class="text-[11px] text-muted-foreground tabular-nums"
                                    >
                                        Bal
                                        {{ formatCurrency(tx.balance_after) }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Right 5 cols: Wallets, Category Breakdown, Budgets, Savings -->
            <div class="space-y-6 lg:col-span-5">
                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between"
                    >
                        <div>
                            <CardTitle>Your Wallets</CardTitle>
                            <CardDescription>
                                Active virtual accounts
                            </CardDescription>
                        </div>
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="walletsIndex()">Manage</Link>
                        </Button>
                    </CardHeader>
                    <CardContent class="space-y-3">
                        <div
                            v-for="wallet in summary.wallets"
                            :key="wallet.id"
                            class="flex items-center justify-between rounded-lg border border-border bg-muted/25 px-3.5 py-2.5"
                        >
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="text-sm font-medium">{{
                                        wallet.name
                                    }}</span>
                                    <Badge
                                        v-if="wallet.is_primary"
                                        variant="secondary"
                                        class="text-[10px]"
                                    >
                                        Primary
                                    </Badge>
                                </div>
                                <span
                                    class="text-xs text-muted-foreground capitalize"
                                >
                                    {{ wallet.status }} · {{ wallet.currency }}
                                </span>
                            </div>
                            <span class="text-base font-bold tabular-nums">
                                {{
                                    formatCurrency(
                                        wallet.balance,
                                        wallet.currency,
                                    )
                                }}
                            </span>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Spending by Category</CardTitle>
                        <CardDescription>
                            {{ summary.periodLabel }} expense distribution
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <p
                            v-if="summary.spendingByCategory.length === 0"
                            class="text-sm text-muted-foreground"
                        >
                            No categorized expenses recorded this month.
                        </p>
                        <div v-else class="space-y-3">
                            <div
                                v-for="cat in summary.spendingByCategory"
                                :key="cat.name"
                                class="space-y-1.5"
                            >
                                <div
                                    class="flex items-center justify-between text-xs"
                                >
                                    <span class="font-medium">{{
                                        cat.name
                                    }}</span>
                                    <span
                                        class="text-muted-foreground tabular-nums"
                                    >
                                        {{ formatCurrency(cat.total) }} ({{
                                            formatPercentage(cat.percentage)
                                        }})
                                    </span>
                                </div>
                                <div
                                    class="h-2 w-full overflow-hidden rounded-full bg-muted"
                                >
                                    <div
                                        class="h-full rounded-full transition-all"
                                        :style="{
                                            width: `${Math.min(100, cat.percentage)}%`,
                                            backgroundColor: cat.color,
                                        }"
                                    />
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between"
                    >
                        <div class="flex items-center gap-2">
                            <PieChart class="size-4 text-muted-foreground" />
                            <CardTitle>Budget Health</CardTitle>
                        </div>
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="budgetsIndex()">All budgets</Link>
                        </Button>
                    </CardHeader>
                    <CardContent>
                        <div
                            v-if="summary.budgets.length === 0"
                            class="flex items-center justify-between gap-2 text-sm text-muted-foreground"
                        >
                            <span
                                >Create a monthly budget to monitor spending
                                limits.</span
                            >
                            <Button size="sm" variant="outline" as-child>
                                <Link :href="budgetsIndex()">Create</Link>
                            </Button>
                        </div>
                        <div v-else class="space-y-3.5">
                            <div
                                v-for="budget in summary.budgets"
                                :key="budget.id"
                                class="space-y-1.5"
                            >
                                <div
                                    class="flex items-center justify-between text-xs"
                                >
                                    <span
                                        class="flex items-center gap-1.5 font-medium"
                                    >
                                        {{ budget.category.name }}
                                        <AlertTriangle
                                            v-if="budget.is_exceeded"
                                            class="size-3.5 text-rose-500"
                                        />
                                    </span>
                                    <span
                                        class="text-muted-foreground tabular-nums"
                                    >
                                        {{
                                            formatCurrency(budget.spent_amount)
                                        }}
                                        /
                                        {{
                                            formatCurrency(budget.amount_limit)
                                        }}
                                    </span>
                                </div>
                                <div
                                    class="h-2 w-full overflow-hidden rounded-full bg-muted"
                                >
                                    <div
                                        class="h-full rounded-full transition-all"
                                        :class="
                                            budget.is_exceeded
                                                ? 'bg-rose-500'
                                                : budget.is_near_limit
                                                  ? 'bg-amber-500'
                                                  : 'bg-emerald-500'
                                        "
                                        :style="{
                                            width: `${Math.min(100, budget.percentage_used)}%`,
                                        }"
                                    />
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between"
                    >
                        <div class="flex items-center gap-2">
                            <Target class="size-4 text-muted-foreground" />
                            <CardTitle>Savings Goals</CardTitle>
                        </div>
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="savingsIndex()">All goals</Link>
                        </Button>
                    </CardHeader>
                    <CardContent>
                        <div
                            v-if="summary.savingsGoals.length === 0"
                            class="flex items-center justify-between gap-2 text-sm text-muted-foreground"
                        >
                            <span
                                >Set a savings target to start setting funds
                                aside.</span
                            >
                            <Button size="sm" variant="outline" as-child>
                                <Link :href="savingsIndex()">New Goal</Link>
                            </Button>
                        </div>
                        <div v-else class="space-y-3.5">
                            <div
                                v-for="goal in summary.savingsGoals"
                                :key="goal.id"
                                class="space-y-1.5"
                            >
                                <div
                                    class="flex items-center justify-between text-xs"
                                >
                                    <span class="font-medium">{{
                                        goal.name
                                    }}</span>
                                    <span
                                        class="text-muted-foreground tabular-nums"
                                    >
                                        {{
                                            formatCurrency(goal.current_amount)
                                        }}
                                        /
                                        {{ formatCurrency(goal.target_amount) }}
                                        ({{
                                            formatPercentage(goal.percentage)
                                        }})
                                    </span>
                                </div>
                                <div
                                    class="h-2 w-full overflow-hidden rounded-full bg-muted"
                                >
                                    <div
                                        class="h-full rounded-full transition-all"
                                        :style="{
                                            width: `${goal.percentage}%`,
                                            backgroundColor: goal.color,
                                        }"
                                    />
                                </div>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>

        <QuickTransactionModal
            v-model:open="modalOpen"
            :wallets="summary.wallets"
            :categories="categories"
            :default-type="modalDefaultType"
        />
    </div>
</template>
