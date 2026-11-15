import { Head } from '@inertiajs/react';
import { AddDomainsForm } from '@/components/watchlist/add-domains-form';
import {
    AddSummary,
    EmptyState,
    RateLimitAlert,
    RemovedAlert,
} from '@/components/watchlist/messages';
import { RemoveDialog } from '@/components/watchlist/remove-dialog';
import { useIsPhone } from '@/components/watchlist/use-watchlist-media';
import {
    useCheckPolling,
    useNow,
    useRemoval,
    useSelection,
} from '@/components/watchlist/use-watchlist-state';
import { WatchlistCards } from '@/components/watchlist/watchlist-cards';
import { WatchlistTable } from '@/components/watchlist/watchlist-table';
import { WatchlistToolbar } from '@/components/watchlist/watchlist-toolbar';
import { index } from '@/routes/watchlist';
import type { WatchlistPageProps } from '@/types/watchlist';

export default function Watchlist({
    domains,
    summary,
    removed,
    rateLimitedFor,
    limits,
}: WatchlistPageProps) {
    const checkProgress = useCheckPolling(domains);
    const now = useNow();
    const isPhone = useIsPhone();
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

    return (
        <>
            <Head title="Watchlist" />
            <div className="mx-auto flex w-full max-w-5xl flex-col gap-4 p-4">
                <header className="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h1 className="text-xl font-semibold">Watchlist</h1>
                        <p className="text-sm text-muted-foreground">
                            Domains you watch, most urgent first.
                        </p>
                    </div>
                    <span className="text-sm text-muted-foreground">
                        {domains.length} of {limits.perUser}
                    </span>
                </header>
                <AddDomainsForm perPaste={limits.perPaste} />
                {rateLimitedFor !== null && (
                    <RateLimitAlert seconds={rateLimitedFor} />
                )}
                {summary && <AddSummary summary={summary} />}
                {removed !== null && <RemovedAlert removed={removed} />}
                <p aria-live="polite" className="sr-only">
                    {checkProgress}
                </p>
                {domains.length === 0 ? (
                    <EmptyState />
                ) : (
                    <>
                        <WatchlistToolbar
                            ref={toolbar}
                            total={domains.length}
                            selected={selection.selectedIds.length}
                            onToggleAll={selection.toggleAll}
                            onRemove={ask}
                        />
                        <List
                            domains={domains}
                            selection={selection}
                            now={now}
                        />
                    </>
                )}
                <RemoveDialog
                    count={count}
                    open={open}
                    removing={removing}
                    onOpenChange={setOpen}
                    onConfirm={confirm}
                    onClosed={focusToolbar}
                />
            </div>
        </>
    );
}

Watchlist.layout = {
    breadcrumbs: [{ title: 'Watchlist', href: index() }],
};
