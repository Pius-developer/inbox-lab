/** "just now", "4 min ago", "Tue 14:02", "3 Dec" */
export function when(iso: string | null): string {
    if (!iso) {
        return 'never';
    }
    const d = new Date(iso);
    const s = (Date.now() - d.getTime()) / 1000;
    if (s < 45) {
        return 'just now';
    }
    if (s < 3600) {
        return `${Math.round(s / 60)} min ago`;
    }
    if (s < 86400) {
        return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    }
    if (s < 6 * 86400) {
        return d.toLocaleDateString([], { weekday: 'short', hour: '2-digit', minute: '2-digit' });
    }
    return d.toLocaleDateString([], { day: 'numeric', month: 'short' });
}

export function bytes(n: number | null): string {
    if (n === null) {
        return '';
    }
    if (n < 1024) {
        return `${n} B`;
    }
    if (n < 1024 * 1024) {
        return `${(n / 1024).toFixed(n < 10240 ? 1 : 0)} KB`;
    }
    return `${(n / 1024 / 1024).toFixed(1)} MB`;
}

export type Risk = 'low' | 'medium' | 'high';

export function risk(score: number | null): Risk | null {
    if (score === null) {
        return null;
    }
    return score >= 5 ? 'high' : score >= 2.5 ? 'medium' : 'low';
}
