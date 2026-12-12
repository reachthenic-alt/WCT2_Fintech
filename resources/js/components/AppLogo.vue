<script setup lang="ts">
import { Wallet } from '@lucide/vue';
</script>

<template>
    <div class="flex items-center gap-2.5">
        <div
            class="flex aspect-square size-8 items-center justify-center rounded-lg bg-emerald-600 text-white shadow-xs dark:bg-emerald-500"
        >
            <Wallet class="size-4.5" />
        </div>
        <div class="grid flex-1 text-left text-sm leading-tight">
            <span class="truncate font-semibold tracking-tight">FinTech</span>
            <span class="truncate text-[11px] text-muted-foreground"
                >Digital Wallet</span
            >
        </div>
    </div>
</template>
