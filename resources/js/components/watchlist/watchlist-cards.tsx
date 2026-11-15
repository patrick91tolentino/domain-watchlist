import type { RowSelection } from '@/components/watchlist/row-parts';
import {
    ExpiryDays,
    LastConfirmed,
    RowCheckbox,
    RowStatus,
} from '@/components/watchlist/row-parts';
import { cn } from '@/lib/utils';
import type { WatchlistRow } from '@/types/watchlist';

type Props = { domains: WatchlistRow[]; selection: RowSelection; now: number };

export function WatchlistCards({ domains, selection, now }: Props) {
    return (
        <ul className="flex flex-col gap-3">
            {domains.map((row) => (
                <li
                    key={row.id}
                    data-testid={`row-${row.name}`}
                    className={cn(
                        'flex gap-2 rounded-xl border border-line bg-surface p-4 text-sm text-body shadow-card',
                        selection.isSelected(row.id) && 'bg-brand-soft',
                    )}
                >
                    <RowCheckbox row={row} selection={selection} />
                    <div className="flex min-w-0 flex-col gap-1">
                        <span className="font-mono text-[13px] leading-5 font-semibold break-all text-ink">
                            {row.name}
                        </span>
                        <div className="flex flex-wrap items-center gap-2">
                            <RowStatus row={row} />
                            <ExpiryDays row={row} />
                        </div>
                        {row.expiresAt && (
                            <span className="tabular-nums">
                                Expires {row.expiresAt.slice(0, 10)}
                            </span>
                        )}
                        <span className="text-ink-muted">
                            Last confirmed <LastConfirmed row={row} now={now} />
                        </span>
                    </div>
                </li>
            ))}
        </ul>
    );
}
