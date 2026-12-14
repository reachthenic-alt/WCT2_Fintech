<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, ShieldCheck, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import CategoryController from '@/actions/App/Http/Controllers/CategoryController';
import ConfirmDialog from '@/components/fintech/ConfirmDialog.vue';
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
import { index as categoriesIndex } from '@/routes/categories';
import type { CategoryItem } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Categories',
                href: categoriesIndex(),
            },
        ],
    },
});

const props = defineProps<{
    categories: CategoryItem[];
}>();

const incomeCategories = computed(() =>
    props.categories.filter((c) => c.type === 'income'),
);
const expenseCategories = computed(() =>
    props.categories.filter((c) => c.type === 'expense'),
);

const colorPresets = [
    '#2563EB',
    '#0284C7',
    '#4F46E5',
    '#7C3AED',
    '#059669',
    '#0F766E',
    '#DB2777',
    '#EA580C',
    '#DC2626',
    '#475569',
];

const modalOpen = ref(false);
const editingCategory = ref<CategoryItem | null>(null);
const deleteDialogOpen = ref(false);
const deletingCategory = ref<CategoryItem | null>(null);
const deleteProcessing = ref(false);

const form = useForm({
    name: '',
    type: 'expense' as 'income' | 'expense',
    color: '#2563EB',
});

function openCreate(): void {
    editingCategory.value = null;
    form.name = '';
    form.type = 'expense';
    form.color = '#2563EB';
    form.clearErrors();
    modalOpen.value = true;
}

function openEdit(cat: CategoryItem): void {
    editingCategory.value = cat;
    form.name = cat.name;
    form.type = cat.type;
    form.color = cat.color;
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

    if (editingCategory.value) {
        form.patch(
            CategoryController.update.url(editingCategory.value.id),
            options,
        );
    } else {
        form.post(CategoryController.store.url(), options);
    }
}

function confirmDelete(cat: CategoryItem): void {
    deletingCategory.value = cat;
    deleteDialogOpen.value = true;
}

function executeDelete(): void {
    if (!deletingCategory.value) {
        return;
    }

    deleteProcessing.value = true;

    router.delete(CategoryController.destroy.url(deletingCategory.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            deleteDialogOpen.value = false;
            deletingCategory.value = null;
        },
    });
}
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <Head title="Categories" />

        <div
            class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Categories</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Organize income and expense flows with built-in system
                    categories or custom labels.
                </p>
            </div>

            <Button @click="openCreate">
                <Plus class="size-4" />
                Custom Category
            </Button>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <!-- Income Categories -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-emerald-600 dark:text-emerald-400">
                        Income Categories
                    </CardTitle>
                    <CardDescription>
                        Sources of incoming wallet funds
                    </CardDescription>
                </CardHeader>
                <CardContent class="divide-y divide-border">
                    <div
                        v-for="cat in incomeCategories"
                        :key="cat.id"
                        class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                    >
                        <div class="flex items-center gap-3">
                            <span
                                class="size-3.5 rounded-full"
                                :style="{ backgroundColor: cat.color }"
                            />
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="text-sm font-medium">{{
                                        cat.name
                                    }}</span>
                                    <Badge
                                        v-if="cat.is_system"
                                        variant="secondary"
                                        class="text-[10px]"
                                    >
                                        <ShieldCheck class="size-3" />
                                        System
                                    </Badge>
                                    <Badge
                                        v-else
                                        variant="outline"
                                        class="text-[10px]"
                                    >
                                        Custom
                                    </Badge>
                                </div>
                                <p class="text-xs text-muted-foreground">
                                    {{ cat.transactions_count ?? 0 }}
                                    transactions
                                </p>
                            </div>
                        </div>

                        <div
                            v-if="!cat.is_system"
                            class="flex items-center gap-1"
                        >
                            <Button
                                size="icon-sm"
                                variant="ghost"
                                @click="openEdit(cat)"
                            >
                                <Pencil class="size-3.5" />
                            </Button>
                            <Button
                                size="icon-sm"
                                variant="ghost"
                                @click="confirmDelete(cat)"
                            >
                                <Trash2 class="size-3.5 text-rose-500" />
                            </Button>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- Expense Categories -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-rose-600 dark:text-rose-400">
                        Expense Categories
                    </CardTitle>
                    <CardDescription>
                        Spending buckets used for tracking & budgets
                    </CardDescription>
                </CardHeader>
                <CardContent class="divide-y divide-border">
                    <div
                        v-for="cat in expenseCategories"
                        :key="cat.id"
                        class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                    >
                        <div class="flex items-center gap-3">
                            <span
                                class="size-3.5 rounded-full"
                                :style="{ backgroundColor: cat.color }"
                            />
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="text-sm font-medium">{{
                                        cat.name
                                    }}</span>
                                    <Badge
                                        v-if="cat.is_system"
                                        variant="secondary"
                                        class="text-[10px]"
                                    >
                                        <ShieldCheck class="size-3" />
                                        System
                                    </Badge>
                                    <Badge
                                        v-else
                                        variant="outline"
                                        class="text-[10px]"
                                    >
                                        Custom
                                    </Badge>
                                </div>
                                <p class="text-xs text-muted-foreground">
                                    {{ cat.transactions_count ?? 0 }}
                                    transactions ·
                                    {{ cat.budgets_count ?? 0 }} budgets
                                </p>
                            </div>
                        </div>

                        <div
                            v-if="!cat.is_system"
                            class="flex items-center gap-1"
                        >
                            <Button
                                size="icon-sm"
                                variant="ghost"
                                @click="openEdit(cat)"
                            >
                                <Pencil class="size-3.5" />
                            </Button>
                            <Button
                                size="icon-sm"
                                variant="ghost"
                                @click="confirmDelete(cat)"
                            >
                                <Trash2 class="size-3.5 text-rose-500" />
                            </Button>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Create / Edit Modal -->
        <Dialog v-model:open="modalOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            editingCategory
                                ? 'Edit Custom Category'
                                : 'New Custom Category'
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        Custom categories belong strictly to your account.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="submit">
                    <div v-if="!editingCategory" class="grid gap-2">
                        <Label>Type</Label>
                        <div
                            class="grid grid-cols-2 gap-2 rounded-lg bg-muted p-1"
                        >
                            <button
                                type="button"
                                class="rounded-md px-3 py-1.5 text-sm font-medium transition"
                                :class="
                                    form.type === 'expense'
                                        ? 'bg-background shadow-xs'
                                        : 'text-muted-foreground'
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
                                        ? 'bg-background shadow-xs'
                                        : 'text-muted-foreground'
                                "
                                @click="form.type = 'income'"
                            >
                                Income
                            </button>
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label for="cat-name">Category Name</Label>
                        <Input
                            id="cat-name"
                            v-model="form.name"
                            placeholder="e.g., Subscriptions"
                            required
                        />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Badge Color</Label>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="preset in colorPresets"
                                :key="preset"
                                type="button"
                                class="size-7 rounded-full border-2 transition"
                                :class="
                                    form.color === preset
                                        ? 'scale-110 border-foreground'
                                        : 'border-transparent'
                                "
                                :style="{ backgroundColor: preset }"
                                @click="form.color = preset"
                            />
                        </div>
                        <InputError :message="form.errors.color" />
                    </div>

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
                                editingCategory
                                    ? 'Save Category'
                                    : 'Create Category'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            v-model:open="deleteDialogOpen"
            title="Delete Custom Category?"
            description="Only categories without existing transactions or budgets can be removed."
            confirm-label="Delete Category"
            :processing="deleteProcessing"
            @confirm="executeDelete"
        />
    </div>
</template>
