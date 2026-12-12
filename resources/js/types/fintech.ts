export type WalletStatus = 'active' | 'frozen' | 'closed';

export type WalletItem = {
    id: number;
    name: string;
    currency: string;
    balance: string;
    status: WalletStatus;
    status_label?: string;
    is_primary: boolean;
    transactions_count?: number;
    created_at?: string | null;
};

export type CategoryType = 'income' | 'expense';

export type CategoryItem = {
    id: number;
    name: string;
    slug?: string;
    type: CategoryType;
    type_label?: string;
    icon: string | null;
    color: string;
    is_system?: boolean;
    transactions_count?: number;
    budgets_count?: number;
};

export type TransactionType =
    | 'income'
    | 'expense'
    | 'transfer_in'
    | 'transfer_out'
    | 'savings_deposit'
    | 'savings_withdrawal';

export type TransactionItem = {
    id: number;
    wallet_id?: number;
    category_id?: number | null;
    transfer_id?: number | null;
    type: TransactionType;
    type_label: string;
    is_credit?: boolean;
    is_editable?: boolean;
    amount: string;
    balance_after: string | null;
    description: string;
    reference: string;
    occurred_at: string;
    occurred_date: string;
    occurred_time?: string;
    category: {
        id: number;
        name: string;
        color: string;
        icon?: string | null;
    } | null;
    wallet: {
        id: number;
        name: string;
        currency: string;
    };
};

export type BudgetSummaryItem = {
    id: number;
    name: string;
    category_id: number;
    category: {
        id: number;
        name: string;
        color: string;
        icon: string | null;
    };
    period: 'weekly' | 'monthly' | 'yearly';
    period_label: string;
    starts_on: string;
    ends_on: string;
    amount_limit: string;
    spent_amount: string;
    remaining_amount: string;
    percentage_used: number;
    is_exceeded: boolean;
    is_near_limit: boolean;
};

export type SavingsGoalItem = {
    id: number;
    name: string;
    wallet_id?: number | null;
    wallet_name?: string | null;
    target_amount: string;
    current_amount: string;
    remaining_amount?: number;
    percentage: number;
    target_date: string | null;
    target_date_formatted?: string | null;
    status: 'active' | 'completed' | 'paused';
    status_label?: string;
    color: string;
};

export type TransferRecord = {
    id: number;
    reference: string;
    amount: string;
    note: string | null;
    status: 'completed' | 'failed' | 'reversed';
    status_label: string;
    direction: 'sent' | 'received';
    executed_at: string;
    sender: {
        id: number;
        name: string;
        email: string;
    } | null;
    receiver: {
        id: number;
        name: string;
        email: string;
    } | null;
    sender_wallet: string | null;
    receiver_wallet: string | null;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
};

export type DashboardSummary = {
    periodLabel: string;
    kpis: {
        totalBalance: string;
        monthlyIncome: string;
        monthlyExpenses: string;
        netChange: string;
        directIncome: string;
        directExpenses: string;
        transfersIn: string;
        transfersOut: string;
        walletCount: number;
    };
    wallets: WalletItem[];
    spendingByCategory: {
        name: string;
        color: string;
        total: string;
        percentage: number;
    }[];
    cashflowTrend: {
        month: string;
        income: number;
        expenses: number;
    }[];
    recentTransactions: TransactionItem[];
    budgets: BudgetSummaryItem[];
    savingsGoals: SavingsGoalItem[];
};
