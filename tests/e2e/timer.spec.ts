import { expect, test } from '@playwright/test';

import { e2eUser } from './global-setup';

test('a signed-in user can start and stop the timer and see the entry', async ({ page }) => {
    await page.goto('/login');
    await page.getByPlaceholder('your@email.com').fill(e2eUser.email);
    await page.getByPlaceholder('Your password').fill(e2eUser.password);
    await page.getByRole('button', { name: 'Sign in' }).click();

    // A new user has no workspace yet, so the platform asks for one before anything else.
    await page.waitForURL(/\/(tenant\/onboarding|dashboard)/);
    if (page.url().includes('/tenant/onboarding')) {
        await page.getByRole('textbox', { name: /workspace name/i }).fill('E2E Workspace');
        await page.getByRole('button', { name: 'Create workspace' }).click();
    }

    await expect(page).toHaveURL(/\/dashboard/);

    const description = `Smoke test ${Date.now()}`;
    await page.getByPlaceholder('What are you working on?').fill(description);
    await page.locator('#time-tracker-start').click();

    const stop = page.locator('#time-tracker-stop');
    await expect(stop).toBeVisible();
    await stop.click();

    await expect(page.locator('#time-tracker-start')).toBeVisible();
    await expect(page.getByText(description)).toBeVisible();
});
