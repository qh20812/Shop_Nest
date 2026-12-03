import { expect, test, type Page } from '@playwright/test';

const PUBLIC_PATHS = ['/', '/search', '/danh-muc', '/promotion', '/contact', '/about', '/login', '/register'];

const AUTH_ENABLED = process.env.E2E_AUTH === '1';

const ACCOUNTS = {
    customer: {
        email: process.env.E2E_CUSTOMER_EMAIL ?? 'lan.nguyen@gmail.com',
        password: process.env.E2E_CUSTOMER_PASSWORD ?? '@12345Password',
    },
    seller: {
        email: process.env.E2E_SELLER_EMAIL ?? 'hung.nguyen@shopnest.vn',
        password: process.env.E2E_SELLER_PASSWORD ?? '@12345Password',
    },
    admin: {
        email: process.env.E2E_ADMIN_EMAIL ?? 'quan.nguyen@shopnest.vn',
        password: process.env.E2E_ADMIN_PASSWORD ?? '@12345Password',
    },
} as const;

const ROLE_PATHS: Record<keyof typeof ACCOUNTS, string[]> = {
    customer: [
        '/user/profile',
        '/user/orders',
        '/user/addresses',
        '/user/notifications',
        '/user/change-password',
        '/cart',
        '/wallet',
        '/customer/chat',
    ],
    seller: ['/seller/dashboard', '/seller/products', '/seller/orders', '/seller/promotions', '/seller/shop'],
    admin: [
        '/admin/dashboard',
        '/admin/users',
        '/admin/products',
        '/admin/orders',
        '/admin/inventory',
        '/admin/promotions',
        '/admin/categories',
        '/admin/brands',
        '/admin/shops',
        '/admin/returns',
        '/admin/shippers',
        '/admin/wallet-topups',
        '/admin/wallet-withdrawals',
    ],
};

function compact(page: Page): boolean {
    return (page.viewportSize()?.width ?? 1280) < 768;
}

async function needsTouchInputs(page: Page): Promise<boolean> {
    if (compact(page)) {
        return true;
    }

    return page.evaluate(() => window.matchMedia('(pointer: coarse)').matches);
}

async function settle(page: Page): Promise<void> {
    await page
        .locator('#main-content, main')
        .first()
        .waitFor({ state: 'visible', timeout: 15_000 })
        .catch(() => undefined);
    await page.waitForTimeout(250);
}

async function horizontalOverflow(page: Page): Promise<number> {
    return page.evaluate(() => {
        const rootWidth = Math.max(document.documentElement.scrollWidth, document.body?.scrollWidth ?? 0);

        return Math.max(0, rootWidth - window.innerWidth);
    });
}

async function undersizedInputs(page: Page): Promise<Array<{ tag: string; name: string; size: string }>> {
    return page.evaluate(() => {
        const ignoredTypes = new Set(['hidden', 'checkbox', 'radio', 'range', 'file', 'color', 'submit', 'button', 'image', 'reset']);

        return Array.from(document.querySelectorAll<HTMLElement>('input, select, textarea'))
            .filter((element) => {
                if (element.getClientRects().length === 0) {
                    return false;
                }

                if (element instanceof HTMLInputElement && ignoredTypes.has(element.type)) {
                    return false;
                }

                return Number.parseFloat(getComputedStyle(element).fontSize) < 16;
            })
            .map((element) => ({
                tag: element.tagName.toLowerCase(),
                name: element.getAttribute('name') ?? '',
                size: getComputedStyle(element).fontSize,
            }))
            .slice(0, 10);
    });
}

async function clippedTables(page: Page): Promise<Array<{ width: number; available: number }>> {
    return page.evaluate(() =>
        Array.from(document.querySelectorAll<HTMLElement>('.sn-table'))
            .map((table) => ({
                width: Math.round(table.getBoundingClientRect().width),
                available: Math.round(table.parentElement?.getBoundingClientRect().width ?? 0),
            }))
            .filter((entry) => entry.available > 0 && entry.width > entry.available + 2),
    );
}

async function loginAs(page: Page, account: { email: string; password: string }): Promise<void> {
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.fill('input[name="identifier"]', account.email);
    await page.fill('input[name="password"]', account.password);

    await Promise.all([
        page.waitForURL((url) => !url.pathname.startsWith('/login'), { timeout: 30_000 }),
        page.locator('form button[type="submit"]').click(),
    ]);
}

for (const path of PUBLIC_PATHS) {
    test(`public ${path} fits the viewport`, async ({ page }) => {
        const response = await page.goto(path, { waitUntil: 'domcontentloaded' });

        expect(response?.status() ?? 200).toBeLessThan(400);
        await settle(page);
        expect(await horizontalOverflow(page), `${path} must not scroll horizontally`).toBeLessThanOrEqual(2);

        if (await needsTouchInputs(page)) {
            expect(await undersizedInputs(page), `${path} inputs must be at least 16px`).toEqual([]);
        }
    });
}

test('product filter sheet stays usable on phones', async ({ page }) => {
    test.skip(!compact(page), 'Touch layout only');

    await page.goto('/search', { waitUntil: 'domcontentloaded' });
    await settle(page);

    await page.getByRole('button', { name: /Bộ lọc|Filters/i }).click();
    await expect(page.locator('.sn-sheet')).toBeVisible();
    expect(await undersizedInputs(page)).toEqual([]);

    const viewport = page.viewportSize();

    expect(viewport).not.toBeNull();

    await page.evaluate(() => {
        const root = document.documentElement;

        root.style.setProperty('--sn-vv-height', `${window.innerHeight - 300}px`);
        root.style.setProperty('--sn-vv-top', '0px');
        root.style.setProperty('--sn-keyboard-offset', '300px');
    });
    await page.waitForTimeout(100);

    const box = await page.locator('.sn-sheet').boundingBox();

    expect(box).not.toBeNull();
    expect(box!.y + box!.height).toBeLessThanOrEqual(viewport!.height - 300 + 2);
});

test('mobile header sheets stay inside the visible viewport', async ({ page }) => {
    test.skip(!compact(page), 'Touch layout only');

    await page.goto('/', { waitUntil: 'domcontentloaded' });
    await settle(page);

    await page.locator('.sn-storefront__menu-toggle').click();
    await expect(page.locator('.sn-sheet')).toBeVisible();

    const viewport = page.viewportSize();

    expect(viewport).not.toBeNull();

    let box = await page.locator('.sn-sheet').boundingBox();

    expect(box).not.toBeNull();
    expect(box!.x).toBeGreaterThanOrEqual(-1);
    expect(box!.y).toBeGreaterThanOrEqual(-1);
    expect(box!.x + box!.width).toBeLessThanOrEqual(viewport!.width + 1);
    expect(box!.y + box!.height).toBeLessThanOrEqual(viewport!.height + 1);

    await page.locator('.sn-sheet__close').click();
    await page.locator('.sn-storefront__search-toggle').click();
    await expect(page.locator('.sn-storefront__search-sheet input')).toBeVisible();

    const inputSize = await page
        .locator('.sn-storefront__search-sheet input')
        .evaluate((element) => Number.parseFloat(getComputedStyle(element).fontSize));

    expect(inputSize).toBeGreaterThanOrEqual(16);

    // Simulate the iOS keyboard shrinking the visual viewport.
    await page.evaluate(() => {
        const root = document.documentElement;

        root.style.setProperty('--sn-vv-height', `${window.innerHeight - 320}px`);
        root.style.setProperty('--sn-vv-top', '0px');
        root.style.setProperty('--sn-keyboard-offset', '320px');
    });
    await page.waitForTimeout(50);

    box = await page.locator('.sn-sheet').boundingBox();

    expect(box).not.toBeNull();
    expect(box!.y + box!.height).toBeLessThanOrEqual(viewport!.height - 320 + 2);
});

test.describe('authenticated surfaces', () => {
    test.describe.configure({ timeout: 120_000 });

    test.beforeEach(() => {
        test.skip(!AUTH_ENABLED, 'Set E2E_AUTH=1 against a seeded database to run role surfaces.');
    });

    for (const [role, paths] of Object.entries(ROLE_PATHS) as Array<[keyof typeof ACCOUNTS, string[]]>) {
        test(`${role} surfaces fit the viewport`, async ({ page }) => {
            await loginAs(page, ACCOUNTS[role]);

            for (const path of paths) {
                await page.goto(path, { waitUntil: 'domcontentloaded' });
                await settle(page);
                expect(await horizontalOverflow(page), `${path} must not scroll horizontally`).toBeLessThanOrEqual(2);

                if (await needsTouchInputs(page)) {
                    expect(await undersizedInputs(page), `${path} inputs must be at least 16px`).toEqual([]);
                }

                if (compact(page)) {
                    expect(await clippedTables(page), `${path} tables must fit their container`).toEqual([]);
                }
            }
        });
    }

    test('chat dock keeps its composer above the simulated keyboard', async ({ page }) => {
        test.skip(!compact(page), 'Touch layout only');

        await loginAs(page, ACCOUNTS.customer);

        const innerHeight = await page.evaluate(() => window.innerHeight);

        await page.goto('/', { waitUntil: 'domcontentloaded' });
        await settle(page);
        await page.locator('button[class*="launcher"]').click();
        await page.waitForTimeout(800);
        await page.locator('button[role="tab"]').nth(1).click();
        await page.waitForTimeout(400);

        const composer = page.locator('div[class*="dockContent"] textarea').first();

        await composer.focus();
        await page.evaluate((height) => {
            const root = document.documentElement;

            root.style.setProperty('--sn-vv-height', `${height - 320}px`);
            root.style.setProperty('--sn-vv-top', '0px');
            root.style.setProperty('--sn-keyboard-offset', '320px');
        }, innerHeight);
        await page.waitForTimeout(100);

        const box = await composer.boundingBox();

        expect(box).not.toBeNull();
        expect(box!.y + box!.height).toBeLessThanOrEqual(innerHeight - 320 + 2);
    });

    test('workspace drawer fits the phone viewport', async ({ page }) => {
        test.skip(!compact(page), 'Touch layout only');

        await loginAs(page, ACCOUNTS.admin);
        await page.goto('/admin/dashboard', { waitUntil: 'domcontentloaded' });
        await settle(page);

        await page.locator('.sn-workspace__toggle').click();
        await expect(page.locator('.sn-workspace__overlay')).toBeVisible();

        const viewport = page.viewportSize();
        const box = await page.locator('.sn-workspace__sidebar').boundingBox();

        expect(viewport).not.toBeNull();
        expect(box).not.toBeNull();
        expect(box!.x).toBeGreaterThanOrEqual(0);
        expect(box!.y).toBeGreaterThanOrEqual(0);
        expect(box!.x + box!.width).toBeLessThanOrEqual(viewport!.width + 1);
        expect(box!.y + box!.height).toBeLessThanOrEqual(viewport!.height + 1);

        const background = await page.locator('.sn-workspace__sidebar-card').evaluate((element) => getComputedStyle(element).backgroundColor);
        expect(background).toMatch(/^rgb\(/);
    });

    test('admin tables become cards on phones', async ({ page }) => {
        test.skip(!compact(page), 'Touch layout only');

        await loginAs(page, ACCOUNTS.admin);
        await page.goto('/admin/users', { waitUntil: 'domcontentloaded' });
        await settle(page);

        await expect(page.locator('.sn-table__head')).toBeHidden();
        await expect(page.locator('.sn-table__row').first()).toBeVisible();
        expect(await clippedTables(page)).toEqual([]);

        const display = await page
            .locator('.sn-table__row')
            .first()
            .evaluate((element) => getComputedStyle(element).display);
        expect(display).toBe('grid');
    });
});
