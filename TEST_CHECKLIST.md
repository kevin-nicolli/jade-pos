# Jade POS PWA — Manual Test Checklist

Use this checklist on a real touch device (360–430 px wide) before going live.
Run the automated checks first:

```bash
npm run build
php vendor/phpunit/phpunit/phpunit --colors=never
npx playwright test
```

## 1. Install and shell

- [ ] Open `/app/pos` in Chrome or Safari on the tablet/phone.
- [ ] Confirm the browser offers "Install app" / "Add to Home Screen".
- [ ] Launch from the home screen: the app opens standalone (no browser bar).
- [ ] Top bar is at most 52 px tall. Order tabs scroll sideways; `+` adds a new tab.
- [ ] `B2C | B2B` toggle switches per tab and is saved on the receipt. In `B2B`, a unit with a wholesale price uses that price in the item sheet, cart, checkout total, payload, and receipt.
- [ ] Sync badge shows `Online (Synced)` while connected.
- [ ] No page scrolls sideways at 360 px or 412 px width.
- [ ] Every button and input is at least 48 × 48 px with 8 px gaps.

## 2. Touch cart and bottom sheets

- [ ] Tap `Search / Numpad`, search a product, tap it. Product results and cart lines show a small product image or the fallback box image. The Item sheet opens.
- [ ] Swipe the sheet handle down to dismiss it. Tap the dim overlay to dismiss it.
- [ ] In the Item sheet, switch units (`pc`, `pack`, `case`, `kg`). Price and subtotal update live.
- [ ] Enter a decimal quantity (for example `1.5` kg) with the custom keypad.
- [ ] Add an inline discount (fixed or `%`) and tap `Update Item`.
- [ ] Use the `−` / `+` steppers on the cart line. `−` at 1 removes the line.
- [ ] Tap `Charge ₱…`. The Checkout sheet opens.
- [ ] Tap Tax and Discount pills. Totals update.
- [ ] Tap quick bills `Exact`, `₱50`, `₱100`, `₱200`, `₱500`, `₱1,000`. Tendered and `Change Due` update.
- [ ] Tap `Complete Sale`. The Receipt sheet shows the thermal card, `OFFLINE-YYYYMMDD-XXXX` number, `client_uuid`, and sync pill.
- [ ] Tap `Print / Share` and `New Sale`.

## 3. Scanner

- [ ] Tap the scanner button in the dock. The camera preview opens (front camera on phones).
- [ ] Tap `Switch camera` to toggle front/rear camera.
- [ ] Scan a product barcode. The device vibrates 40 ms and a green toast shows name, unit, and price.
- [ ] Scan the same barcode twice quickly. The second scan is ignored (cooldown).
- [ ] Deny camera permission. The strip shows a message and manual entry still works.
- [ ] Type a product code in manual entry and tap `Add`.

## 4. Offline operation

- [ ] While online, open the app once so the service worker installs.
- [ ] Turn on Airplane Mode (or DevTools → Network → Offline).
- [ ] Reload the page. The POS shell, products, units, and settings still load with no errors.
- [ ] In DevTools, open Cache Storage and check the cached `/app/pos` response: it has no `syncToken`. `localStorage` has no `jade_pos_sync_token`.
- [ ] Badge shows `Offline (0 queued)`.
- [ ] Try to sell more than the available stock (for example, two lines of the same `kg` product that add up to more than stock). `Complete Sale` is disabled and the sheet shows how much stock is left.
- [ ] Complete two sales offline: one multi-unit sale and one decimal `kg` sale with a quick bill.
- [ ] Badge shows `Offline (2 queued)`. Stock counts go down locally.
- [ ] Open the Sync Queue sheet. Both sales show `Queued` with UUIDs.
- [ ] Tap `Export CSV` and confirm the file downloads.
- [ ] Turn off Airplane Mode. Badge changes to `Syncing...` then `Online (Synced)`.
- [ ] Open the Sync Queue sheet. It is empty.
- [ ] Check the server sales list: exactly two new sales, no duplicates.
- [ ] Check product stock on the server: it matches the local stock.

## 5. Sync failure and dead-letter

- [ ] Stop the server or block `/api/v1/sync/sales` while online, then complete a sale.
- [ ] Badge shows `Sync Issue`. The queue entry shows attempts and the last error.
- [ ] Restore the server and tap `Sync Now` in the Sync Queue sheet. The sale syncs.
- [ ] Send a sale the server rejects (for example, stock too low). The queue entry shows `Needs Review` and stays in the queue for manual follow-up.

## 6. Backup and restore

- [ ] Open `Backup & Data`. Confirm storage MB and persistence status are shown.
- [ ] Tap `Export Full Backup`. Confirm the JSON file downloads.
- [ ] Open the JSON file. Confirm `schema_version`, `exported_at`, `checksum`, and tables `products`, `units`, `settings`, `sales`, `sync_queue` exist.
- [ ] Confirm the file does not contain the sync token.
- [ ] Tap `Today's Sales CSV`. Confirm the CSV downloads with today's sales.
- [ ] On a second device or a cleared browser, sign in and open `/app/pos`.
- [ ] Open `Backup & Data`, tap `Import Backup`, and choose the backup file.
- [ ] Confirm the preview shows counts for products, units, settings, sales, and queue.
- [ ] Tap `Merge (skip existing UUIDs)`. Existing records stay; new records are added.
- [ ] Import again and tap `Replace All`. Confirm a safety snapshot JSON downloads first.
- [ ] Confirm products, sales, and the unsynced queue match the backup exactly.
- [ ] Edit one character in the backup JSON and import it again. Confirm the checksum error is shown and nothing is imported.

## 7. PWA update

- [ ] Deploy a new build while the app is open.
- [ ] Reopen or refresh the app. The non-blocking "New version available" banner appears.
- [ ] Tap `Update`. The app reloads on the new version.
