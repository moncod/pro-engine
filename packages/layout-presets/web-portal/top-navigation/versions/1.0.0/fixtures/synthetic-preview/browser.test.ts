import { expect, test } from '@playwright/test';

test('renders and behaves at the maintained viewport', async ({
    page,
}, testInfo) => {
    await page.goto('/#dashboard');
    await expect(
        page.getByText('Synthetic data — restricted validation only'),
    ).toBeVisible();
    await expect(
        page.getByRole('heading', { name: 'Home', level: 1 }),
    ).toBeVisible();
    await expect(page.locator('a[href="#dashboard"]')).toHaveAttribute(
        'aria-current',
        'page',
    );

    const overflow = await page.evaluate(() => ({
        document:
            document.documentElement.scrollWidth -
            document.documentElement.clientWidth,
        body: document.body.scrollWidth - document.body.clientWidth,
    }));
    expect(overflow.document).toBeLessThanOrEqual(0);
    expect(overflow.body).toBeLessThanOrEqual(0);

    if (testInfo.project.name === 'desktop') {
        await expect(page.locator('.navigation')).toBeVisible();
        await page.locator('a[href="#list"]').click();
    } else {
        await page.locator('.menu-trigger').click();
        await expect(page.locator('.top-navigation-shell')).toHaveClass(
            /is-menu-open/,
        );
        await expect(page.locator('.menu-scrim')).toBeVisible();
        await page.locator('a[href="#list"]').click();
        await expect(page.locator('.top-navigation-shell')).not.toHaveClass(
            /is-menu-open/,
        );
    }

    await expect(
        page.getByRole('heading', { name: 'Services', level: 1 }),
    ).toBeVisible();
    await expect(page.locator('a[href="#list"]')).toHaveAttribute(
        'aria-current',
        'page',
    );

    await page.locator('.secondary').click();
    await expect(page.locator('.top-navigation-shell')).toHaveAttribute(
        'lang',
        'km',
    );
    await expect(page.getByText(/ទិន្នន័យគំរូសិប្បនិម្មិត/)).toBeVisible();
    await expect(
        page.getByRole('heading', { name: 'សេវាកម្ម', level: 1 }),
    ).toBeVisible();

    await page.screenshot({
        path: testInfo.outputPath(`${testInfo.project.name}.png`),
        fullPage: true,
        animations: 'disabled',
    });
});
