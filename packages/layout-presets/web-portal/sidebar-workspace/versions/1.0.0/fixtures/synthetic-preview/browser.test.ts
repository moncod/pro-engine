import { expect, test } from '@playwright/test';

test('renders bilingual adaptive navigation at the maintained viewport', async ({
    page,
}, testInfo) => {
    await page.goto('/#dashboard');
    const shell = page.locator('.sidebar-workspace-shell');

    await expect(
        page.getByText('Synthetic data — restricted validation only'),
    ).toBeVisible();
    await expect(
        page.getByRole('heading', { name: 'Dashboard', level: 1 }),
    ).toBeVisible();
    await expect(page.locator('a[href="#admin"]')).toHaveCount(0);
    await expect(page.locator('a[href="#dashboard"]')).toHaveAttribute(
        'aria-current',
        'page',
    );

    const before = await page.evaluate(() => ({
        document:
            document.documentElement.scrollWidth -
            document.documentElement.clientWidth,
        body: document.body.scrollWidth - document.body.clientWidth,
    }));
    expect(before.document).toBeLessThanOrEqual(0);
    expect(before.body).toBeLessThanOrEqual(0);

    if (testInfo.project.name === 'phone') {
        await page.locator('.drawer-trigger').click();
        await expect(shell).toHaveClass(/is-drawer-open/);
        await expect(page.locator('.drawer-scrim')).toBeVisible();
        await page.locator('a[href="#list"]').click();
        await expect(
            page.getByRole('heading', { name: 'Assets', level: 1 }),
        ).toBeVisible();
        await expect(shell).not.toHaveClass(/is-drawer-open/);
    } else {
        const main = page.getByRole('main');
        await expect(shell).toHaveClass(/is-expanded/);
        await page.locator('.desktop-expand').click();
        await expect(shell).not.toHaveClass(/is-expanded/);
        await expect(main).toBeVisible();
        await expect(page.locator('a[href="#dashboard"]')).toHaveAttribute(
            'aria-current',
            'page',
        );
    }

    await page.locator('.secondary').click();
    await expect(shell).toHaveAttribute('lang', 'km');
    await expect(page.getByText(/ទិន្នន័យគំរូសិប្បនិម្មិត/)).toBeVisible();
    const khmerHeading =
        testInfo.project.name === 'phone' ? 'ទ្រព្យសម្បត្តិ' : 'ផ្ទាំងគ្រប់គ្រង';
    await expect(
        page.getByRole('heading', { name: khmerHeading, level: 1 }),
    ).toBeVisible();

    const after = await page.evaluate(() => ({
        document:
            document.documentElement.scrollWidth -
            document.documentElement.clientWidth,
        body: document.body.scrollWidth - document.body.clientWidth,
    }));
    expect(after.document).toBeLessThanOrEqual(0);
    expect(after.body).toBeLessThanOrEqual(0);

    await page.screenshot({
        path: testInfo.outputPath(`${testInfo.project.name}.png`),
        fullPage: true,
        animations: 'disabled',
    });
});
