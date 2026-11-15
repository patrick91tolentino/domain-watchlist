import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { AddSummary, RateLimitAlert } from '@/components/watchlist/messages';
import { cn } from '@/lib/utils';
import { store } from '@/routes/watchlist';
import type { AddSummary as Summary } from '@/types/watchlist';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onNothingLeftToFix: () => void;
    onClosed: () => void;
    perPaste: number;
    rateLimitedFor: number | null;
};

const PASTE_BOX =
    'min-h-40 w-full rounded-lg border border-line-strong bg-surface px-3.5 py-2.5 font-mono text-base text-ink shadow-card outline-none placeholder:text-subtle focus-visible:border-brand focus-visible:ring-4 focus-visible:ring-brand/24 aria-invalid:border-danger-strong sm:text-sm';

// A3 D8 AddSheet. The form state lives here, outside the sheet's content, so closing keeps the text.
export function AddDomainsSheet(props: Props) {
    const form = useForm({ paste: '' });
    const [summary, setSummary] = useState<Summary | null>(null);
    const input = useRef<HTMLTextAreaElement>(null);
    const error = form.errors.paste;

    function submit() {
        if (form.processing) {
            return;
        }

        form.post(store().url, {
            preserveScroll: true,
            onSuccess: (page) => {
                const added = page.props.summary as Summary | null;

                // A rate-limited add comes back with no summary: the text and the sheet stay.
                if (!added) {
                    return;
                }

                setSummary(added);
                form.setData('paste', added.rejectedInput);

                if (added.rejectedInput === '') {
                    props.onNothingLeftToFix();
                }
            },
        });
    }

    function onKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
        if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
            event.preventDefault();
            submit();
        }
    }

    const message =
        props.rateLimitedFor !== null ? (
            <RateLimitAlert seconds={props.rateLimitedFor} />
        ) : summary ? (
            <AddSummary summary={summary} />
        ) : null;

    return (
        <Sheet open={props.open} onOpenChange={props.onOpenChange}>
            <SheetContent
                side="right"
                data-testid="add-sheet"
                className="w-full gap-0 border-line bg-surface shadow-sheet sm:max-w-[480px]"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    input.current?.focus();
                }}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    props.onClosed();
                }}
            >
                <SheetHeader className="gap-1 border-b border-line px-6 py-5 pr-16">
                    <SheetTitle className="text-lg leading-7 font-semibold text-ink">
                        Add domains
                    </SheetTitle>
                    <SheetDescription className="text-sm text-ink-muted">
                        Expiry dates and statuses appear as each one is checked.
                    </SheetDescription>
                </SheetHeader>
                <form
                    id="add-domains-form"
                    className="flex flex-1 flex-col gap-4 overflow-y-auto px-6 py-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        submit();
                    }}
                >
                    {message}
                    <div className="flex flex-col gap-1.5">
                        <Label htmlFor="paste" className="text-body">
                            Domains to add
                        </Label>
                        <textarea
                            ref={input}
                            id="paste"
                            name="paste"
                            data-testid="paste-input"
                            rows={6}
                            placeholder="example.com, example.org"
                            value={form.data.paste}
                            onChange={(event) =>
                                form.setData('paste', event.target.value)
                            }
                            onKeyDown={onKeyDown}
                            aria-describedby={cn(
                                'paste-help',
                                error && 'paste-error',
                            )}
                            aria-invalid={error ? true : undefined}
                            className={PASTE_BOX}
                        />
                        <p
                            id="paste-help"
                            className="text-[13px] leading-[18px] text-ink-muted"
                        >
                            Separate with spaces, commas or new lines. Up to{' '}
                            {props.perPaste} at a time.
                        </p>
                        {error && (
                            <p
                                id="paste-error"
                                data-testid="paste-error"
                                className="text-sm text-danger"
                            >
                                {error}
                            </p>
                        )}
                    </div>
                </form>
                <SheetFooter className="mt-0 flex-row justify-end border-t border-line px-6 py-4">
                    <Button
                        type="submit"
                        form="add-domains-form"
                        data-testid="add-button"
                        className="h-11 w-full sm:h-10 sm:w-auto"
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner aria-hidden="true" />}
                        Add domains
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
