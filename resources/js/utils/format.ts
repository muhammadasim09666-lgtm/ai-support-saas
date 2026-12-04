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

/**
 * Day 42 — an estimated cost: "~$0.0046", "~$0.12". At most 2
 * significant figures (a chars/4 token estimate has no business
 * showing 4–6 digits) and marked approximate with "~". A zero
 * cost is exact, never "~$0.00" — the mock's $0.00 rows cost
 * exactly nothing.
 */
export function formatUsdApprox(cost: string): string {
    const value = parseFloat(cost);

    if (value === 0) {
        return '$0.00';
    }

    return `~$${Number(value.toPrecision(2))}`;
}

export function formatNumber(value: number): string {
    return value.toLocaleString('en-US');
}

/**
 * Day 40 — server timestamps ("2026-12-04 11:00:00", app timezone
 * UTC) rendered in the viewer's local timezone, e.g.
 * "Dec 4, 2026, 4:00 PM". ISO strings (optimistic bubbles) pass
 * through unchanged in shape; anything unparseable is returned
 * as-is instead of showing "Invalid Date".
 */
export function formatDateTime(value: string): string {
    const normalized = value.includes('T')
        ? value
        : `${value.replace(' ', 'T')}Z`;
    const date = new Date(normalized);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}
