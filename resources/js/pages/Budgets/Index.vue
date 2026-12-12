<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CheckCircle2,
    Pencil,
    PieChart,
    Plus,
    Trash2,
} from '@lucide/vue';
import { ref } from 'vue';
import BudgetController from '@/actions/App/Http/Controllers/BudgetController';
import ConfirmDialog from '@/components/fintech/ConfirmDialog.vue';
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
import { formatCurrency, formatPercentage } from '@/lib/format';
import { index as budgetsIndex } from '@/routes/budgets';
import type { BudgetSummaryItem, CategoryItem } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Budgets',
                href: budgetsIndex(),
            },
        ],
    },
});

const props = defineProps<{
    budgets: BudgetSummaryItem[];
    overview: {
        totalLimit: string;
        totalSpent: string;
        totalRemaining: string;
        exceededCount: number;
    };
    expenseCategories: Pick<CategoryItem, 'id' | 'name' | 'color' | 'icon'>[];
}>();

const modalOpen = ref(false);
const editingBudget = ref<BudgetSummaryItem | null>(null);
const deleteDialogOpen = ref(false);
const deletingBudget = ref<BudgetSummaryItem | null>(null);
const deleteProcessing = ref(false);

const form = useForm({
    category_id: '',
    name: '',
    amount_limit: '',
    period: 'monthly' as 'weekly' | 'monthly' | 'yearly',
    starts_on: '',
    ends_on: '',
});

function openCreate(): void {
    editingBudget.value = null;
    form.category_id = props.expenseCategories[0]
        ? String(props.expenseCategories[0].id)
        : '';
    form.name = '';
    form.amount_limit = '';
    form.period = 'monthly';
    form.starts_on = '';
    form.ends_on = '';
    form.clearErrors();
    modalOpen.value = true;
}

function openEdit(budget: BudgetSummaryItem): void {
    editingBudget.value = budget;
    form.category_id = String(budget.category_id);
    form.name = budget.name;
    form.amount_limit = budget.amount_limit;
    form.period = budget.period;
    form.starts_on = budget.starts_on;
    form.ends_on = budget.ends_on;
    form.clearErrors();
    modalOpen.value = true;
}

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            modalOpen.value = false;
            form.reset();
        },
    };

    if (editingBudget.value) {
        form.patch(
            BudgetController.update.url(editingBudget.value.id),
            options,
        );
    } else {
        form.post(BudgetController.store.url(), options);
    }
}

function confirmDelete(budget: BudgetSummaryItem): void {
    deletingBudget.value = budget;
    deleteDialogOpen.value = true;
}

function executeDelete(): void {
    if (!deletingBudget.value) {
        return;
    }

    deleteProcessing.value = true;

    router.delete(BudgetController.destroy.url(deletingBudget.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
            deletingBudget.value = null;
        },
    });
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <Head title="Budgets" />

        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1 class="text-2xl font-bold tracking-tight">
                    Personal Budgets
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Set category spending caps and track real-time utilization
                    against your transaction ledger.
                </p>
            </div>

            <Button @click="openCreate">
                <Plus class="size-4" />
                Create Budget
            </Button>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card>
                <CardHeader class="pb-1">
                    <CardDescription>Total Budgeted</CardDescription>
                    <CardTitle class="text-2xl font-bold tabular-nums">
                        {{ formatCurrency(overview.totalLimit) }}
                    </CardTitle>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader class="pb-1">
                    <CardDescription>Total Spent</CardDescription>
                    <CardTitle class="text-2xl font-bold tabular-nums">
                        {{ formatCurrency(overview.totalSpent) }}
                    </CardTitle>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader class="pb-1">
                    <CardDescription>Remaining Room</CardDescription>
                    <CardTitle
                        class="text-2xl font-bold tabular-nums"
                        :class="
                            Number(overview.totalRemaining) >= 0
                                ? 'text-emerald-600 dark:text-emerald-400'
                                : 'text-rose-600 dark:text-rose-400'
                        "
                    >
                        {{ formatCurrency(overview.totalRemaining) }}
                    </CardTitle>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader class="pb-1">
                    <CardDescription>Exceeded Alerts</CardDescription>
                    <CardTitle
                        class="text-2xl font-bold tabular-nums"
                        :class="
                            overview.exceededCount > 0
                                ? 'text-rose-600 dark:text-rose-400'
                                : 'text-emerald-600 dark:text-emerald-400'
                        "
                    >
                        {{ overview.exceededCount }}
                    </CardTitle>
                </CardHeader>
            </Card>
        </div>

        <EmptyState
            v-if="budgets.length === 0"
            :icon="PieChart"
            title="No budgets configured"
            description="Create a monthly or weekly spending limit for a category like Food or Shopping."
        >
            <template #action>
                <Button @click="openCreate">Create Your First Budget</Button>
            </template>
        </EmptyState>

        <div v-else class="grid gap-4 md:grid-cols-2">
            <Card
                v-for="budget in budgets"
                :key="budget.id"
                :class="
                    budget.is_exceeded
                        ? 'border-rose-500/40'
                        : budget.is_near_limit
                          ? 'border-amber-500/40'
                          : ''
                "
            >
                <CardHeader>
                    <div class="flex items-start justify-between gap-3">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2">
                                <span
                                    class="size-3 rounded-full"
                                    :style="{
                                        backgroundColor: budget.category.color,
                                    }"
                                />
                                <CardTitle class="text-base">{{
                                    budget.name
                                }}</CardTitle>
                            </div>
                            <CardDescription>
                                {{ budget.category.name }} ·
                                {{ budget.period_label }} ({{
                                    budget.starts_on
                                }}
                                to {{ budget.ends_on }})
                            </CardDescription>
                        </div>

                        <Badge
                            v-if="budget.is_exceeded"
                            variant="destructive"
                            class="gap-1"
                        >
                            <AlertTriangle class="size-3" />
                            Exceeded
                        </Badge>
                        <Badge
                            v-else-if="budget.is_near_limit"
                            variant="secondary"
                            class="bg-amber-500/15 text-amber-700 dark:text-amber-300"
                        >
                            Near Limit
                        </Badge>
                        <Badge
                            v-else
                            variant="secondary"
                            class="gap-1 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300"
                        >
                            <CheckCircle2 class="size-3" />
                            On Track
                        </Badge>
                    </div>
                </CardHeader>

                <CardContent class="space-y-4">
                    <div class="space-y-2">
                        <div
                            class="flex items-baseline justify-between text-sm"
                        >
                            <span class="font-semibold tabular-nums">
                                {{ formatCurrency(budget.spent_amount) }} spent
                            </span>
                            <span class="text-muted-foreground tabular-nums">
                                of {{ formatCurrency(budget.amount_limit) }} ({{
                                    formatPercentage(budget.percentage_used)
                                }})
                            </span>
                        </div>

                        <div
                            class="h-2.5 w-full overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full transition-all duration-300"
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

                        <div
                            class="flex items-center justify-between text-xs text-muted-foreground"
                        >
                            <span v-if="Number(budget.remaining_amount) >= 0">
                                {{ formatCurrency(budget.remaining_amount) }}
                                remaining
                            </span>
                            <span
                                v-else
                                class="font-medium text-rose-600 dark:text-rose-400"
                            >
                                Over budget by
                                {{
                                    formatCurrency(
                                        Math.abs(
                                            Number(budget.remaining_amount),
                                        ),
                                    )
                                }}
                            </span>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-1">
                        <Button
                            size="sm"
                            variant="outline"
                            @click="openEdit(budget)"
                        >
                            <Pencil class="size-3.5" />
                            Edit
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            @click="confirmDelete(budget)"
                        >
                            <Trash2 class="size-3.5 text-rose-500" />
                            Delete
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Create / Edit Budget Modal -->
        <Dialog v-model:open="modalOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {{ editingBudget ? 'Edit Budget' : 'Create Budget' }}
                    </DialogTitle>
                    <DialogDescription>
                        Spending is automatically calculated from your expense
                        transactions during the selected window.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submit">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="budget-category"
                                >Expense Category</Label
                            >
                            <select
                                id="budget-category"
                                v-model="form.category_id"
                                class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs"
                                required
                            >
                                <option
                                    v-for="cat in expenseCategories"
                                    :key="cat.id"
                                    :value="String(cat.id)"
                                >
                                    {{ cat.name }}
                                </option>
                            </select>
                            <InputError :message="form.errors.category_id" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="budget-period">Period</Label>
                            <select
                                id="budget-period"
                                v-model="form.period"
                                class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs"
                                required
                            >
                                <option value="weekly">Weekly</option>
                                <option value="monthly">Monthly</option>
                                <option value="yearly">Yearly</option>
                            </select>
                            <InputError :message="form.errors.period" />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="budget-name"
                                >Budget Label (Optional)</Label
                            >
                            <Input
                                id="budget-name"
                                v-model="form.name"
                                placeholder="e.g., Monthly Dining"
                            />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="budget-limit"
                                >Spending Limit (USD)</Label
                            >
                            <Input
                                id="budget-limit"
                                v-model="form.amount_limit"
                                type="number"
                                step="0.01"
                                min="0.01"
                                placeholder="400.00"
                                required
                            />
                            <InputError :message="form.errors.amount_limit" />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="budget-start"
                                >Start Date (Optional)</Label
                            >
                            <Input
                                id="budget-start"
                                v-model="form.starts_on"
                                type="date"
                            />
                            <InputError :message="form.errors.starts_on" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="budget-end">End Date (Optional)</Label>
                            <Input
                                id="budget-end"
                                v-model="form.ends_on"
                                type="date"
                            />
                            <InputError :message="form.errors.ends_on" />
                        </div>
                    </div>

                    <p class="text-xs text-muted-foreground">
                        Leave dates blank to automatically track the current
                        week, month, or year.
                    </p>

                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="modalOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="form.processing">
                            <Spinner v-if="form.processing" />
                            {{
                                editingBudget ? 'Save Budget' : 'Create Budget'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete Budget?"
            description="This removes the spending cap alert without deleting any underlying transactions."
            confirm-label="Delete Budget"
            :processing="deleteProcessing"
            @confirm="executeDelete"
        />
    </div>
</template>
