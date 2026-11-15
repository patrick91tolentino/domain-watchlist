import { CircleAlert, CircleCheck, Info } from 'lucide-react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Card, CardContent } from '@/components/ui/card';
import { domainCount, secondsCount } from '@/components/watchlist/copy';
import type { AddSummary as Summary } from '@/types/watchlist';

export function AddSummary({ summary }: { summary: Summary }) {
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

    return (
        <Alert
            role="status"
            data-testid="add-summary"
            className={
                summary.added > 0
                    ? 'border-green-600 dark:border-green-400'
                    : undefined
            }
        >
            {summary.added > 0 ? (
                <CircleCheck aria-hidden="true" />
            ) : (
                <Info aria-hidden="true" />
            )}
            <AlertDescription className="text-foreground">
                <p>{parts.filter((part) => part !== null).join(' ')}</p>
                {summary.invalid.length > 0 && (
                    <ul data-testid="add-summary-invalid" className="list-none">
                        {summary.invalid.map((item) => (
                            <li key={item.entry} className="break-all">
                                {item.entry}: {item.reason}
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
        <Alert role="status">
            <CircleCheck aria-hidden="true" />
            <AlertDescription className="text-foreground">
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
            className="border-amber-600 dark:border-amber-400"
        >
            <CircleAlert aria-hidden="true" />
            <AlertDescription className="text-foreground">
                Too many requests. Try again in {secondsCount(seconds)}.
            </AlertDescription>
        </Alert>
    );
}

export function EmptyState() {
    return (
        <Card data-testid="empty-state">
            <CardContent className="flex flex-col gap-1 text-center">
                <p className="font-medium">No domains yet.</p>
                <p className="text-sm text-muted-foreground">
                    Paste the domains you want to watch above. Expiry dates and
                    statuses appear as each one is checked.
                </p>
            </CardContent>
        </Card>
    );
}
