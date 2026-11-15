import { Head } from '@inertiajs/react';
import { AddDomainsSheet } from '@/components/watchlist/add-domains-sheet';
import { PageMessages } from '@/components/watchlist/messages';
import { useIsPhone } from '@/components/watchlist/use-watchlist-media';
import {
    useAddSheet,
    useCheckPolling,
    useNow,
} from '@/components/watchlist/use-watchlist-state';
import { WatchlistBody } from '@/components/watchlist/watchlist-body';
import { WatchlistHeader } from '@/components/watchlist/watchlist-header';
import { index } from '@/routes/watchlist';
import type { WatchlistPageProps } from '@/types/watchlist';

export default function Watchlist(props: WatchlistPageProps) {
    const checkProgress = useCheckPolling(props.domains);
    const now = useNow();
    const isPhone = useIsPhone();
    const sheet = useAddSheet();
    const { headerButton, openFrom, closeAfterAdd, restoreFocus } = sheet;

    return (
        <>
            <Head title="Watchlist" />
            <div className="mx-auto flex w-full max-w-[1216px] flex-col gap-6 p-4 sm:p-8">
                <WatchlistHeader
                    count={props.domains.length}
                    perUser={props.limits.perUser}
                    buttonRef={headerButton}
                    onAdd={openFrom}
                />
                <PageMessages
                    removed={props.removed}
                    summary={props.summary}
                    rateLimitedFor={props.rateLimitedFor}
                    sheetOpen={sheet.open}
                />
                <p aria-live="polite" className="sr-only">
                    {checkProgress}
                </p>
                <WatchlistBody
                    domains={props.domains}
                    isPhone={isPhone}
                    now={now}
                    onAdd={openFrom}
                />
                <AddDomainsSheet
                    open={sheet.open}
                    onOpenChange={sheet.setOpen}
                    onNothingLeftToFix={closeAfterAdd}
                    onClosed={restoreFocus}
                    perPaste={props.limits.perPaste}
                    rateLimitedFor={props.rateLimitedFor}
                />
            </div>
        </>
    );
}

Watchlist.layout = {
    breadcrumbs: [{ title: 'Watchlist', href: index() }],
};
