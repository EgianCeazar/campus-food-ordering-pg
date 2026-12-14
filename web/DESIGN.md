# Design notes

The look borrows the patterns that food-ordering apps students already know
(foodpanda, GrabFood, and the campus pickup apps Transact Mobile Ordering and Grubhub Campus),
so the site feels familiar instead of like a school prototype.

## What we took from them

| Pattern | Seen on | Used here |
|---|---|---|
| White page, one strong brand color used sparingly | foodpanda (pink), GrabFood (green) | PUP maroon for the logo, main buttons and active states only |
| Search bar in the header | foodpanda, GrabFood | Searches dishes and stalls from any customer page |
| Round category shortcuts | foodpanda "Cuisines" | Silog, Rice, Noodles, Snacks, Drinks, Desserts |
| Big image cards with a one-line info row | both | Stall cards: cover art, open status, categories, starting price, earliest pickup |
| Restaurant header + sticky category tabs | GrabFood | Stall page header and tabs that jump to each menu section |
| Item card: text on the left, picture on the right, round **+** button | both | One tap adds one serving. Quantities are changed in the order panel or the cart |
| Order panel beside the menu, and a floating cart bar on phones | foodpanda | "Your order" panel on desktop, bottom bar on mobile |
| Live order tracking with steps | Transact, Grubhub | Big status, 4-step tracker, order number to show at the counter |
| Bottom tab bar on phones | every mobile food app | Home · Orders · Cart · Account for customers |
| Merchant portal with a sidebar | foodpanda / Grab partner portals | Vendor and admin pages use a sidebar layout with a kanban order queue |

## Tokens

- **Brand:** maroon `#8a1538` (hover `#6d0f2b`, tint `#fbeef1`). Gold `#f5b301` only for small highlights.
- **Text:** `#17171c` main, `#5f6170` secondary. **Lines:** `#e7e7ec`. **Surface:** `#f6f6f8`.
- **Status colors:** Pending amber, Preparing blue, Ready green, Completed gray, Cancelled and Unclaimed red.
- **Type:** the system UI font (Segoe UI on Windows, SF on Apple, Roboto on Android). Headings 700–800 with slightly tight letter-spacing.
- **Shape:** 14 px card radius, pill buttons and chips, soft shadows that grow on hover.
- **Icons and food art:** drawn as inline SVG in `app/ui.php`, so they work offline and under the strict CSP.
  Every dish now has a real photo in `public/uploads/menu/` (sources in PHOTO_CREDITS.md). A stall's cover uses its first dish's photo. If a photo file is missing, the drawing is shown instead.
