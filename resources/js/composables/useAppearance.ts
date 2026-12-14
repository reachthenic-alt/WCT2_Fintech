import type { ComputedRef, Ref } from 'vue';
import { computed, onMounted, ref } from 'vue';
import type { Appearance, ResolvedAppearance } from '@/types';

export type { Appearance, ResolvedAppearance };

export type UseAppearanceReturn = {
    appearance: Ref<Appearance>;
    resolvedAppearance: ComputedRef<ResolvedAppearance>;
    updateAppearance: (value: Appearance) => void;
};

const isValidAppearance = (value: string | null): value is Appearance =>
    value === 'light' || value === 'dark' || value === 'system';

const getCookieAppearance = (): Appearance | null => {
    if (typeof document === 'undefined') {
        return null;
    }

    const match = document.cookie
        .split('; ')
        .find((entry) => entry.startsWith('appearance='));
    const raw = match ? decodeURIComponent(match.split('=')[1] ?? '') : null;

    return isValidAppearance(raw) ? raw : null;
};

const getStoredAppearance = (): Appearance | null => {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const stored = localStorage.getItem('appearance');
        if (isValidAppearance(stored)) {
            return stored;
        }
    } catch {
        // Ignore storage access errors in restricted environments
    }

    return getCookieAppearance();
};

const prefersDark = (): boolean => {
    if (typeof window === 'undefined') {
        return true;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches;
};

const appearance = ref<Appearance>('dark');
const systemPrefersDark = ref<boolean>(prefersDark());

export function updateTheme(value: Appearance): void {
    if (typeof window === 'undefined') {
        return;
    }

    const osDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    systemPrefersDark.value = osDark;

    if (value === 'system') {
        document.documentElement.classList.toggle('dark', osDark);
    } else {
        document.documentElement.classList.toggle('dark', value === 'dark');
    }
}

const setCookie = (name: string, value: string, days = 365) => {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = days * 24 * 60 * 60;

    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

const mediaQuery = () => {
    if (typeof window === 'undefined') {
        return null;
    }

    return window.matchMedia('(prefers-color-scheme: dark)');
};

const handleSystemThemeChange = () => {
    const currentAppearance = getStoredAppearance() || 'dark';
    appearance.value = currentAppearance;
    updateTheme(currentAppearance);
};

export function initializeTheme(): void {
    if (typeof window === 'undefined') {
        return;
    }

    const savedAppearance = getStoredAppearance() || 'dark';
    appearance.value = savedAppearance;
    updateTheme(savedAppearance);

    mediaQuery()?.addEventListener('change', handleSystemThemeChange);
}

export function useAppearance(): UseAppearanceReturn {
    onMounted(() => {
        const savedAppearance = getStoredAppearance();

        if (savedAppearance) {
            appearance.value = savedAppearance;
        }

        systemPrefersDark.value = prefersDark();
    });

    const resolvedAppearance = computed<ResolvedAppearance>(() => {
        if (appearance.value === 'system') {
            return systemPrefersDark.value ? 'dark' : 'light';
        }

        return appearance.value;
    });

    function updateAppearance(value: Appearance) {
        appearance.value = value;

        try {
            localStorage.setItem('appearance', value);
        } catch {
            // Ignore storage access errors in restricted environments
        }

        setCookie('appearance', value);

        updateTheme(value);
    }

    return {
        appearance,
        resolvedAppearance,
        updateAppearance,
    };
}
