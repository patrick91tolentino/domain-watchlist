import {
    test as base,
    expect,
    type APIResponse,
    type Page,
} from '@playwright/test';
import { readFileSync } from 'node:fs';
import { mkdir, rm, writeFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';

import type { WatchlistPageProps } from '../../resources/js/types/watchlist';

// E2eSeeder::PASSWORD (a1-requirements.md, "Demo data").
export const PASSWORD = 'watchlist-demo';

// How long an assertion waits for the queue worker's results.
export const QUEUE_TIMEOUT = 20_000;

export const recording = process.env.RECORD === '1';

const walkthroughDirectory = fileURLToPath(
    new URL('../report/walkthrough/', import.meta.url),
);

const narration = JSON.parse(
    readFileSync(
        new URL('../walkthrough/narration.json', import.meta.url),
        'utf8',
    ),
) as { steps: { id: string; step: string }[] };

interface Chapter {
    id: string;
    startMs: number;
    endMs: number;
}

export interface Recorder {
    pace(ms: number): Promise<void>;
    spotlight(testId: string, ms: number): Promise<void>;
    chapter(id: string, body: () => Promise<void>): Promise<void>;
}

export async function login(page: Page, userNumber: number): Promise<void> {
    await page.goto('/login');
    await page
        .getByLabel('Email address')
        .fill(`e2e-${userNumber}@example.com`);
    await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
    await page.getByRole('button', { name: 'Log in' }).click();
    await expect(page).toHaveURL(/\/watchlist$/);
}

// Opens the add sheet unless it's open: from the empty state while the list is
// empty, otherwise from the header (A1, "UI contract").
export async function openAddSheet(page: Page): Promise<void> {
    const sheet = page.getByTestId('add-sheet');
    if (await sheet.isVisible()) {
        return;
    }
    const emptyStateAdd = page.getByTestId('empty-state-add');
    const trigger = (await emptyStateAdd.isVisible())
        ? emptyStateAdd
        : page.getByTestId('open-add-sheet');
    await trigger.click();
    await expect(sheet).toBeVisible();
}

// Esc closes the sheet and gives focus back to the header's button (A2).
export async function closeAddSheet(page: Page): Promise<void> {
    await page.keyboard.press('Escape');
    await expect(page.getByTestId('add-sheet')).toBeHidden();
    await expect(page.getByTestId('open-add-sheet')).toBeFocused();
}

export async function paste(page: Page, text: string): Promise<void> {
    await openAddSheet(page);
    await page.getByTestId('paste-input').fill(text);
    await page.getByTestId('add-button').click();
}

type AnsweredProps = WatchlistPageProps & { errors?: Record<string, string> };

// D8's AddSheet: an add closes the sheet only when nothing is left to fix.
function leavesSomethingToFix(props: AnsweredProps): boolean {
    return (
        typeof props.rateLimitedFor === 'number' ||
        (props.summary?.invalid.length ?? 0) > 0 ||
        Object.keys(props.errors ?? {}).length > 0
    );
}

// Pastes, then returns the props of the page the add redirects to. Waiting for
// that followed GET, not the redirect itself, means the page has its answer;
// waiting for the sheet to open or close means the next step starts settled.
export async function pasteAndReadProps(
    page: Page,
    text: string,
): Promise<WatchlistPageProps> {
    const followed = page.waitForResponse(
        (response) =>
            response.request().redirectedFrom()?.method() === 'POST' &&
            new URL(response.url()).pathname === '/watchlist',
    );
    await paste(page, text);
    const { props } = (await (await followed).json()) as {
        props: AnsweredProps;
    };
    const sheet = page.getByTestId('add-sheet');
    await (leavesSomethingToFix(props)
        ? expect(sheet).toBeVisible()
        : expect(sheet).toBeHidden());

    return props;
}

// A request made by hand, outside the page, with the session's CSRF token: what
// an attacker with their own account could send (E10).
export async function xsrfRequest(
    page: Page,
    request: { method: string; url: string; body: Record<string, unknown> },
): Promise<APIResponse> {
    const cookies = await page.context().cookies();
    const token = cookies.find((cookie) => cookie.name === 'XSRF-TOKEN');
    if (token === undefined) {
        throw new Error('No XSRF-TOKEN cookie: open a page first.');
    }

    // Playwright follows a 302 with the same method and body, so a DELETE that
    // redirects to its own URL would repeat until the write limit answers 429.
    return page.request.fetch(request.url, {
        method: request.method,
        headers: { 'X-XSRF-TOKEN': decodeURIComponent(token.value) },
        data: request.body,
        maxRedirects: 0,
    });
}

function watchForCspViolations(page: Page): string[] {
    const violations: string[] = [];
    page.on('console', (message) => {
        if (/content security policy/i.test(message.text())) {
            violations.push(message.text());
        }
    });

    return violations;
}

function stepTitle(id: string): string {
    const step = narration.steps.find((candidate) => candidate.id === id);
    if (step === undefined) {
        throw new Error(`No step "${id}" in e2e/walkthrough/narration.json.`);
    }

    return `${id}: ${step.step}`;
}

function createRecorder(page: Page, chapters: Chapter[]): Recorder {
    const pageCreatedAt = Date.now();
    const sinceStart = (): number => Date.now() - pageCreatedAt;

    return {
        async pace(ms) {
            if (recording) {
                await page.waitForTimeout(ms);
            }
        },
        async spotlight(testId, ms) {
            if (!recording) {
                return;
            }
            await page.getByTestId(testId).scrollIntoViewIfNeeded();
            const ring = await page.addStyleTag({
                content: `[data-testid="${testId}"] { outline: 4px solid #f59e0b !important; outline-offset: 4px; }`,
            });
            await page.waitForTimeout(ms);
            await ring.evaluate((node) => node.parentNode?.removeChild(node));
        },
        async chapter(id, body) {
            const title = stepTitle(id);
            if (!recording) {
                return base.step(title, body);
            }
            await base.step(title, async () => {
                const startMs = sinceStart();
                await body();
                await page.screenshot({
                    path: `${walkthroughDirectory}screens/${id}.png`,
                });
                chapters.push({ id, startMs, endMs: sinceStart() });
            });
        },
    };
}

async function saveRecording(page: Page, chapters: Chapter[]): Promise<void> {
    const video = page.video();
    if (video === null) {
        throw new Error('Recording mode is on, but the page has no video.');
    }
    await page.close();
    await video.saveAs(`${walkthroughDirectory}video.webm`);
    await writeFile(
        `${walkthroughDirectory}chapters.json`,
        `${JSON.stringify(chapters, null, 4)}\n`,
    );
}

export const test = base.extend<{
    cspViolations: string[];
    recorder: Recorder;
}>({
    // E12: a CSP violation in any scenario fails that scenario.
    cspViolations: [
        async ({ page }, use) => {
            const violations = watchForCspViolations(page);
            await use(violations);
            expect(violations, 'CSP violations in the console').toEqual([]);
        },
        { auto: true },
    ],
    // Torn down before cspViolations, so it checks them itself before saving.
    recorder: async ({ page, cspViolations }, use, testInfo) => {
        const chapters: Chapter[] = [];
        if (recording) {
            await rm(walkthroughDirectory, { recursive: true, force: true });
            await mkdir(`${walkthroughDirectory}screens`, { recursive: true });
        }
        await use(createRecorder(page, chapters));
        // Only a passing, CSP-clean run becomes the walkthrough: the builder
        // then has nothing stale or partial to build from.
        const passed =
            testInfo.status === testInfo.expectedStatus &&
            cspViolations.length === 0;
        if (recording && passed) {
            await saveRecording(page, chapters);
        }
    },
});

export { expect };
