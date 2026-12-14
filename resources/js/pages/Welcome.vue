<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeftRight,
    ArrowRight,
    PieChart,
    Send,
    ShieldCheck,
    Target,
    Wallet,
} from '@lucide/vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

const features = [
    {
        icon: Wallet,
        title: 'Digital Wallets',
        description:
            'Manage primary and goal-focused virtual wallets with live balance snapshots and status controls.',
    },
    {
        icon: ArrowLeftRight,
        title: 'Income & Expense Ledger',
        description:
            'Track categorized cashflow with full search, filtering, sorting, and server-verified integrity.',
    },
    {
        icon: PieChart,
        title: 'Smart Budgets',
        description:
            'Set category limits per week, month, or year with instant overspend alerts from real transactions.',
    },
    {
        icon: Target,
        title: 'Savings Goals',
        description:
            'Allocate funds toward personal targets and watch progress bars update atomically.',
    },
    {
        icon: Send,
        title: 'Simulated P2P Transfers',
        description:
            'Send virtual funds between registered users inside atomic PostgreSQL database transactions.',
    },
    {
        icon: ShieldCheck,
        title: 'Security First',
        description:
            'Strict ownership policies, Form Request validation, row-level locking, and decimal precision.',
    },
];
</script>

<template>
    <div class="min-h-screen bg-background text-foreground">
        <Head title="FinTech — Digital Wallet & Personal Finance" />

        <header class="border-b border-border bg-card/80">
            <div
                class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6"
            >
                <Link :href="dashboard()" class="flex items-center gap-2.5">
                    <div
                        class="flex size-9 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-xs"
                    >
                        <Wallet class="size-5" />
                    </div>
                    <div>
                        <span class="text-base font-bold tracking-tight"
                            >FinTech</span
                        >
                        <span
                            class="ml-2 hidden rounded-md border border-primary/25 bg-primary/10 px-2 py-0.5 text-[11px] font-medium text-primary sm:inline-block"
                        >
                            Digital Wallet
                        </span>
                    </div>
                </Link>

                <nav class="flex items-center gap-2 sm:gap-3">
                    <ThemeToggle />
                    <Button v-if="$page.props.auth.user" as-child>
                        <Link :href="dashboard()">
                            Open Dashboard
                            <ArrowRight class="size-4" />
                        </Link>
                    </Button>
                    <template v-else>
                        <Button variant="ghost" as-child>
                            <Link :href="login()">Log in</Link>
                        </Button>
                        <Button as-child>
                            <Link :href="register()">Create account</Link>
                        </Button>
                    </template>
                </nav>
            </div>
        </header>

        <main class="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:py-20">
            <section class="grid items-center gap-10 lg:grid-cols-12">
                <div class="space-y-6 lg:col-span-7">
                    <div
                        class="inline-flex items-center gap-2 rounded-md border border-primary/25 bg-primary/10 px-3 py-1 text-xs font-medium text-primary"
                    >
                        <ShieldCheck class="size-3.5" />
                        WCT Final Project • Personal Finance Control Center
                    </div>

                    <h1
                        class="text-4xl font-bold tracking-tight text-balance sm:text-5xl"
                    >
                        Precision personal finance and digital wallet control.
                    </h1>

                    <p
                        class="max-w-xl text-base leading-relaxed text-muted-foreground sm:text-lg"
                    >
                        Manage virtual wallets, categorize income and expenses,
                        monitor monthly budgets, build savings goals, and test
                        atomic user-to-user transfers—backed by Laravel 13 and
                        PostgreSQL.
                    </p>

                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <Button v-if="$page.props.auth.user" size="lg" as-child>
                            <Link :href="dashboard()">
                                Go to Dashboard
                                <ArrowRight class="size-4" />
                            </Link>
                        </Button>
                        <template v-else>
                            <Button size="lg" as-child>
                                <Link :href="register()">
                                    Start Free Account
                                    <ArrowRight class="size-4" />
                                </Link>
                            </Button>
                            <Button size="lg" variant="outline" as-child>
                                <Link :href="login()">Sign in</Link>
                            </Button>
                        </template>
                    </div>
                </div>

                <div class="lg:col-span-5">
                    <div
                        class="rounded-xl border border-border bg-card p-6 shadow-xs"
                    >
                        <div
                            class="mb-4 flex items-center justify-between border-b border-border pb-4"
                        >
                            <div>
                                <p
                                    class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                                >
                                    Primary Wallet Preview
                                </p>
                                <p
                                    class="mt-1 text-3xl font-bold tracking-tight tabular-nums"
                                >
                                    $4,820.50
                                </p>
                            </div>
                            <span
                                class="rounded-md border border-primary/25 bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary"
                            >
                                Active • USD
                            </span>
                        </div>

                        <div class="space-y-3 text-sm">
                            <p class="font-medium text-foreground">
                                Seeded Demo Accounts
                            </p>
                            <div
                                class="rounded-lg border border-border bg-muted/40 p-3 text-xs"
                            >
                                <div class="font-medium text-foreground">
                                    Alex Morgan (Primary Demo)
                                </div>
                                <div class="mt-0.5 text-muted-foreground">
                                    Email: <code>alex@fintech.demo</code> •
                                    Password: <code>password</code>
                                </div>
                            </div>
                            <div
                                class="rounded-lg border border-border bg-muted/40 p-3 text-xs"
                            >
                                <div class="font-medium text-foreground">
                                    Maya Lin (Transfer Peer)
                                </div>
                                <div class="mt-0.5 text-muted-foreground">
                                    Email: <code>maya@fintech.demo</code> •
                                    Password: <code>password</code>
                                </div>
                            </div>
                            <p class="text-[11px] text-muted-foreground">
                                Note: All balances and transfers are simulated
                                virtual currency for academic demonstration.
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="mt-16 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="feature in features"
                    :key="feature.title"
                    class="rounded-xl border border-border bg-card p-5 transition hover:border-primary/40"
                >
                    <div
                        class="mb-3 flex size-10 items-center justify-center rounded-lg bg-primary/10 text-primary"
                    >
                        <component :is="feature.icon" class="size-5" />
                    </div>
                    <h2 class="text-base font-semibold">{{ feature.title }}</h2>
                    <p
                        class="mt-1.5 text-sm leading-relaxed text-muted-foreground"
                    >
                        {{ feature.description }}
                    </p>
                </div>
            </section>
        </main>
    </div>
</template>
