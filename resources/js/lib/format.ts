export function formatCurrency(
    value: string | number | null | undefined,
    currency = 'USD',
): string {
    const numeric = Number(value ?? 0);
    const safeNumber = Number.isFinite(numeric) ? numeric : 0;

    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency,
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(safeNumber);
}

export function formatSignedCurrency(
    value: string | number,
    isCredit: boolean,
    currency = 'USD',
): string {
    const formatted = formatCurrency(Math.abs(Number(value)), currency);

    return `${isCredit ? '+' : '-'}${formatted}`;
}

export function formatPercentage(value: number): string {
    return `${Math.round(value * 10) / 10}%`;
}
