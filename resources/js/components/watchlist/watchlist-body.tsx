import type { MouseEvent, ReactNode } from 'react';
import { EmptyState } from '@/components/watchlist/messages';
import { RemoveDialog } from '@/components/watchlist/remove-dialog';
import {
    useRemoval,
    useSelection,
} from '@/components/watchlist/use-watchlist-state';
import { WatchlistCards } from '@/components/watchlist/watchlist-cards';
import { WatchlistTable } from '@/components/watchlist/watchlist-table';
import { WatchlistToolbar } from '@/components/watchlist/watchlist-toolbar';
import type { WatchlistRow } from '@/types/watchlist';

type Props = {
    domains: WatchlistRow[];
    isPhone: boolean;
    now: number;
    onAdd: (event: MouseEvent<HTMLButtonElement>) => void;
};

const CARD =
    'overflow-x-auto rounded-xl border border-line bg-surface shadow-card';

// A2 "Layout": one card holding the toolbar and the table; on phones the toolbar has its own card.
function Cards({
    isPhone,
    toolbar,
    content,
}: {
    isPhone: boolean;
    toolbar: ReactNode;
    content: ReactNode;
}) {
    if (!isPhone) {
        return (
            <div className={CARD}>
                {toolbar}
                {content}
            </div>
        );
    }

    return (
        <>
            <div className={CARD}>{toolbar}</div>
            {content}
        </>
    );
}

// The toolbar, the rows and the remove confirmation, which share the selection (A3 D8 Selection).
export function WatchlistBody({ domains, isPhone, now, onAdd }: Props) {
    const selection = useSelection(domains);
    const {
        open,
        setOpen,
        ask,
        count,
        removing,
        confirm,
        toolbar,
        focusToolbar,
    } = useRemoval(selection.selectedIds, selection.clear);
    const List = isPhone ? WatchlistCards : WatchlistTable;
    const toolbarRow = (
        <WatchlistToolbar
            ref={toolbar}
            total={domains.length}
            selected={selection.selectedIds.length}
            onToggleAll={selection.toggleAll}
            onRemove={ask}
        />
    );
    const empty = <EmptyState onAdd={onAdd} underToolbar={!isPhone} />;
    const content =
        domains.length > 0 ? (
            <List domains={domains} selection={selection} now={now} />
        ) : isPhone ? (
            <div className={CARD}>{empty}</div>
        ) : (
            empty
        );

    return (
        <>
            <Cards isPhone={isPhone} toolbar={toolbarRow} content={content} />
            <RemoveDialog
                count={count}
                open={open}
                removing={removing}
                onOpenChange={setOpen}
                onConfirm={confirm}
                onClosed={focusToolbar}
            />
        </>
    );
}
