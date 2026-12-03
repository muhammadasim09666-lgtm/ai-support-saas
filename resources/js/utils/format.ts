/** Shared display formatters (Day 26): one spelling of each number, used
 * by the Documents and Usage pages instead of per-page copies. */

/** 1234 → "1.2 KB", null → "—". */
export function formatBytes(bytes: number | null): string {
    if (bytes === null) {
        return '—';
    }
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

/** $0.45, $0.0045, $0.00 — trims trailing zeros but keeps real precision. */
export function formatUsd(cost: string): string {
    const value = parseFloat(cost);

    if (value === 0) {
        return '$0.00';
    }

    if (value < 0.01) {
        return `$${value.toFixed(6).replace(/0+$/, '').replace(/\.$/, '')}`;
    }

    return `$${value.toFixed(2)}`;
}

export function formatNumber(value: number): string {
    return value.toLocaleString('en-US');
}
