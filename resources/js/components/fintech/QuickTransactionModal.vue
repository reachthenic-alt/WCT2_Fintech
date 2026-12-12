<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import TransactionController from '@/actions/App/Http/Controllers/TransactionController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { formatCurrency } from '@/lib/format';
import type { CategoryItem, TransactionItem, WalletItem } from '@/types';

const props = withDefaults(
    defineProps<{
        open: boolean;
        wallets: WalletItem[];
        categories: CategoryItem[];
        defaultType?: 'income' | 'expense';
        editingTransaction?: TransactionItem | null;
    }>(),
    {
        defaultType: 'expense',
        editingTransaction: null,
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const activeWallets = computed(() =>
    props.wallets.filter((wallet) => wallet.status === 'active'),
);

function localNowInput(): string {
    const now = new Date();
    const offset = now.getTimezoneOffset();
    const local = new Date(now.getTime() - offset * 60000);

    return local.toISOString().slice(0, 16);
}

const form = useForm({
    wallet_id: '',
    category_id: '',
    type: 'expense' as 'income' | 'expense',
    amount: '',
    description: '',
    occurred_at: localNowInput(),
});

const filteredCategories = computed(() =>
    props.categories.filter((category) => category.type === form.type),
);

function syncFormFromProps(): void {
    if (props.editingTransaction) {
        const txType =
            props.editingTransaction.type === 'income' ? 'income' : 'expense';
        form.type = txType;
        form.wallet_id = String(
            props.editingTransaction.wallet_id ??
                props.editingTransaction.wallet.id,
        );
        form.category_id = props.editingTransaction.category_id
            ? String(props.editingTransaction.category_id)
            : '';
        form.amount = props.editingTransaction.amount;
        form.description = props.editingTransaction.description;
        form.occurred_at = props.editingTransaction.occurred_at.slice(0, 16);
    } else {
        form.type = props.defaultType;
        const primaryWallet =
            activeWallets.value.find((w) => w.is_primary) ??
            activeWallets.value[0];
        form.wallet_id = primaryWallet ? String(primaryWallet.id) : '';
        const matchingCategory = props.categories.find(
            (c) => c.type === props.defaultType,
        );
        form.category_id = matchingCategory ? String(matchingCategory.id) : '';
        form.amount = '';
        form.description = '';
        form.occurred_at = localNowInput();
    }

    form.clearErrors();
}

watch(
    () => [props.open, props.editingTransaction, props.defaultType] as const,
    ([isOpen]) => {
        if (isOpen) {
            syncFormFromProps();
        }
    },
    { immediate: true },
);

watch(
    () => form.type,
    (nextType) => {
        const currentStillValid = props.categories.some(
            (c) => String(c.id) === form.category_id && c.type === nextType,
        );

        if (!currentStillValid) {
            const firstMatch = props.categories.find(
                (c) => c.type === nextType,
            );
            form.category_id = firstMatch ? String(firstMatch.id) : '';
        }
    },
);

function submit(): void {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            emit('update:open', false);
            form.reset();
        },
    };

    if (props.editingTransaction) {
        form.patch(
            TransactionController.update.url(props.editingTransaction.id),
            options,
        );
    } else {
        form.post(TransactionController.store.url(), options);
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>
                    {{
                        editingTransaction
                            ? 'Edit Transaction'
                            : 'Record Transaction'
                    }}
                </DialogTitle>
                <DialogDescription>
                    {{
                        editingTransaction
                            ? 'Update details and recalculate your wallet balance automatically.'
                            : 'Log an income or expense entry to keep your wallet ledger accurate.'
                    }}
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-4" @submit.prevent="submit">
                <div class="grid grid-cols-2 gap-2 rounded-lg bg-muted p-1">
                    <button
                        type="button"
                        class="rounded-md px-3 py-1.5 text-sm font-medium transition"
                        :class="
                            form.type === 'expense'
                                ? 'bg-background text-rose-600 shadow-xs dark:text-rose-400'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="form.type = 'expense'"
                    >
                        Expense
                    </button>
                    <button
                        type="button"
                        class="rounded-md px-3 py-1.5 text-sm font-medium transition"
                        :class="
                            form.type === 'income'
                                ? 'bg-background text-emerald-600 shadow-xs dark:text-emerald-400'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="form.type = 'income'"
                    >
                        Income
                    </button>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="tx-wallet">Wallet</Label>
                        <Select v-model="form.wallet_id">
                            <SelectTrigger id="tx-wallet">
                                <SelectValue placeholder="Select wallet" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="wallet in activeWallets"
                                    :key="wallet.id"
                                    :value="String(wallet.id)"
                                >
                                    {{ wallet.name }} ({{
                                        formatCurrency(
                                            wallet.balance,
                                            wallet.currency,
                                        )
                                    }})
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="form.errors.wallet_id" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="tx-category">Category</Label>
                        <Select v-model="form.category_id">
                            <SelectTrigger id="tx-category">
                                <SelectValue placeholder="Select category" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="cat in filteredCategories"
                                    :key="cat.id"
                                    :value="String(cat.id)"
                                >
                                    {{ cat.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="form.errors.category_id" />
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="tx-amount">Amount (USD)</Label>
                        <Input
                            id="tx-amount"
                            v-model="form.amount"
                            type="number"
                            step="0.01"
                            min="0.01"
                            placeholder="0.00"
                            required
                        />
                        <InputError :message="form.errors.amount" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="tx-date">Date & Time</Label>
                        <Input
                            id="tx-date"
                            v-model="form.occurred_at"
                            type="datetime-local"
                            required
                        />
                        <InputError :message="form.errors.occurred_at" />
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="tx-description">Description</Label>
                    <Input
                        id="tx-description"
                        v-model="form.description"
                        type="text"
                        maxlength="255"
                        placeholder="e.g., Weekly groceries or freelance milestone"
                        required
                    />
                    <InputError :message="form.errors.description" />
                </div>

                <DialogFooter class="gap-2 pt-2">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        @click="emit('update:open', false)"
                    >
                        Cancel
                    </Button>
                    <Button type="submit" :disabled="form.processing">
                        <Spinner v-if="form.processing" />
                        {{
                            editingTransaction
                                ? 'Save Changes'
                                : 'Record Transaction'
                        }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
