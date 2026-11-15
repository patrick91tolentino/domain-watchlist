import type { RowSelection } from '@/components/watchlist/row-parts';
import {
    ExpiryDays,
    LastConfirmed,
    RowCheckbox,
    RowStatus,
} from '@/components/watchlist/row-parts';
import type { WatchlistRow } from '@/types/watchlist';

type Props = { domains: WatchlistRow[]; selection: RowSelection; now: number };

export function WatchlistTable({ domains, selection, now }: Props) {
    return (
        <div className="overflow-x-auto rounded-xl border">
            <table className="w-full text-left text-sm">
                <thead className="border-b bg-muted/50 text-muted-foreground">
                    <tr>
                        <th scope="col" className="w-10 px-3 py-2">
                            <span className="sr-only">Select</span>
                        </th>
                        <th scope="col" className="px-3 py-2 font-medium">
                            Domain
                        </th>
                        <th scope="col" className="px-3 py-2 font-medium">
                            Expires
                        </th>
                        <th scope="col" className="px-3 py-2 font-medium">
                            Status
                        </th>
                        <th scope="col" className="px-3 py-2 font-medium">
                            Last confirmed
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {domains.map((row) => (
                        <tr
                            key={row.id}
                            data-testid={`row-${row.name}`}
                            className="border-b align-top last:border-b-0"
                        >
                            <td className="px-3 py-2">
                                <RowCheckbox row={row} selection={selection} />
                            </td>
                            <th
                                scope="row"
                                className="px-3 py-3 font-medium break-all"
                            >
                                {row.name}
                            </th>
                            <td className="px-3 py-3">
                                <div className="flex flex-col">
                                    <span>
                                        {row.expiresAt?.slice(0, 10) ?? '—'}
                                    </span>
                                    <ExpiryDays row={row} />
                                </div>
                            </td>
                            <td className="px-3 py-3">
                                <RowStatus row={row} />
                            </td>
                            <td className="px-3 py-3 whitespace-nowrap">
                                <LastConfirmed row={row} now={now} />
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
