/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

import Cookies from "Services/Cookies";

const cookies = new Cookies();

export default class CheckoutPaymentPage {
  orderId = null;

  async selectPaymentMethod(page, name) {
    await page.getByText(name).waitFor({ state: 'visible' });
    await page.click(`text=${name}`);

    // Wait for all elements with the '.loader' class to be detached or invisible
    await page.waitForSelector('[data-role="loader"]:not(:visible)', { state: 'attached' });
  }

  async selectPaymentMethodByCode(page, code) {
    const radio = page.locator(`#${code}`);
    await radio.waitFor({ state: 'visible' });
    await radio.check();

    // Wait for all elements with the '.loader' class to be detached or invisible
    await page.waitForSelector('[data-role="loader"]:not(:visible)', { state: 'attached' });
  }

  async selectIssuer(page, issuer) {
    await page.locator(`text=${issuer}`).first().check();
  }

  async selectFirstAvailableIssuer(page) {
    await page.locator('.payment-method._active [name="issuer"]').first().waitFor({ state: 'visible' });
    await page.locator('.payment-method._active [name="issuer"]').first().check();
  }

  async selectFirstAvailableTerminal(page) {
    await page.locator('.payment-method._active [name="terminal"]').first().waitFor({ state: 'visible' });
    await page.locator('.payment-method._active [name="terminal"]').first().check();
  }

  async pressPlaceOrderButton(page) {
    await page.click('.payment-method._active .action.primary.checkout');
  }

  async enterCouponCode(page, code = 'H20') {
    await page.click('text=Apply Discount Code');
    await page.locator('[name=discount_code]').waitFor({ state: 'visible' });
    await page.fill('[name=discount_code]', code);
    await page.click('.action.action-apply');

    await page.locator('.totals.discount').waitFor({ state: 'visible' });
  }

  async checkSaveCard(page) {
    await page.getByLabel('Save your card for faster checkout').check();
  }

  async selectSavedCard(page) {
    await page.locator('.mollie-saved-cards-list [type="radio"]:not(#mollie-new-card)').first().waitFor({ state: 'visible' });
    await page.locator('.mollie-saved-cards-list [type="radio"]:not(#mollie-new-card)').first().check();
  }

  async selectNewCard(page) {
    await page.getByLabel('Use a new card').waitFor({ state: 'visible' });
    await page.getByLabel('Use a new card').check();
  }

  async placeOrder(page) {
    await this.pressPlaceOrderButton(page);
  }
}
