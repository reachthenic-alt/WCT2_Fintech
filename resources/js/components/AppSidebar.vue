<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    LayoutGrid,
    PieChart,
    Send,
    ShieldCheck,
    Tags,
    Target,
    Wallet,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as budgetsIndex } from '@/routes/budgets';
import { index as categoriesIndex } from '@/routes/categories';
import { index as savingsIndex } from '@/routes/savings';
import { index as transactionsIndex } from '@/routes/transactions';
import { index as transfersIndex } from '@/routes/transfers';
import { index as walletsIndex } from '@/routes/wallets';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Wallets',
        href: walletsIndex(),
        icon: Wallet,
    },
    {
        title: 'Transactions',
        href: transactionsIndex(),
        icon: ArrowLeftRight,
    },
    {
        title: 'Transfers',
        href: transfersIndex(),
        icon: Send,
    },
    {
        title: 'Budgets',
        href: budgetsIndex(),
        icon: PieChart,
    },
    {
        title: 'Savings Goals',
        href: savingsIndex(),
        icon: Target,
    },
    {
        title: 'Categories',
        href: categoriesIndex(),
        icon: Tags,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <div
                class="mx-2 mb-2 flex items-center gap-2 rounded-lg border border-sidebar-border/80 bg-sidebar-accent/40 px-2.5 py-2 text-[11px] text-muted-foreground group-data-[collapsible=icon]:hidden"
            >
                <ShieldCheck class="size-3.5 shrink-0 text-emerald-600" />
                <span>Simulated Wallet Ledger</span>
            </div>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
