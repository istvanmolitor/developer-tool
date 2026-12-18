/**
 * Shared display formatters for the sprint detail views. Cost is stored and
 * shown in USD; dates use the Hungarian locale to match the rest of the app.
 */

/** A USD amount, e.g. `$8.43`. Small amounts keep more precision. */
export function formatUsd(value: number | string | null | undefined): string {
    if (value === null || value === undefined) {
        return "—";
    }

    const amount = typeof value === "string" ? Number(value) : value;

    if (!Number.isFinite(amount)) {
        return "—";
    }

    // Sub-cent costs would round to $0.00, so show more decimals when tiny.
    const fractionDigits = amount !== 0 && Math.abs(amount) < 0.1 ? 4 : 2;

    return `$${amount.toLocaleString("hu-HU", {
        minimumFractionDigits: fractionDigits,
        maximumFractionDigits: fractionDigits,
    })}`;
}

/** A date only, e.g. `2026. 12. 18.`. */
export function formatDate(value: string | null | undefined): string {
    return value ? new Date(value).toLocaleDateString("hu-HU") : "—";
}

/** A date with time, e.g. `2026. 12. 18. 14:03`. */
export function formatDateTime(value: string | null | undefined): string {
    return value
        ? new Date(value).toLocaleString("hu-HU", {
              dateStyle: "medium",
              timeStyle: "short",
          })
        : "—";
}

/** A short date for a chart axis label, e.g. `12. 18.`. */
export function formatAxisDate(value: string): string {
    return new Date(value).toLocaleDateString("hu-HU", {
        month: "numeric",
        day: "numeric",
    });
}

/** A coarse duration from seconds, e.g. `2ó 5p`, `45p`, `12mp`. */
export function formatDuration(seconds: number | null | undefined): string {
    if (!seconds || seconds <= 0) {
        return "—";
    }

    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);

    if (hours > 0) {
        return `${hours}ó ${minutes}p`;
    }

    if (minutes > 0) {
        return `${minutes}p`;
    }

    return `${Math.round(seconds)}mp`;
}
