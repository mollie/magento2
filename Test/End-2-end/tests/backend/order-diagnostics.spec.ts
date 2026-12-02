/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

import {expect, test} from '@playwright/test';
import PlaceOrderComposite from "CompositeActions/PlaceOrderComposite";
import OrdersPage from "Pages/backend/OrdersPage";

const placeOrderComposite = new PlaceOrderComposite();
const ordersPage = new OrdersPage();

test('Shows the payment flow timeline and the status at Mollie on the order', async ({page}) => {
    const incrementId = await placeOrderComposite.placeOrder(page);

    await ordersPage.openByIncrementId(page, incrementId);
    await ordersPage.assertOrderStatusIs(page, 'Processing');
    await ordersPage.openTab(page, 'Mollie Diagnostics');

    const diagnostics = page.locator('[data-role=mollie-order-diagnostics]');
    await expect(diagnostics).toContainText(`#${incrementId}`);
    await expect(diagnostics.locator('[data-role=mollie-verdict]')).toContainText('Paid at Mollie and invoiced in Magento.');
    await expect(diagnostics.locator('[data-step=webhook_received]')).toContainText('Recorded');
    await expect(diagnostics.locator('[data-event-type=transaction_started]')).toBeVisible();
    await expect(diagnostics.locator('[data-event-type=customer_returned]')).toBeVisible();
    await expect(diagnostics.locator('[data-event-type=processing_finished]').first()).toContainText('paid');

    const checkStatus = diagnostics.locator('[data-role=mollie-check-status]');
    await expect(checkStatus).toBeEnabled();
    await checkStatus.click();

    const result = diagnostics.locator('[data-role=mollie-check-status-result]');
    await expect(result).toContainText('Mollie reports this payment as paid');
    await expect(result).toContainText('Checked at');
});
