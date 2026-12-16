import { useEffect, useState } from 'react';

export type ThemeMode = 'light' | 'dark';

const STORAGE_KEY = 'ai_accountant_theme';
const EVENT_NAME = 'ai_accountant:theme';

function readStoredTheme(): ThemeMode {
    if (typeof window === 'undefined') {
        return 'light';
    }

    try {
        return window.localStorage.getItem(STORAGE_KEY) === 'dark' ? 'dark' : 'light';
    } catch {
        return 'light';
    }
}

function applyTheme(mode: ThemeMode): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.classList.toggle('dark', mode === 'dark');
}

export function useTheme(): [ThemeMode, () => void] {
    const [theme, setTheme] = useState<ThemeMode>(readStoredTheme);

    useEffect(() => {
        applyTheme(theme);
    }, [theme]);

    useEffect(() => {
        const onSync = () => {
            const next = readStoredTheme();
            setTheme(next);
            applyTheme(next);
        };

        window.addEventListener(EVENT_NAME, onSync);

        return () => window.removeEventListener(EVENT_NAME, onSync);
    }, []);

    const toggle = () => {
        const next: ThemeMode = theme === 'dark' ? 'light' : 'dark';
        setTheme(next);
        applyTheme(next);

        try {
            window.localStorage.setItem(STORAGE_KEY, next);
        } catch {
            // Ignore storage errors
        }

        window.dispatchEvent(new Event(EVENT_NAME));
    };

    return [theme, toggle];
}
