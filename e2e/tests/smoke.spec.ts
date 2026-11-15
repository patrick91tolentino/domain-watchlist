import { expect, test } from '@playwright/test';

test('the app answers its health check', async ({ request }) => {
    const response = await request.get('/up');

    expect(response.status()).toBe(200);
});

test('the login page renders', async ({ page }) => {
    await page.goto('/login');

    await expect(page.getByLabel('Email address')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Log in' })).toBeVisible();
});
