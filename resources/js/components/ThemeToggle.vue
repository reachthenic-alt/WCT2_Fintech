<script setup lang="ts">
import { Check, Monitor, Moon, Sun } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAppearance } from '@/composables/useAppearance';

const { appearance, updateAppearance } = useAppearance();

const modes = [
    { value: 'dark', label: 'Dark', icon: Moon },
    { value: 'light', label: 'Light', icon: Sun },
    { value: 'system', label: 'System', icon: Monitor },
] as const;
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="h-8 gap-1.5 px-2.5 text-xs font-medium"
                aria-label="Theme mode"
                data-test="theme-toggle-button"
            >
                <Moon v-if="appearance === 'dark'" class="size-3.5" />
                <Sun v-else-if="appearance === 'light'" class="size-3.5" />
                <Monitor v-else class="size-3.5" />
                <span class="hidden capitalize sm:inline">{{
                    appearance
                }}</span>
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-36">
            <DropdownMenuItem
                v-for="mode in modes"
                :key="mode.value"
                class="flex cursor-pointer items-center justify-between"
                @click="updateAppearance(mode.value)"
            >
                <span class="flex items-center gap-2">
                    <component :is="mode.icon" class="size-4" />
                    <span>{{ mode.label }}</span>
                </span>
                <Check
                    v-if="appearance === mode.value"
                    class="size-3.5 text-primary"
                />
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
