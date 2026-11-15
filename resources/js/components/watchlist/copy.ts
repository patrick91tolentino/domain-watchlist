// Words from the copy deck in A2 that need a number, with their singular forms.
export function domainCount(count: number): string {
    return count === 1 ? '1 domain' : `${count} domains`;
}

export function relativeDays(daysLeft: number): string {
    if (daysLeft === 0) {
        return 'today';
    }

    const days =
        Math.abs(daysLeft) === 1 ? '1 day' : `${Math.abs(daysLeft)} days`;

    return daysLeft > 0 ? `in ${days}` : `${days} ago`;
}

export function secondsCount(count: number): string {
    return count === 1 ? '1 second' : `${count} seconds`;
}

const MINUTE_MS = 60_000;
const HOUR_MS = 60 * MINUTE_MS;
const DAY_MS = 24 * HOUR_MS;

export function timeAgo(isoTime: string, now: number): string {
    const elapsed = Math.max(0, now - Date.parse(isoTime));

    if (elapsed < MINUTE_MS) {
        return 'just now';
    }

    if (elapsed < HOUR_MS) {
        return `${Math.floor(elapsed / MINUTE_MS)} min ago`;
    }

    if (elapsed < DAY_MS) {
        return `${Math.floor(elapsed / HOUR_MS)} h ago`;
    }

    const days = Math.floor(elapsed / DAY_MS);

    return days === 1 ? '1 day ago' : `${days} days ago`;
}

export function utcTime(isoTime: string): string {
    return `${isoTime.slice(0, 10)} ${isoTime.slice(11, 16)} UTC`;
}
