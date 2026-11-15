// The main flow (E2–E6, E8, E9, E10, E11), one chapter per step of the A3
// walkthrough script. With RECORD=1 it is also the walkthrough's recording.
import type { Page } from '@playwright/test';

import type { WatchlistPageProps } from '../../resources/js/types/watchlist';

import {
    closeAddSheet,
    expect,
    login,
    openAddSheet,
    paste,
    pasteAndReadProps,
    QUEUE_TIMEOUT,
    recording,
    test,
    type Recorder,
} from './helpers';

const READ_MS = 1_500;
const SPOTLIGHT_MS = 2_500;

// The fake registry's names (a1-requirements.md, "End-to-end suite"), with the
// badge and the reason each one ends with.
const EXPECTED = [
    { name: 'ok-e2e-test.com', label: 'OK', reason: null },
    { name: 'expired-e2e-test.net', label: 'Expired', reason: null },
    {
        name: 'redemption-e2e-test.com',
        label: 'Expired (in redemption)',
        reason: null,
    },
    { name: 'missing-e2e-test.org', label: 'Not registered', reason: null },
    {
        name: 'ratelimited-e2e-test.com',
        label: 'Unknown',
        reason: 'Rate limited by the registry',
    },
    {
        name: 'error-e2e-test.net',
        label: 'Unknown',
        reason: 'The registry answered with an error (HTTP 500)',
    },
    {
        name: 'redirect-e2e-test.com',
        label: 'Unknown',
        reason: 'The registry answered with an error (HTTP 302)',
    },
    {
        name: 'wrongname-e2e-test.org',
        label: 'Unknown',
        reason: 'Unexpected answer from the registry',
    },
] as const;

const INVALID = [
    {
        entry: 'www.foo.com',
        reason: 'Enter the registered domain (example.com), not a subdomain',
    },
    { entry: 'shop..com', reason: 'Has an empty part (two dots in a row)' },
    {
        entry: 'https://x.com',
        reason: 'Enter just the domain, like example.com',
    },
    {
        entry: 'bücher.com',
        reason: "Internationalised names aren't supported yet",
    },
] as const;

// ExpiryOrder: in redemption, then by date, then no date (by name), then not registered.
const URGENCY_ORDER = [
    'redemption-e2e-test.com',
    'expired-e2e-test.net',
    'ok-e2e-test.com',
    'error-e2e-test.net',
    'ratelimited-e2e-test.com',
    'redirect-e2e-test.com',
    'wrongname-e2e-test.org',
    'missing-e2e-test.org',
];

// E8: no spaces, so it stays one entry. Parsed as HTML it is a working
// <img onerror> (an empty src fails to load), so each check below can fail:
// rendered as markup, the element exists; without the CSP, window.__xss is
// set; with it, the console reports the blocked handler.
const SCRIPT_ENTRY = '<img/src/onerror=window.__xss=1>.com';
// DomainName rejects anything with "/" before looking further (D5).
const SCRIPT_REASON = 'Enter just the domain, like example.com';

// config('watchlist.limits.writes_per_minute'): the next write is refused.
const WRITES_PER_MINUTE = 10;
const LIMITED_WRITE = WRITES_PER_MINUTE + 1;
// Recording is slow enough for the limiter's one-minute window, which opened at
// the tour's first write, to end mid-loop; the fresh window then needs
// LIMITED_WRITE more. So at most WRITES_PER_MINUTE + LIMITED_WRITE in all.
const MAX_WRITES = WRITES_PER_MINUTE + LIMITED_WRITE;

type Marked = Window & { __xss?: number; __noReload?: boolean };

const rows = (page: Page) => page.locator('[data-testid^="row-"]');
const sheet = (page: Page) => page.getByTestId('add-sheet');

const escapeRegExp = (text: string) =>
    text.replaceAll(/[.*+?^${}()|[\]\\/]/g, String.raw`\$&`);

async function showEmptyWatchlist(page: Page, recorder: Recorder) {
    await expect(page.getByTestId('empty-state')).toContainText(
        'No domains yet.',
    );
    // The toolbar stays on the empty list, disabled (A2, S0).
    await expect(page.getByTestId('select-all')).toBeDisabled();
    await expect(page.getByTestId('remove-selected')).toBeDisabled();
    // The paste box and Add button are in the sheet, so s3 rings them.
    await ringControls(page, recorder, [
        'open-add-sheet',
        'select-all',
        'remove-selected',
    ]);
}

async function ringControls(page: Page, recorder: Recorder, testIds: string[]) {
    for (const testId of testIds) {
        // So a missing control fails every run, not only the recording.
        await expect(page.getByTestId(testId)).toBeVisible();
        await recorder.spotlight(testId, SPOTLIGHT_MS);
    }
}

async function pasteMixedList(
    page: Page,
    recorder: Recorder,
): Promise<WatchlistPageProps> {
    const names = EXPECTED.map((expected) => expected.name);
    const text = [
        names.slice(0, 4).join(' '),
        names.slice(4).join(', '),
        names[0],
        ...INVALID.map((invalid) => invalid.entry),
    ].join('\n');
    // The list is empty, so the empty state's button opens the sheet.
    await openAddSheet(page);
    await expect(page.getByTestId('paste-input')).toBeFocused();
    await ringControls(page, recorder, ['paste-input', 'add-button']);
    await page.getByTestId('paste-input').fill(text);
    await recorder.pace(READ_MS);
    // Invalid entries are left to fix, so the sheet stays open (D8 AddSheet).
    const added = await pasteAndReadProps(page, text);
    await expect(sheet(page).getByTestId('add-summary')).toBeVisible();

    return added;
}

async function showSummary(page: Page, recorder: Recorder) {
    // At the top of the sheet, which stays open while entries are left to fix.
    await expect(sheet(page).getByTestId('add-summary')).toContainText(
        'Added 8.',
    );
    const invalidList = sheet(page).getByTestId('add-summary-invalid');
    for (const { entry, reason } of INVALID) {
        await expect(invalidList).toContainText(`${entry}: ${reason}`);
    }
    const box = page.getByTestId('paste-input');
    for (const { entry } of INVALID) {
        await expect(box).toHaveValue(new RegExp(escapeRegExp(entry)));
    }
    await expect(box).not.toHaveValue(/e2e-test/);
    // Short, so the next chapter still sees the rows before the first poll.
    await recorder.pace(READ_MS / 3);
    await closeAddSheet(page);
}

async function showChecking(
    page: Page,
    tour: { recorder: Recorder; added: WatchlistPageProps | undefined },
) {
    // The duplicate collapsed: eight rows for nine valid entries.
    await expect(rows(page)).toHaveCount(EXPECTED.length);
    // Every new row: from the page the add returned to, which the first poll
    // replaces about 2 s later.
    const addedRows = tour.added?.domains ?? [];
    expect(addedRows.map((row) => row.name).toSorted()).toEqual(
        EXPECTED.map((expected) => expected.name).toSorted(),
    );
    expect(
        addedRows.filter((row) => !row.checking).map((row) => row.name),
        'rows not checking right after the add',
    ).toEqual([]);
    // On screen, for the video.
    await expect(
        page
            .getByTestId(/^status-/)
            .filter({ hasText: 'Checking…' })
            .first(),
    ).toBeVisible();
    await page.evaluate(() => {
        (window as Marked).__noReload = true;
    });
    await tour.recorder.pace(READ_MS);
}

async function showStatuses(page: Page, recorder: Recorder) {
    for (const { name, label, reason } of EXPECTED) {
        await expect(page.getByTestId(`status-${name}`)).toHaveText(label, {
            timeout: QUEUE_TIMEOUT,
        });
        if (reason !== null) {
            await expect(page.getByTestId(`row-${name}`)).toContainText(reason);
        }
    }
    // The results arrived by polling, without a page load.
    expect(await page.evaluate(() => (window as Marked).__noReload)).toBe(true);
    await recorder.pace(READ_MS);
}

async function showUrgencyOrder(page: Page, recorder: Recorder) {
    const listed = rows(page);
    await expect(listed).toHaveCount(URGENCY_ORDER.length);
    for (const [index, name] of URGENCY_ORDER.entries()) {
        await expect(listed.nth(index)).toHaveAttribute(
            'data-testid',
            `row-${name}`,
        );
    }
    await recorder.pace(READ_MS);
}

async function pasteScript(page: Page, recorder: Recorder) {
    await paste(page, `ok-e2e-test.com ${SCRIPT_ENTRY}`);
    // An invalid entry keeps the sheet open, with the summary at its top.
    const summary = sheet(page).getByTestId('add-summary');
    await expect(summary).toContainText('Nothing added.');
    await expect(summary).toContainText('1 already on your list.');
    await expect(summary).toContainText('1 not valid:');
    // One entry, shown as literal text.
    await expect(sheet(page).getByTestId('add-summary-invalid')).toContainText(
        `${SCRIPT_ENTRY}: ${SCRIPT_REASON}`,
    );
    await expect(page.locator('img[onerror]')).toHaveCount(0);
    expect(await page.evaluate(() => (window as Marked).__xss)).toBeUndefined();
    await recorder.pace(READ_MS);
    await closeAddSheet(page);
}

async function confirmRemoval(page: Page, count: number) {
    await page.getByTestId('remove-selected').click();
    await expect(page.getByText(`Remove ${count} domains?`)).toBeVisible();
    await page.getByTestId('confirm-remove').click();
    // The polite live region carries the same words; check the visible message.
    await expect(
        page
            .getByText(`Removed ${count} domains.`)
            .and(page.locator(':not([aria-live])')),
    ).toBeVisible();
}

async function removeDomains(page: Page, recorder: Recorder) {
    await page.getByTestId('select-missing-e2e-test.org').check();
    await page.getByTestId('select-wrongname-e2e-test.org').check();
    await recorder.pace(READ_MS);
    await confirmRemoval(page, 2);
    await expect(rows(page)).toHaveCount(EXPECTED.length - 2);
    await expect(page.getByTestId('row-missing-e2e-test.org')).toHaveCount(0);

    await page.getByTestId('select-all').check();
    await confirmRemoval(page, EXPECTED.length - 2);
    await expect(page.getByTestId('empty-state')).toBeVisible();
    await recorder.pace(READ_MS);
}

// Every write the tour sends, so the rate limit can be pinned to the right one.
function countWrites(page: Page): () => number {
    let writes = 0;
    page.on('request', (request) => {
        const isWrite = ['POST', 'DELETE'].includes(request.method());
        if (isWrite && new URL(request.url()).pathname === '/watchlist') {
            writes += 1;
        }
    });

    return () => writes;
}

async function hitRateLimit(
    page: Page,
    tour: { recorder: Recorder; writes: () => number },
) {
    const lastWrite = recording ? MAX_WRITES : LIMITED_WRITE;
    let limited = false;
    while (!limited && tour.writes() < lastWrite) {
        const props = await pasteAndReadProps(page, 'ok-e2e-test.com');
        limited = typeof props.rateLimitedFor === 'number';
    }
    expect(limited, `rate limited by write ${lastWrite}`).toBe(true);
    if (!recording) {
        expect(tour.writes(), 'the write that was refused').toBe(LIMITED_WRITE);
    }
    // A refused write leaves the paste to send again: the sheet stays open,
    // with the message at its top. Each clean add before it closed the sheet,
    // and paste() opened it again.
    await expect(sheet(page).getByTestId('rate-limit-message')).toHaveText(
        /^Too many requests\. Try again in \d+ seconds?\.$/,
    );
    // The first write of the loop added it back, so the list isn't empty.
    await expect(page.getByTestId('row-ok-e2e-test.com')).toBeVisible();
    await tour.recorder.pace(READ_MS);
}

async function switchUser(page: Page, recorder: Recorder) {
    await page.context().clearCookies();
    await login(page, 2);
    await expect(page.getByTestId('open-add-sheet')).toBeVisible();
    await expect(page.getByTestId('empty-state')).toBeVisible();
    await expect(rows(page)).toHaveCount(0);
    await recorder.pace(READ_MS);
}

test('the main flow @tour', async ({ page, recorder }) => {
    test.setTimeout(recording ? 300_000 : 120_000);
    const writes = countWrites(page);

    await recorder.chapter('s1', async () => {
        await login(page, 1);
        await expect(page.getByTestId('open-add-sheet')).toBeVisible();
    });
    await recorder.chapter('s2', () => showEmptyWatchlist(page, recorder));
    const added: { props?: WatchlistPageProps } = {};
    await recorder.chapter('s3', async () => {
        added.props = await pasteMixedList(page, recorder);
    });
    await recorder.chapter('s4', () => showSummary(page, recorder));
    await recorder.chapter('s5', () =>
        showChecking(page, { recorder, added: added.props }),
    );
    await recorder.chapter('s6', () => showStatuses(page, recorder));
    await recorder.chapter('s7', () => showUrgencyOrder(page, recorder));
    await recorder.chapter('s8', () => pasteScript(page, recorder));
    await recorder.chapter('s9', () => removeDomains(page, recorder));
    await recorder.chapter('s10', () =>
        hitRateLimit(page, { recorder, writes }),
    );
    await recorder.chapter('s11', () => switchUser(page, recorder));
});
