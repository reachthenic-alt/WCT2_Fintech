<script setup lang="ts">
import { computed } from 'vue';
import { formatCurrency } from '@/lib/format';

const props = defineProps<{
    data: {
        month: string;
        income: number;
        expenses: number;
    }[];
}>();

const maxValue = computed(() => {
    const peak = props.data.reduce((max, item) => {
        return Math.max(max, item.income, item.expenses);
    }, 0);

    return peak > 0 ? peak * 1.15 : 1000;
});

function barHeight(value: number): number {
    if (value <= 0) {
        return 2;
    }

    return Math.max(4, Math.round((value / maxValue.value) * 140));
}
</script>

<template>
    <div class="space-y-4">
        <div class="flex items-center justify-end gap-4 text-xs">
            <div class="flex items-center gap-1.5">
                <span class="size-2.5 rounded-full bg-primary" />
                <span class="text-muted-foreground">Inflow</span>
            </div>
            <div class="flex items-center gap-1.5">
                <span class="size-2.5 rounded-full bg-rose-500/85" />
                <span class="text-muted-foreground">Outflow</span>
            </div>
        </div>

        <div class="grid grid-cols-6 items-end gap-3 pt-2">
            <div
                v-for="item in data"
                :key="item.month"
                class="group flex flex-col items-center gap-2"
            >
                <div
                    class="relative flex h-40 w-full items-end justify-center gap-1.5 rounded-lg border border-border/60 bg-muted/20 px-2 pb-2"
                >
                    <div
                        class="w-3.5 rounded-t-sm bg-primary transition-all duration-300 group-hover:opacity-85 sm:w-4"
                        :style="{ height: `${barHeight(item.income)}px` }"
                        :title="`Inflow: ${formatCurrency(item.income)}`"
                    />
                    <div
                        class="w-3.5 rounded-t-sm bg-rose-500/85 transition-all duration-300 group-hover:bg-rose-400 sm:w-4"
                        :style="{ height: `${barHeight(item.expenses)}px` }"
                        :title="`Outflow: ${formatCurrency(item.expenses)}`"
                    />
                </div>
                <div class="text-center">
                    <div class="text-xs font-medium text-foreground">
                        {{ item.month }}
                    </div>
                    <div
                        class="hidden text-[10px] text-muted-foreground tabular-nums sm:block"
                    >
                        {{ formatCurrency(item.income - item.expenses) }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
