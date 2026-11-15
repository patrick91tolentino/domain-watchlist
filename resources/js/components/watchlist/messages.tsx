import { CircleAlert, CircleCheck, Info, Plus } from 'lucide-react';
import type { MouseEvent } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { domainCount, secondsCount } from '@/components/watchlist/copy';
import { cn } from '@/lib/utils';
import type { AddSummary as Summary } from '@/types/watchlist';

const ALERT =
    'rounded-xl bg-surface shadow-card [&>svg]:size-5 [&>svg]:translate-y-0';

function summaryLine(summary: Summary): string {
    const invalidCount = summary.rejectedInput
        .split('\n')
        .filter((line) => line !== '').length;
    const parts = [
        summary.added > 0 ? `Added ${summary.added}.` : 'Nothing added.',
        summary.alreadyListed > 0
            ? `${summary.alreadyListed} already on your list.`
            : null,
        invalidCount > 0 ? `${invalidCount} not valid:` : null,
    ];

    return parts.filter((part) => part !== null).join(' ');
}

// What the polite live regions read out: the alerts below are mounted with their text already in them, which
// screen readers don't reliably announce, so an always-mounted region carries the words instead.
export function summaryText(summary: Summary): string {
    const entries = summary.invalid.map(
        (item) => `${item.entry}: ${item.reason}`,
    );

    return [summaryLine(summary), ...entries].join(' ');
}

export function LiveRegion({ text }: { text: string }) {
    return (
        <p aria-live="polite" className="sr-only">
            {text}
        </p>
    );
}

export function AddSummary({ summary }: { summary: Summary }) {
    const added = summary.added > 0;

    return (
        <Alert
            role="none"
            data-testid="add-summary"
            className={cn(ALERT, added ? 'border-success-line' : 'border-line')}
        >
            {added ? (
                <CircleCheck aria-hidden="true" className="text-success" />
            ) : (
                <Info aria-hidden="true" className="text-ink-muted" />
            )}
            <AlertDescription className="text-body">
                <p>{summaryLine(summary)}</p>
                {summary.invalid.length > 0 && (
                    <ul data-testid="add-summary-invalid" className="list-none">
                        {summary.invalid.map((item) => (
                            <li key={item.entry} className="break-all">
                                <span className="font-mono">{item.entry}</span>:{' '}
                                {item.reason}
                            </li>
                        ))}
                    </ul>
                )}
            </AlertDescription>
        </Alert>
    );
}

export function RemovedAlert({ removed }: { removed: number }) {
    return (
        <Alert role="none" className={cn(ALERT, 'border-success-line')}>
            <CircleCheck aria-hidden="true" className="text-success" />
            <AlertDescription className="text-body">
                Removed {domainCount(removed)}.
            </AlertDescription>
        </Alert>
    );
}

export function RateLimitAlert({ seconds }: { seconds: number }) {
    return (
        <Alert
            role="alert"
            data-testid="rate-limit-message"
            className={cn(ALERT, 'border-warning-line bg-warning-soft')}
        >
            <CircleAlert aria-hidden="true" className="text-warning-icon" />
            <AlertDescription className="text-warning-ink">
                Too many requests. Try again in {secondsCount(seconds)}.
            </AlertDescription>
        </Alert>
    );
}

type EmptyStateProps = {
    onAdd: (event: MouseEvent<HTMLButtonElement>) => void;
    underToolbar: boolean;
};

export function EmptyState({ onAdd, underToolbar }: EmptyStateProps) {
    return (
        <div
            data-testid="empty-state"
            className={cn(
                'flex flex-col items-center gap-2 px-4 py-12 text-center',
                underToolbar && 'border-t border-line',
            )}
        >
            <div className="flex size-12 items-center justify-center rounded-xl bg-brand-soft text-brand">
                <AppLogoIcon aria-hidden="true" className="size-6" />
            </div>
            <p className="mt-2 text-base font-semibold text-ink">
                No domains yet.
            </p>
            <p className="max-w-sm text-sm text-ink-muted">
                Paste the domains you want to watch. Expiry dates and statuses
                appear as each one is checked.
            </p>
            <Button
                data-testid="empty-state-add"
                className="mt-4 h-11 sm:h-10"
                onClick={onAdd}
            >
                <Plus aria-hidden="true" />
                Add domains
            </Button>
        </div>
    );
}

type PageMessagesProps = {
    removed: number | null;
    summary: Summary | null;
    rateLimitedFor: number | null;
    sheetOpen: boolean;
};

// A2 "Layout": the messages between the header and the card. While the sheet is open, an add's messages show
// in it instead, so each renders once, where the user is.
export function PageMessages({
    removed,
    summary,
    rateLimitedFor,
    sheetOpen,
}: PageMessagesProps) {
    const showSummary = !sheetOpen && rateLimitedFor === null && summary;
    const announcement =
        removed !== null
            ? `Removed ${domainCount(removed)}.`
            : showSummary
              ? summaryText(summary)
              : '';

    return (
        <>
            <LiveRegion text={announcement} />
            {removed !== null && <RemovedAlert removed={removed} />}
            {!sheetOpen && rateLimitedFor !== null && (
                <RateLimitAlert seconds={rateLimitedFor} />
            )}
            {showSummary && <AddSummary summary={summary} />}
        </>
    );
}
