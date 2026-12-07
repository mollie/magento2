/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

import { test, expect } from '@playwright/test';
import CheckoutPaymentPage from 'Pages/frontend/CheckoutPaymentPage';
import PointOfSaleWaitPage from 'Pages/frontend/PointOfSaleWaitPage';
import VisitCheckoutPaymentCompositeAction from 'CompositeActions/VisitCheckoutPaymentCompositeAction';

const checkoutPaymentPage = new CheckoutPaymentPage();
const pointOfSaleWaitPage = new PointOfSaleWaitPage(expect);
const visitCheckoutPayment = new VisitCheckoutPaymentCompositeAction();

test('[C1259056] Validate that Point Of Sale is not shown for a guest user', async ({ page }) => {
  await visitCheckoutPayment.visit(page);

  await expect(page.locator('[value="mollie_methods_pointofsale"]')).not.toBeVisible();
});

test('Keeps polling the order status on the Point Of Sale wait page after a failed status request', async ({ page }) => {
  await pointOfSaleWaitPage.failFirstStatusRequest(page);

  await visitCheckoutPayment.visit(page);
  await checkoutPaymentPage.selectPaymentMethodByCode(page, 'mollie_methods_pointofsale');
  await checkoutPaymentPage.selectFirstAvailableTerminal(page);

  const failedStatusRequest = pointOfSaleWaitPage.waitForFailedStatusRequest(page);
  await checkoutPaymentPage.placeOrder(page);

  await pointOfSaleWaitPage.assertThatWaitPageIsShown(page);
  await failedStatusRequest;
  await pointOfSaleWaitPage.assertThatStatusIsShown(page, 'pending');
});
