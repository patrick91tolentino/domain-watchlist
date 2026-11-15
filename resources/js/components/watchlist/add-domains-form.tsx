import { useForm } from '@inertiajs/react';
import { useRef } from 'react';
import type { KeyboardEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { store } from '@/routes/watchlist';
import type { AddSummary } from '@/types/watchlist';

export function AddDomainsForm({ perPaste }: { perPaste: number }) {
    const form = useForm({ paste: '' });
    const input = useRef<HTMLTextAreaElement>(null);
    const error = form.errors.paste;

    function submit() {
        if (form.processing) {
            return;
        }

        form.post(store().url, {
            preserveScroll: true,
            onSuccess: (page) => {
                const summary = page.props.summary as AddSummary | null;

                // A rate-limited add comes back with no summary: keep the text to try again.
                if (summary) {
                    form.setData('paste', summary.rejectedInput);
                }

                input.current?.focus();
            },
        });
    }

    function onKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
        if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
            event.preventDefault();
            submit();
        }
    }

    return (
        <Card>
            <CardContent>
                <form
                    className="flex flex-col gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        submit();
                    }}
                >
                    <Label htmlFor="paste">Domains to add</Label>
                    <textarea
                        ref={input}
                        id="paste"
                        name="paste"
                        data-testid="paste-input"
                        rows={4}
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
                        className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive md:text-sm"
                    />
                    <p
                        id="paste-help"
                        className="text-sm text-muted-foreground"
                    >
                        Separate with spaces, commas or new lines. Up to{' '}
                        {perPaste} at a time.
                    </p>
                    {error && (
                        <p
                            id="paste-error"
                            data-testid="paste-error"
                            className="text-sm text-red-600 dark:text-red-400"
                        >
                            {error}
                        </p>
                    )}
                    <Button
                        type="submit"
                        data-testid="add-button"
                        className="self-end"
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner aria-hidden="true" />}
                        Add domains
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}
