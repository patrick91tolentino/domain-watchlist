import { defineConfig, devices } from '@playwright/test';

const baseURL = process.env.E2E_BASE_URL;
if (baseURL === undefined || baseURL === '') {
    throw new Error('Set E2E_BASE_URL, or run the suite with scripts/e2e.sh.');
}

// Recording mode (a1-requirements.md, "Walkthrough"): only the tour, slowed
// down, on video. The walkthrough builder reads what it writes.
const recording = process.env.RECORD === '1';
const viewport = { width: 1280, height: 800 };

export default defineConfig({
    testDir: './tests',
    // Kept apart from the HTML report, which clears its own folder when it is
    // written, and from report/walkthrough.
    outputDir: './report/test-results',
    retries: 0,
    forbidOnly: process.env.CI !== undefined,
    reporter: [
        ['list'],
        ['html', { outputFolder: './report/html', open: 'never' }],
    ],
    grep: recording ? /@tour/ : undefined,
    use: {
        baseURL,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            use: {
                ...devices['Desktop Chrome'],
                ...(recording
                    ? {
                          viewport,
                          video: { mode: 'on', size: viewport },
                          launchOptions: { slowMo: 250 },
                      }
                    : {}),
            },
        },
    ],
});
