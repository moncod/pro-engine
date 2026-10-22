import { expect, test } from '@playwright/test';

test('renders and behaves at the maintained viewport', async ({
    page,
}, testInfo) => {
    await page.goto('/#dashboard');
    await expect(
        page.getByText('Synthetic data — restricted validation only'),
    ).toBeVisible();
    await expect(
        page.getByRole('heading', { name: 'Dashboard', level: 1 }),
    ).toBeVisible();
    await expect(page.locator('a[href="#admin"]')).toHaveCount(0);

    const overflow = await page.evaluate(() => ({
        document:
            document.documentElement.scrollWidth -
            document.documentElement.clientWidth,
        body: document.body.scrollWidth - document.body.clientWidth,
    }));
    expect(overflow.document).toBeLessThanOrEqual(0);
    expect(overflow.body).toBeLessThanOrEqual(0);

    if (testInfo.project.name === 'phone') {
        await page.locator('.drawer-trigger').click();
        await expect(page.locator('.business-sidebar-shell')).toHaveClass(
            /is-drawer-open/,
        );
        await expect(page.locator('.drawer-scrim')).toBeVisible();
        await page.locator('a[href="#list"]').click();
        await expect(
            page.getByRole('heading', { name: 'Assets', level: 1 }),
        ).toBeVisible();
        await expect(page.locator('.business-sidebar-shell')).not.toHaveClass(
            /is-drawer-open/,
        );
    } else {
        await page.locator('.desktop-collapse').click();
        await expect(page.locator('.business-sidebar-shell')).toHaveClass(
            /is-collapsed/,
        );
        await expect(page.getByRole('main')).toBeVisible();
    }

    await page.locator('.secondary').click();
    await expect(page.locator('.business-sidebar-shell')).toHaveAttribute(
        'lang',
        'km',
    );
    await expect(page.getByText(/ទិន្នន័យគំរូសិប្បនិម្មិត/)).toBeVisible();

    await page.screenshot({
        path: testInfo.outputPath(`${testInfo.project.name}.png`),
        fullPage: true,
        animations: 'disabled',
    });
});
