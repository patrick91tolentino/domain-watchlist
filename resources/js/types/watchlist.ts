export type Health =
    | 'expired'
    | 'expiring_soon'
    | 'unknown'
    | 'pending'
    | 'ok'
    | 'not_registered';

export interface WatchlistRow {
    id: number;
    name: string;
    expiresAt: string | null; // ISO 8601, UTC
    daysLeft: number | null;
    health: Health;
    reason: string | null; // a LookupFailure label, or why the date is missing
    inRedemption: boolean; // shown as "Expired (in redemption)"
    checking: boolean; // a check is queued
    lastConfirmedAt: string | null; // ISO 8601, UTC
}

export interface AddSummary {
    added: number;
    alreadyListed: number;
    invalid: { entry: string; reason: string }[]; // at most 10
    rejectedInput: string; // put back in the paste box
}

export interface WatchlistPageProps {
    domains: WatchlistRow[]; // already sorted by ExpiryOrder
    summary: AddSummary | null; // flashed after an add
    removed: number | null; // flashed after a remove
    rateLimitedFor: number | null; // seconds; flashed when a write hits its limit (validation.md V17)
    limits: { perPaste: number; perUser: number; pasteCharacters: number };
}
