/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

import { Page, Response } from '@playwright/test';

const STATUS_URL = /\/V1\/mollie\/get-order\/by-hash\//;
const FAILED_STATUS_CODE = 500;

export default class PointOfSaleWaitPage {
    constructor(public expect) {}

    async failFirstStatusRequest(page: Page) {
        await page.route(
            STATUS_URL,
            (route) => route.fulfill({
                status: FAILED_STATUS_CODE,
                contentType: 'application/json',
                body: JSON.stringify({ message: 'Internal Error.' }),
            }),
            { times: 1 },
        );
    }

    waitForFailedStatusRequest(page: Page): Promise<Response> {
        return page.waitForResponse(
            (response) => STATUS_URL.test(response.url()) && response.status() === FAILED_STATUS_CODE,
        );
    }

    async assertThatWaitPageIsShown(page: Page) {
        await this.expect(page).toHaveURL(/mollie\/checkout\/pointofsale/);
    }

    async assertThatStatusIsShown(page: Page, status: string) {
        await this.expect(page.locator('#mollie-order-status')).toHaveText(`Current Status: ${status}`);
        await this.expect(page.locator('#mollie-order-error')).toBeHidden();
    }
}
