import { Head } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { AddDomainsSheet } from '@/components/watchlist/add-domains-sheet';
import {
    AddSummary,
    EmptyState,
    RateLimitAlert,
    RemovedAlert,
} from '@/components/watchlist/messages';
import { RemoveDialog } from '@/components/watchlist/remove-dialog';
import { useIsPhone } from '@/components/watchlist/use-watchlist-media';
import {
    useAddSheet,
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
    const sheet = useAddSheet();
    const { headerButton, openFrom } = sheet;
    const List = isPhone ? WatchlistCards : WatchlistTable;
    const toolbarElement = (
        <WatchlistToolbar
            ref={toolbar}
            total={domains.length}
            selected={selection.selectedIds.length}
            onToggleAll={selection.toggleAll}
            onRemove={ask}
            className={
                isPhone
                    ? 'rounded-xl border border-line bg-surface shadow-card'
                    : undefined
            }
        />
    );

    return (
        <>
            <Head title="Watchlist" />
            <div className="mx-auto flex w-full max-w-[1216px] flex-col gap-6 p-4 sm:p-8">
                <header className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 className="text-xl leading-7 font-semibold tracking-[-0.01em] text-ink sm:text-2xl sm:leading-8">
                            Watchlist
                        </h1>
                        <p className="text-sm text-ink-muted">
                            Domains you watch, most urgent first.
                        </p>
                    </div>
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                        <span className="text-sm text-ink-muted tabular-nums">
                            {domains.length} of {limits.perUser}
                        </span>
                        <Button
                            ref={headerButton}
                            data-testid="open-add-sheet"
                            className="h-11 w-full sm:h-10 sm:w-auto"
                            onClick={openFrom}
                        >
                            <Plus aria-hidden="true" />
                            Add domains
                        </Button>
                    </div>
                </header>
                {removed !== null && <RemovedAlert removed={removed} />}
                {!sheet.open && rateLimitedFor !== null && (
                    <RateLimitAlert seconds={rateLimitedFor} />
                )}
                {!sheet.open && rateLimitedFor === null && summary && (
                    <AddSummary summary={summary} />
                )}
                <p aria-live="polite" className="sr-only">
                    {checkProgress}
                </p>
                {isPhone && toolbarElement}
                <div
                    className={
                        isPhone && domains.length > 0
                            ? undefined
                            : 'overflow-x-auto rounded-xl border border-line bg-surface shadow-card'
                    }
                >
                    {!isPhone && toolbarElement}
                    {domains.length === 0 ? (
                        <EmptyState onAdd={openFrom} underToolbar={!isPhone} />
                    ) : (
                        <List
                            domains={domains}
                            selection={selection}
                            now={now}
                        />
                    )}
                </div>
                <AddDomainsSheet
                    open={sheet.open}
                    onOpenChange={sheet.setOpen}
                    onNothingLeftToFix={sheet.closeAfterAdd}
                    onClosed={sheet.restoreFocus}
                    perPaste={limits.perPaste}
                    rateLimitedFor={rateLimitedFor}
                />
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
