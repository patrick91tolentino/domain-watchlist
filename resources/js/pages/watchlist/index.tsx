import { Head } from '@inertiajs/react';
import type { WatchlistPageProps } from '@/types/watchlist';

// Stub until track 3B builds the page to A2.
export default function Watchlist(_props: WatchlistPageProps) {
    return (
        <>
            <Head title="Watchlist" />
            <div className="p-4">
                <h1 className="text-xl font-semibold">Watchlist</h1>
            </div>
        </>
    );
}
