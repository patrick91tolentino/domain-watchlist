// E1, E7, E10's forged request, E12 and the add sheet's closing rules, each
// with its own seeded user.
import type { WatchlistPageProps } from '../../resources/js/types/watchlist';
import {
    closeAddSheet,
    expect,
    login,
    paste,
    PASSWORD,
    test,
    xsrfRequest,
} from './helpers';

const rows = '[data-testid^="row-"]';

test('E1: a guest is sent to log in, then lands on the watchlist', async ({
    page,
}) => {
    await page.goto('/watchlist');
    await expect(page).toHaveURL(/\/login$/);

    await page.getByLabel('Email address').fill('e2e-3@example.com');
    await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
    await page.getByRole('button', { name: 'Log in' }).click();

    await expect(page).toHaveURL(/\/watchlist$/);
    await expect(page.getByTestId('empty-state')).toBeVisible();
});

test('E7: 51 entries, or 5,001 characters, are rejected and add nothing', async ({
    page,
}) => {
    await login(page, 4);
    const box = page.getByTestId('paste-input');
    const error = page.getByTestId('paste-error');

    const fiftyOne = Array.from(
        { length: 51 },
        (_, index) => `limit-${index}-e2e-test.com`,
    ).join('\n');
    await paste(page, fiftyOne);
    await expect(error).toHaveText(
        'Paste up to 50 domains at a time (you pasted 51).',
    );
    await expect(box).toHaveValue(fiftyOne);

    const tooLong = `${'a'.repeat(4_997)}.com`;
    await paste(page, tooLong);
    await expect(error).toHaveText(
        "That's more than 5,000 characters. Paste fewer domains at a time.",
    );
    await expect(box).toHaveValue(tooLong);

    await expect(page.getByTestId('empty-state')).toBeVisible();
    await expect(page.locator(rows)).toHaveCount(0);
});

test("E10: a forged remove request with another user's ids changes nothing", async ({
    page,
}) => {
    await login(page, 5);
    await paste(page, 'ok-e2e-test.com missing-e2e-test.org');
    await expect(page.locator(rows)).toHaveCount(2);
    await page.reload();
    const pageData = JSON.parse(
        (await page.locator('script[data-page]').textContent()) ?? '{}',
    ) as { props: WatchlistPageProps };
    const ids = pageData.props.domains.map((domain) => domain.id);
    expect(ids).toHaveLength(2);

    await page.context().clearCookies();
    await login(page, 6);
    const response = await xsrfRequest(page, {
        method: 'DELETE',
        url: '/watchlist',
        body: { ids },
    });
    // Accepted (not 419 or 422) and sent back to the page: nothing was removed
    // because the ids aren't this user's.
    expect(response.status()).toBe(302);
    expect(response.headers()['location']).toMatch(/\/watchlist$/);
    await page.reload();
    await expect(page.locator(rows)).toHaveCount(0);

    await page.context().clearCookies();
    await login(page, 5);
    await expect(page.getByTestId('row-ok-e2e-test.com')).toBeVisible();
    await expect(page.getByTestId('row-missing-e2e-test.org')).toBeVisible();
});

function expectSecurityHeaders(headers: Record<string, string>): void {
    const policy = headers['content-security-policy'] ?? '';
    expect(policy).toContain("default-src 'self'");
    expect(policy).toMatch(/script-src 'self' 'nonce-[^']+'/);
    expect(policy).toContain("object-src 'none'");
    expect(policy).toContain("frame-ancestors 'none'");
    expect(headers['x-content-type-options']).toBe('nosniff');
    expect(headers['x-frame-options']).toBe('DENY');
    expect(headers['referrer-policy']).toBe('strict-origin-when-cross-origin');
    expect(headers).not.toHaveProperty('x-powered-by');
}

test('E12: the security headers are set and X-Powered-By is not', async ({
    page,
}) => {
    await login(page, 7);
    const response = await page.goto('/watchlist');
    expect(response).not.toBeNull();
    expectSecurityHeaders((await response?.allHeaders()) ?? {});

    // PHP's built-in server adds X-Powered-By outside the response object, so
    // only a real server shows that a 404 and the health check lose it (T13).
    const health = await page.request.get('/up');
    expect(health.status()).toBe(200);
    expectSecurityHeaders(health.headers());

    const missing = await page.request.get('/no-such-page');
    expect(missing.status()).toBe(404);
    expectSecurityHeaders(missing.headers());
    // The CSP watcher in helpers.ts fails this test, and every other one, on a
    // violation in the console.
});

test('the add sheet closes after a clean add and the summary shows on the page', async ({
    page,
}) => {
    await login(page, 8);
    await paste(page, 'ok-e2e-test.com');

    // Nothing left to fix (D8 AddSheet): closed, focus on the header's button.
    await expect(page.getByTestId('add-sheet')).toBeHidden();
    await expect(page.getByTestId('add-summary')).toContainText('Added 1.');
    await expect(page.getByTestId('open-add-sheet')).toBeFocused();
});

test('Esc closes the add sheet and returns focus to its button', async ({
    page,
}) => {
    await login(page, 9);
    await page.getByTestId('open-add-sheet').click();
    await expect(page.getByTestId('add-sheet')).toBeVisible();
    await expect(page.getByTestId('paste-input')).toBeFocused();

    await closeAddSheet(page);
});
