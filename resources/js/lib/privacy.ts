import { useEffect, useState } from 'react';

const STORAGE_KEY = 'ai_accountant_hide_amounts_v1';
const EVENT_NAME = 'ai_accountant:hide_amounts';

function readStoredFlag(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }
    try {
        return window.localStorage.getItem(STORAGE_KEY) === '1';
    } catch {
        return false;
    }
}

export function useHideAmounts(): [boolean, () => void] {
    const [hidden, setHidden] = useState<boolean>(readStoredFlag);

    useEffect(() => {
        const onSync = () => setHidden(readStoredFlag());
        window.addEventListener(EVENT_NAME, onSync);
        return () => window.removeEventListener(EVENT_NAME, onSync);
    }, []);

    const toggle = () => {
        const next = !hidden;
        setHidden(next);
        try {
            window.localStorage.setItem(STORAGE_KEY, next ? '1' : '0');
        } catch {
            // Ignore storage errors
        }
        window.dispatchEvent(new Event(EVENT_NAME));
    };

    return [hidden, toggle];
}

export function maskAmount(formatted: string, hidden: boolean): string {
    return hidden ? 'Rp ••••••' : formatted;
}
