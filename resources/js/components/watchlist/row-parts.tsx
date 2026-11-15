import { Checkbox } from '@/components/ui/checkbox';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { relativeDays, timeAgo, utcTime } from '@/components/watchlist/copy';
import {
    CheckingBadge,
    StatusBadge,
    statusNote,
} from '@/components/watchlist/status-badge';
import type { WatchlistRow } from '@/types/watchlist';

export type RowSelection = {
    isSelected: (id: number) => boolean;
    toggle: (id: number) => void;
};

export function RowCheckbox({
    row,
    selection,
}: {
    row: WatchlistRow;
    selection: RowSelection;
}) {
    return (
        <label className="inline-flex size-6 cursor-pointer items-center justify-center">
            <Checkbox
                data-testid={`select-${row.name}`}
                aria-label={`Select ${row.name}`}
                checked={selection.isSelected(row.id)}
                onCheckedChange={() => selection.toggle(row.id)}
            />
        </label>
    );
}

export function RowStatus({ row }: { row: WatchlistRow }) {
    const note = statusNote(row);

    return (
        <div className="flex flex-col gap-1">
            <div className="flex flex-wrap items-center gap-1">
                <StatusBadge row={row} />
                {row.checking && row.health !== 'pending' && <CheckingBadge />}
            </div>
            {note && (
                <span className="text-[13px] leading-[18px] text-ink-muted">
                    {note}
                </span>
            )}
        </div>
    );
}

export function ExpiryDays({ row }: { row: WatchlistRow }) {
    if (row.daysLeft === null || row.inRedemption) {
        return null;
    }

    return (
        <span className="text-[13px] leading-[18px] text-ink-muted">
            {relativeDays(row.daysLeft)}
        </span>
    );
}

export function LastConfirmed({
    row,
    now,
}: {
    row: WatchlistRow;
    now: number;
}) {
    if (row.lastConfirmedAt === null) {
        return <span className="text-ink-muted">—</span>;
    }

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <time
                    tabIndex={0}
                    dateTime={row.lastConfirmedAt}
                    className="rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                >
                    {timeAgo(row.lastConfirmedAt, now)}
                </time>
            </TooltipTrigger>
            <TooltipContent>{utcTime(row.lastConfirmedAt)}</TooltipContent>
        </Tooltip>
    );
}
