import type { RowSelection } from '@/components/watchlist/row-parts';
import {
    ExpiryDays,
    LastConfirmed,
    RowCheckbox,
    RowStatus,
} from '@/components/watchlist/row-parts';
import type { WatchlistRow } from '@/types/watchlist';

type Props = { domains: WatchlistRow[]; selection: RowSelection; now: number };

export function WatchlistCards({ domains, selection, now }: Props) {
    return (
        <ul className="flex flex-col gap-2">
            {domains.map((row) => (
                <li
                    key={row.id}
                    data-testid={`row-${row.name}`}
                    className="flex gap-2 rounded-xl border p-3 text-sm"
                >
                    <RowCheckbox row={row} selection={selection} />
                    <div className="flex min-w-0 flex-col gap-1">
                        <span className="font-medium break-all">
                            {row.name}
                        </span>
                        <div className="flex flex-wrap items-center gap-2">
                            <RowStatus row={row} />
                            <ExpiryDays row={row} />
                        </div>
                        {row.expiresAt && (
                            <span>Expires {row.expiresAt.slice(0, 10)}</span>
                        )}
                        <span className="text-muted-foreground">
                            Last confirmed <LastConfirmed row={row} now={now} />
                        </span>
                    </div>
                </li>
            ))}
        </ul>
    );
}
