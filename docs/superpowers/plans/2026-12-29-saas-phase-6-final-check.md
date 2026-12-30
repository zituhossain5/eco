# SaaS Phase 6: final check

**Goal:** every route reviewed, the problems found fixed with a test first, the 15 checks of the prompt's §8 covered, a rehearsed migration, and one written go-live guide.

**Spec:** `docs/saas-roles-subscription-prompt.md` §2 (separation), §7 (Phase 6), §8 (tests). Branch `saas/phase-6`. No schema change. Nothing is pushed, merged or deployed.

## What the review found

544 dashboard routes go through `AdminMiddleware`/`AccessControl` (tested in Phases 2 and 5). The other 226 routes (shop, payments, webhooks, riders, customers, panel) were read one by one.

| # | Problem | Where | On the live site today? |
|---|---|---|---|
| 1 | Anyone can open any order's "success" page by its number: name, phone, address, download links | `customer/order-success/{id}` | yes |
| 2 | Order tracking by a 5-digit invoice number alone shows name, phone, address; no limit on tries | `customer/order-track/result` | yes |
| 3 | A bKash payment is not tied to its order: a small payment can mark another order as paid | `BkashController::callback` | yes, if bKash is on |
| 4 | The amount to pay comes from the browser session, which can belong to another order | bKash, aamarPay, UddoktaPay checkout | yes |
| 5 | Opening a payment link for a paid order sets it back to "pending"; cancel/late failure can also undo "paid" | all three | yes |
| 6 | UddoktaPay's background message always fails, so a customer who closes the page stays unpaid | `uddoktapay/ipn` | yes, if UddoktaPay is on |
| 7 | Steadfast messages are accepted from anyone when no token is saved: orders can be marked delivered or cancelled | `api/steadfast/webhook` | yes, if no token is saved |
| 8 | Old Laravel `password/*` pages next to our own reset pages | `Auth::routes` | yes (they only give an error) |
| 9 | No limit on tries: rider login, staff forgot/reset password, coupon, complaint, unfinished order | routes | yes |
| 10 | Rider photo and manual-payment logo keep the file ending the uploader sent (`.html`) | two controllers | yes |
| 11 | All stores save pictures in the same folders; a store could delete another store's file by its path | about 25 spots | only with a second store |
| 12 | Google/Facebook customer login uses the one app in `.env` for every store | login and register pages | only with a second store |

## Tasks (each: failing test, fix, green, commit)

1. **Payments** (3, 4, 5, 6). `Order::amountToPay()`; one `App\Services\OrderPayment` that records a confirmed payment: never less than the order amount, never twice, never undone. bKash: the invoice number sent to bKash carries the order id and is checked in bKash's own answer. IPN: check the key header, then ask UddoktaPay's server.
2. **Order privacy** (1, 2). `App\Support\OrderLink`: the success page opens with a key in the link, or for the customer who owns the order. Others go to the tracking page. Tracking hides name, phone and address unless invoice number and phone both match.
3. **Steadfast** (7). With no token saved, the message is only a hint: the status is asked from Steadfast's own server with the store's API keys, and that answer counts. With a token: as today.
4. **Small locks** (8, 9, 10).
5. **Files per store** (11, 12). `App\Support\StoreFiles`: Eco Earth BD keeps `public/uploads/...`; every other store gets `public/uploads/stores/<store>/...`. Every delete goes through it and refuses a file outside the store's own folder. Google/Facebook buttons only for the store the `.env` app belongs to.
6. **Route list test and §8.** A test holds the list of all routes outside the dashboard check, so a new public route fails until it is reviewed. The 15 checks are mapped to tests; missing ones are added.
7. **Rehearsal and guide.** `store:snapshot`: read-only counts, order totals and public addresses, to compare before and after. Full migration and rollback on a copy of the Eco Earth BD database. `docs/go-live-guide.md`.
8. **End.** Full suite, Blade check, browser check, `docs/saas-plan.md` §18.

## Review focus

- A guest who comes back from aamarPay loses the session (cross-site POST): the success page must still open.
- Eco Earth BD's picture paths, URLs and courier updates must not change.
- An order that is paid, then opened again through an old payment link, stays paid and keeps its order status.
- A picture path typed into a form as text must never let one store delete another store's file.
