import { test, expect } from '@playwright/test';

const EMAIL = 'admin@e2e.test';
const PASSWORD = 'password-e2e-123';

async function login(page) {
    await page.goto('/login');
    await page.locator('#email').fill(EMAIL);
    await page.locator('#password').fill(PASSWORD);
    await page.locator('form button[type="submit"]').click();
    await page.waitForURL(/\/admin\/dashboard/);
}

test('public pages are served with security headers', async ({ request }) => {
    const response = await request.get('/');

    expect(response.ok()).toBeTruthy();
    expect(response.headers()['x-content-type-options']).toBe('nosniff');
    expect(response.headers()['x-frame-options']).toBe('SAMEORIGIN');
});

test('an admin can sign in and reach the dashboard', async ({ page }) => {
    await login(page);

    await expect(page.locator('.side-nav a.active')).toBeVisible();
});

test('post locale tabs switch on the client without a server round-trip', async ({ page }) => {
    await login(page);
    await page.goto('/admin/posts/create');

    const tabs = page.locator('.ms-locale-tab');
    await expect(tabs.first()).toBeVisible();
    expect(await tabs.count()).toBeGreaterThan(1);

    const livewireCalls = [];
    page.on('request', (request) => {
        if (request.url().includes('/livewire')) {
            livewireCalls.push(request.url());
        }
    });

    await tabs.nth(1).click();

    await expect(tabs.nth(1)).toHaveClass(/active/);
    await expect(tabs.first()).not.toHaveClass(/active/);
    await expect(page.locator('.ms-locale-panel.active')).toHaveCount(1);
    expect(livewireCalls).toEqual([]);
});

test('the chosen locale tab survives a server re-render', async ({ page }) => {
    await login(page);
    await page.goto('/admin/posts/create');

    const tabs = page.locator('.ms-locale-tab');
    await tabs.nth(1).click();

    // Submitting an empty form re-renders the component with validation errors.
    await page.locator('form button[type="submit"]').first().click();
    await expect(page.locator('.ms-locale-tab.active')).toHaveCount(1);
    await expect(tabs.nth(1)).toHaveClass(/active/);
});
