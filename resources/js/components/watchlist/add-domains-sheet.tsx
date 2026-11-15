import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { RefObject } from 'react';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import {
    ADD_DOMAINS_FORM_ID,
    AddDomainsForm,
} from '@/components/watchlist/add-domains-form';
import { AddSummary, RateLimitAlert } from '@/components/watchlist/messages';
import { store } from '@/routes/watchlist';
import type { AddSummary as Summary } from '@/types/watchlist';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onNothingLeftToFix: () => void;
    onClosed: () => void;
    perPaste: number;
};

function useAddForm(
    onNothingLeftToFix: () => void,
    input: RefObject<HTMLTextAreaElement | null>,
) {
    const form = useForm({ paste: '' });
    const [summary, setSummary] = useState<Summary | null>(null);
    // This add's own rate limit; a remove's shows above the card only (A2 J6, S8).
    const [rateLimitedFor, setRateLimitedFor] = useState<number | null>(null);

    function submit() {
        if (form.processing) {
            return;
        }

        let staysOpen = true;

        form.post(store().url, {
            preserveScroll: true,
            onSuccess: (page) => {
                const added = page.props.summary as Summary | null;
                const wait = page.props.rateLimitedFor as number | null;
                setRateLimitedFor(added ? null : wait);

                // A rate-limited add comes back with no summary: the text and the sheet stay.
                if (!added) {
                    return;
                }

                setSummary(added);
                form.setData('paste', added.rejectedInput);

                if (added.rejectedInput === '') {
                    staysOpen = false;
                    onNothingLeftToFix();
                }
            },
            // The disabled button drops focus while the add runs; put it back in the box (A2, "The add sheet").
            onFinish: () => {
                if (staysOpen) {
                    input.current?.focus();
                }
            },
        });
    }

    const onOpen = () => setRateLimitedFor(null);

    return { form, summary, rateLimitedFor, submit, onOpen };
}

function SheetHeading() {
    return (
        <SheetHeader className="gap-1 border-b border-line px-6 py-5 pr-16">
            <SheetTitle className="text-lg leading-7 font-semibold text-ink">
                Add domains
            </SheetTitle>
            <SheetDescription className="text-sm text-ink-muted">
                Expiry dates and statuses appear as each one is checked.
            </SheetDescription>
        </SheetHeader>
    );
}

function SubmitFooter({ processing }: { processing: boolean }) {
    return (
        <SheetFooter className="mt-0 flex-row justify-end border-t border-line px-6 py-4">
            <Button
                type="submit"
                form={ADD_DOMAINS_FORM_ID}
                data-testid="add-button"
                className="h-11 w-full sm:h-10 sm:w-auto"
                disabled={processing}
            >
                {processing && <Spinner aria-hidden="true" />}
                Add domains
            </Button>
        </SheetFooter>
    );
}

// A3 D8 AddSheet. The form state lives here, outside the sheet's content, so closing keeps the text.
export function AddDomainsSheet(props: Props) {
    const input = useRef<HTMLTextAreaElement>(null);
    const { form, summary, rateLimitedFor, submit, onOpen } = useAddForm(
        props.onNothingLeftToFix,
        input,
    );
    const message =
        rateLimitedFor !== null ? (
            <RateLimitAlert seconds={rateLimitedFor} />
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
                    onOpen();
                    input.current?.focus();
                }}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    props.onClosed();
                }}
            >
                <SheetHeading />
                <AddDomainsForm
                    form={form}
                    input={input}
                    message={message}
                    perPaste={props.perPaste}
                    onSubmit={submit}
                />
                <SubmitFooter processing={form.processing} />
            </SheetContent>
        </Sheet>
    );
}
