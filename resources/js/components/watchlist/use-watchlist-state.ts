import { router, usePoll } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { domainCount } from '@/components/watchlist/copy';
import { destroy } from '@/routes/watchlist';
import type { WatchlistRow } from '@/types/watchlist';

const POLL_INTERVAL_MS = 2000;
const CLOCK_TICK_MS = 30_000;

// A3's page machine: poll every 2 s while any row is checking, stop when none is.
// Returns the polite announcement for S3.
export function useCheckPolling(domains: WatchlistRow[]): string {
    const checking = domains.filter((row) => row.checking).length;
    const [sawChecking, setSawChecking] = useState(checking > 0);

    if (checking > 0 && !sawChecking) {
        setSawChecking(true);
    }

    const { start, stop } = usePoll(
        POLL_INTERVAL_MS,
        { only: ['domains'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (checking > 0) {
            start();
        } else {
            stop();
        }
    }, [checking, start, stop]);

    if (checking > 0) {
        return `Checking ${domainCount(checking)}…`;
    }

    return sawChecking ? 'All checks finished.' : '';
}

export function useNow(): number {
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        const timer = window.setInterval(
            () => setNow(Date.now()),
            CLOCK_TICK_MS,
        );

        return () => window.clearInterval(timer);
    }, []);

    return now;
}

// Keyed by row id, so the selection survives polling; ids no longer listed drop out.
export function useSelection(domains: WatchlistRow[]) {
    const [picked, setPicked] = useState<ReadonlySet<number>>(new Set());
    const selectedIds = domains
        .filter((row) => picked.has(row.id))
        .map((row) => row.id);

    return {
        selectedIds,
        isSelected: (id: number) => picked.has(id),
        toggle: (id: number) =>
            setPicked((current) => {
                const next = new Set(current);

                if (!next.delete(id)) {
                    next.add(id);
                }

                return next;
            }),
        toggleAll: () =>
            setPicked(
                selectedIds.length === domains.length
                    ? new Set()
                    : new Set(domains.map((row) => row.id)),
            ),
        clear: () => setPicked(new Set()),
    };
}

export function useRemoval(selectedIds: number[], clear: () => void) {
    const [open, setOpen] = useState(false);
    const [count, setCount] = useState(0);
    const [removing, setRemoving] = useState(false);
    const toolbar = useRef<HTMLDivElement>(null);

    function confirm() {
        router.delete(destroy().url, {
            data: { ids: selectedIds },
            preserveScroll: true,
            onStart: () => setRemoving(true),
            onSuccess: () => clear(),
            onFinish: () => {
                setRemoving(false);
                setOpen(false);
            },
        });
    }

    function ask() {
        setCount(selectedIds.length);
        setOpen(true);
    }

    return {
        open,
        setOpen,
        ask,
        count,
        removing,
        confirm,
        toolbar,
        focusToolbar: () => toolbar.current?.focus(),
    };
}
