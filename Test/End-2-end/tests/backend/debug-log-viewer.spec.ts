/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

import {expect, test} from '@playwright/test';

test('Debug log viewer shows logged markup as text instead of rendering it', async ({page, request}) => {
    const marker = 'mollie-xss-' + Date.now();
    const payload = `<img src=x id=${marker} onerror=window.mollieXssExecuted=true>`;

    await request.get('/mollie/express/redirectToCart?token=' + encodeURIComponent(payload), {
        maxRedirects: 0,
        headers: {cookie: ''},
    });

    await page.goto('/admin/');
    const configLink = page.locator('[data-ui-id="menu-magento-config-system-config"] > a');
    await page.goto(await configLink.getAttribute('href'));
    await page.locator('.mollie-tab').click();
    await page.locator('.mollie-tab._show').waitFor({state: 'visible', timeout: 30000});
    await page.locator('.mollie-tab._show a', {hasText: 'General'}).click();
    await page.waitForURL(/admin\/system_config\/edit\/section\/mollie_general/);

    const debugButton = page.locator('#mm-mollie-button_debug');
    if (!await debugButton.isVisible()) {
        await page.locator('#mollie_general_debug_and_logging-head').click();
    }
    await debugButton.waitFor({state: 'visible', timeout: 10000});

    const result = page.locator('#mm-mollie-result_debug .result');
    await expect(async () => {
        await debugButton.click();
        await expect(result.locator('li').first()).toBeAttached({timeout: 5000});
    }).toPass({timeout: 60000});

    await expect(result).toContainText(marker);

    await expect(page.locator('#' + marker)).toHaveCount(0);
    expect(await page.evaluate(() => (window as unknown as {mollieXssExecuted?: boolean}).mollieXssExecuted === true)).toBe(false);
});
