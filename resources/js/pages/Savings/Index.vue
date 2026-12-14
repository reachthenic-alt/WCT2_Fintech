<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    ArrowDownToLine,
    ArrowUpFromLine,
    Calendar,
    CheckCircle2,
    Pencil,
    Plus,
    Target,
    Trash2,
} from '@lucide/vue';
import { ref } from 'vue';
import SavingsGoalController from '@/actions/App/Http/Controllers/SavingsGoalController';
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
import { index as savingsIndex } from '@/routes/savings';
import type { SavingsGoalItem, WalletItem } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Savings Goals',
                href: savingsIndex(),
            },
        ],
    },
});

const props = defineProps<{
    goals: SavingsGoalItem[];
    overview: {
        totalTarget: string;
        totalSaved: string;
        overallPercentage: number;
        completedCount: number;
    };
    wallets: WalletItem[];
}>();

const colorPresets = [
    '#2563EB',
    '#0284C7',
    '#4F46E5',
    '#7C3AED',
    '#0F766E',
    '#EA580C',
];

const modalOpen = ref(false);
const editingGoal = ref<SavingsGoalItem | null>(null);
const movementOpen = ref(false);
const movementMode = ref<'contribute' | 'withdraw'>('contribute');
const movementGoal = ref<SavingsGoalItem | null>(null);
const deleteDialogOpen = ref(false);
const deletingGoal = ref<SavingsGoalItem | null>(null);
const deleteProcessing = ref(false);

const goalForm = useForm({
    name: '',
    target_amount: '',
    wallet_id: '',
    target_date: '',
    status: 'active' as 'active' | 'completed' | 'paused',
    color: '#2563EB',
    initial_deposit: '',
});

const movementForm = useForm({
    wallet_id: '',
    amount: '',
});

function openCreate(): void {
    editingGoal.value = null;
    goalForm.name = '';
    goalForm.target_amount = '';
    goalForm.wallet_id = props.wallets[0] ? String(props.wallets[0].id) : '';
    goalForm.target_date = '';
    goalForm.status = 'active';
    goalForm.color = '#2563EB';
    goalForm.initial_deposit = '';
    goalForm.clearErrors();
    modalOpen.value = true;
}

function openEdit(goal: SavingsGoalItem): void {
    editingGoal.value = goal;
    goalForm.name = goal.name;
    goalForm.target_amount = goal.target_amount;
    goalForm.wallet_id = goal.wallet_id ? String(goal.wallet_id) : '';
    goalForm.target_date = goal.target_date ?? '';
    goalForm.status = goal.status;
    goalForm.color = goal.color;
    goalForm.initial_deposit = '';
    goalForm.clearErrors();
    modalOpen.value = true;
}

function submitGoal(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            modalOpen.value = false;
            goalForm.reset();
        },
    };

    if (editingGoal.value) {
        goalForm.patch(
            SavingsGoalController.update.url(editingGoal.value.id),
            options,
        );
    } else {
        goalForm.post(SavingsGoalController.store.url(), options);
    }
}

function openMovement(
    goal: SavingsGoalItem,
    mode: 'contribute' | 'withdraw',
): void {
    movementGoal.value = goal;
    movementMode.value = mode;
    const defaultWallet =
        props.wallets.find((w) => w.id === goal.wallet_id) ?? props.wallets[0];
    movementForm.wallet_id = defaultWallet ? String(defaultWallet.id) : '';
    movementForm.amount = '';
    movementForm.clearErrors();
    movementOpen.value = true;
}

function submitMovement(): void {
    if (!movementGoal.value) {
        return;
    }

    const url =
        movementMode.value === 'contribute'
            ? SavingsGoalController.contribute.url(movementGoal.value.id)
            : SavingsGoalController.withdraw.url(movementGoal.value.id);

    movementForm.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            movementOpen.value = false;
            movementForm.reset();
        },
    });
}

function confirmDelete(goal: SavingsGoalItem): void {
    deletingGoal.value = goal;
    deleteDialogOpen.value = true;
}

function executeDelete(): void {
    if (!deletingGoal.value) {
        return;
    }

    deleteProcessing.value = true;

    router.delete(SavingsGoalController.destroy.url(deletingGoal.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
            deletingGoal.value = null;
        },
    });
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <Head title="Savings Goals" />

        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Savings Goals</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Earmark virtual funds toward milestones and track progress
                    atomically against your wallets.
                </p>
            </div>

            <Button @click="openCreate">
                <Plus class="size-4" />
                New Savings Goal
            </Button>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card class="border-t-2 border-primary/30 border-t-primary">
                <CardHeader class="pb-1">
                    <CardDescription>Total Saved</CardDescription>
                    <CardTitle
                        class="text-2xl font-bold text-primary tabular-nums"
                    >
                        {{ formatCurrency(overview.totalSaved) }}
                    </CardTitle>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader class="pb-1">
                    <CardDescription>Combined Target</CardDescription>
                    <CardTitle class="text-2xl font-bold tabular-nums">
                        {{ formatCurrency(overview.totalTarget) }}
                    </CardTitle>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader class="pb-1">
                    <CardDescription>Overall Progress</CardDescription>
                    <CardTitle class="text-2xl font-bold tabular-nums">
                        {{ formatPercentage(overview.overallPercentage) }}
                    </CardTitle>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader class="pb-1">
                    <CardDescription>Completed Goals</CardDescription>
                    <CardTitle class="text-2xl font-bold tabular-nums">
                        {{ overview.completedCount }}
                    </CardTitle>
                </CardHeader>
            </Card>
        </div>

        <EmptyState
            v-if="goals.length === 0"
            :icon="Target"
            title="No savings goals yet"
            description="Create a goal such as New Laptop or Emergency Fund and allocate funds from your wallet."
        >
            <template #action>
                <Button @click="openCreate">Create First Goal</Button>
            </template>
        </EmptyState>

        <div v-else class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <Card
                v-for="goal in goals"
                :key="goal.id"
                class="flex flex-col justify-between"
            >
                <CardHeader>
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-2">
                                <span
                                    class="size-3 rounded-full"
                                    :style="{ backgroundColor: goal.color }"
                                />
                                <CardTitle class="text-lg">{{
                                    goal.name
                                }}</CardTitle>
                            </div>
                            <CardDescription
                                class="mt-1 flex items-center gap-1.5"
                            >
                                <Calendar class="size-3.5" />
                                {{
                                    goal.target_date_formatted
                                        ? `Target ${goal.target_date_formatted}`
                                        : 'No target date'
                                }}
                            </CardDescription>
                        </div>

                        <Badge
                            :variant="
                                goal.status === 'completed'
                                    ? 'default'
                                    : 'secondary'
                            "
                            class="gap-1 capitalize"
                        >
                            <CheckCircle2
                                v-if="goal.status === 'completed'"
                                class="size-3"
                            />
                            {{ goal.status_label ?? goal.status }}
                        </Badge>
                    </div>
                </CardHeader>

                <CardContent class="space-y-4">
                    <div class="space-y-2">
                        <div class="flex items-baseline justify-between">
                            <div>
                                <p class="text-xs text-muted-foreground">
                                    Saved
                                </p>
                                <p class="text-xl font-bold tabular-nums">
                                    {{ formatCurrency(goal.current_amount) }}
                                </p>
                            </div>
                            <div class="text-right">
                                <p class="text-xs text-muted-foreground">
                                    Target
                                </p>
                                <p class="text-sm font-semibold tabular-nums">
                                    {{ formatCurrency(goal.target_amount) }}
                                </p>
                            </div>
                        </div>

                        <div
                            class="h-2.5 w-full overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full transition-all duration-300"
                                :style="{
                                    width: `${goal.percentage}%`,
                                    backgroundColor: goal.color,
                                }"
                            />
                        </div>

                        <div
                            class="flex items-center justify-between text-xs text-muted-foreground tabular-nums"
                        >
                            <span>{{ formatPercentage(goal.percentage) }}</span>
                            <span>
                                {{ formatCurrency(goal.remaining_amount ?? 0) }}
                                to go
                            </span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <Button
                            size="sm"
                            @click="openMovement(goal, 'contribute')"
                        >
                            <ArrowDownToLine class="size-3.5" />
                            Contribute
                        </Button>
                        <Button
                            v-if="Number(goal.current_amount) > 0"
                            size="sm"
                            variant="outline"
                            @click="openMovement(goal, 'withdraw')"
                        >
                            <ArrowUpFromLine class="size-3.5" />
                            Withdraw
                        </Button>
                        <Button
                            size="icon-sm"
                            variant="ghost"
                            aria-label="Edit goal"
                            @click="openEdit(goal)"
                        >
                            <Pencil class="size-3.5" />
                        </Button>
                        <Button
                            size="icon-sm"
                            variant="ghost"
                            aria-label="Delete goal"
                            @click="confirmDelete(goal)"
                        >
                            <Trash2 class="size-3.5 text-negative" />
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Create / Edit Goal Modal -->
        <Dialog v-model:open="modalOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            editingGoal
                                ? 'Edit Savings Goal'
                                : 'New Savings Goal'
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        Set a clear target amount and optional target date.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitGoal">
                    <div class="grid gap-2">
                        <Label for="goal-name">Goal Name</Label>
                        <Input
                            id="goal-name"
                            v-model="goalForm.name"
                            placeholder="e.g., New Laptop"
                            required
                        />
                        <InputError :message="goalForm.errors.name" />
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="goal-target">Target Amount (USD)</Label>
                            <Input
                                id="goal-target"
                                v-model="goalForm.target_amount"
                                type="number"
                                step="0.01"
                                min="0.01"
                                placeholder="1000.00"
                                required
                            />
                            <InputError
                                :message="goalForm.errors.target_amount"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="goal-date"
                                >Target Date (Optional)</Label
                            >
                            <Input
                                id="goal-date"
                                v-model="goalForm.target_date"
                                type="date"
                            />
                            <InputError
                                :message="goalForm.errors.target_date"
                            />
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="goal-wallet">Preferred Wallet</Label>
                            <select
                                id="goal-wallet"
                                v-model="goalForm.wallet_id"
                                class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs"
                            >
                                <option value="">Any active wallet</option>
                                <option
                                    v-for="wallet in wallets"
                                    :key="wallet.id"
                                    :value="String(wallet.id)"
                                >
                                    {{ wallet.name }} ({{
                                        formatCurrency(
                                            wallet.balance,
                                            wallet.currency,
                                        )
                                    }})
                                </option>
                            </select>
                            <InputError :message="goalForm.errors.wallet_id" />
                        </div>

                        <div v-if="!editingGoal" class="grid gap-2">
                            <Label for="goal-initial"
                                >Initial Deposit (Optional)</Label
                            >
                            <Input
                                id="goal-initial"
                                v-model="goalForm.initial_deposit"
                                type="number"
                                step="0.01"
                                min="0"
                                placeholder="0.00"
                            />
                            <InputError
                                :message="goalForm.errors.initial_deposit"
                            />
                        </div>

                        <div v-else class="grid gap-2">
                            <Label for="goal-status">Goal Status</Label>
                            <select
                                id="goal-status"
                                v-model="goalForm.status"
                                class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs"
                            >
                                <option value="active">Active</option>
                                <option value="paused">Paused</option>
                            </select>
                            <InputError :message="goalForm.errors.status" />
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label>Accent Color</Label>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="preset in colorPresets"
                                :key="preset"
                                type="button"
                                class="size-7 rounded-full border-2 transition"
                                :class="
                                    goalForm.color === preset
                                        ? 'scale-110 border-foreground'
                                        : 'border-transparent'
                                "
                                :style="{ backgroundColor: preset }"
                                @click="goalForm.color = preset"
                            />
                        </div>
                    </div>

                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="modalOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="goalForm.processing">
                            <Spinner v-if="goalForm.processing" />
                            {{ editingGoal ? 'Save Goal' : 'Create Goal' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Contribute / Withdraw Modal -->
        <Dialog v-model:open="movementOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            movementMode === 'contribute'
                                ? `Contribute to ${movementGoal?.name}`
                                : `Withdraw from ${movementGoal?.name}`
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        {{
                            movementMode === 'contribute'
                                ? 'Moves virtual funds from your selected wallet into this savings goal.'
                                : 'Returns saved funds back to your selected active wallet.'
                        }}
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submitMovement">
                    <div class="grid gap-2">
                        <Label for="movement-wallet">Wallet</Label>
                        <select
                            id="movement-wallet"
                            v-model="movementForm.wallet_id"
                            class="flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-xs"
                            required
                        >
                            <option
                                v-for="wallet in wallets"
                                :key="wallet.id"
                                :value="String(wallet.id)"
                            >
                                {{ wallet.name }} ({{
                                    formatCurrency(
                                        wallet.balance,
                                        wallet.currency,
                                    )
                                }})
                            </option>
                        </select>
                        <InputError :message="movementForm.errors.wallet_id" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="movement-amount">Amount (USD)</Label>
                        <Input
                            id="movement-amount"
                            v-model="movementForm.amount"
                            type="number"
                            step="0.01"
                            min="0.01"
                            placeholder="50.00"
                            required
                        />
                        <InputError :message="movementForm.errors.amount" />
                    </div>

                    <DialogFooter class="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="movementOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="movementForm.processing"
                        >
                            <Spinner v-if="movementForm.processing" />
                            {{
                                movementMode === 'contribute'
                                    ? 'Confirm Contribution'
                                    : 'Confirm Withdrawal'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete Savings Goal?"
            description="Deleting this goal will automatically return any remaining saved balance back to your active wallet."
            confirm-label="Delete Goal"
            :processing="deleteProcessing"
            @confirm="executeDelete"
        />
    </div>
</template>
