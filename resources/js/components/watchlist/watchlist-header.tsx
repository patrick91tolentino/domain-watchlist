import { Plus } from 'lucide-react';
import type { MouseEvent, Ref } from 'react';
import { Button } from '@/components/ui/button';

type Props = {
    count: number;
    perUser: number;
    buttonRef: Ref<HTMLButtonElement>;
    onAdd: (event: MouseEvent<HTMLButtonElement>) => void;
};

export function WatchlistHeader({ count, perUser, buttonRef, onAdd }: Props) {
    return (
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
                    {count} of {perUser}
                </span>
                <Button
                    ref={buttonRef}
                    data-testid="open-add-sheet"
                    className="h-11 w-full sm:h-10 sm:w-auto"
                    onClick={onAdd}
                >
                    <Plus aria-hidden="true" />
                    Add domains
                </Button>
            </div>
        </header>
    );
}
