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

const HEADER_CELL = 'px-4 py-2.5 text-xs font-semibold text-subtle';

export function WatchlistTable({ domains, selection, now }: Props) {
    return (
        <table className="w-full text-left text-sm text-body">
            <thead className="border-y border-line bg-ground">
                <tr>
                    <th scope="col" className={cn(HEADER_CELL, 'w-12')}>
                        <span className="sr-only">Select</span>
                    </th>
                    <th scope="col" className={HEADER_CELL}>
                        Domain
                    </th>
                    <th scope="col" className={HEADER_CELL}>
                        Expires
                    </th>
                    <th scope="col" className={HEADER_CELL}>
                        Status
                    </th>
                    <th scope="col" className={HEADER_CELL}>
                        Last confirmed
                    </th>
                </tr>
            </thead>
            <tbody>
                {domains.map((row) => (
                    <tr
                        key={row.id}
                        data-testid={`row-${row.name}`}
                        className={cn(
                            'border-b border-line align-top last:border-b-0 hover:bg-ground',
                            selection.isSelected(row.id) &&
                                'bg-brand-soft hover:bg-brand-soft',
                        )}
                    >
                        <td className="px-4 py-2.5">
                            <RowCheckbox row={row} selection={selection} />
                        </td>
                        <th
                            scope="row"
                            className="px-4 py-3 font-mono text-[13px] leading-5 font-semibold break-all text-ink"
                        >
                            {row.name}
                        </th>
                        <td className="px-4 py-3 tabular-nums">
                            <div className="flex flex-col">
                                <span>
                                    {row.expiresAt?.slice(0, 10) ?? '—'}
                                </span>
                                <ExpiryDays row={row} />
                            </div>
                        </td>
                        <td className="px-4 py-3">
                            <RowStatus row={row} />
                        </td>
                        <td className="px-4 py-3 whitespace-nowrap tabular-nums">
                            <LastConfirmed row={row} now={now} />
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
