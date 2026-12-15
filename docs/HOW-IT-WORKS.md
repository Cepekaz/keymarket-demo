# How keymarket works

This guide explains the code in plain words: what happens when someone uses the site, where that code lives,
and why it was built that way. Most sections end with questions a reviewer might ask, with short answers.

1. [The big picture](#1-the-big-picture)
2. [The API: GraphQL](#2-the-api-graphql)
3. [The database](#3-the-database)
4. [Homepage](#4-homepage)
5. [Store and filters](#5-store-and-filters)
6. [Search](#6-search)
7. [Product page](#7-product-page)
8. [Cart](#8-cart)
9. [Checkout and payment](#9-checkout-and-payment)
10. [Accounts and login](#10-accounts-and-login)
11. [Security checklist](#11-security-checklist)
12. [The website (React)](#12-the-website-react)
13. [Tests](#13-tests)
14. [Deployment](#14-deployment)
15. [What could come next](#15-what-could-come-next)

## 1. The big picture

The app has three parts, each on its own free service:

| Part | What it is | Where |
|---|---|---|
| Website | A React app: HTML, JavaScript and CSS files that run in the browser | `frontend/`, hosted on Vercel |
| API | A PHP program (Symfony) that answers questions about products, carts and orders | `backend/`, a Docker container on Render |
| Database | PostgreSQL, where all data lives | Neon |

What happens when you open the homepage:

1. Vercel sends the website's files. Every address (for example `/store`) gets the same `index.html`
   ([`frontend/vercel.json`](../frontend/vercel.json)), and React Router then shows the right page.
2. The homepage asks for its data with the `homepage` query. Every request goes through one function,
   `execute()` in [`frontend/src/api/client.ts`](../frontend/src/api/client.ts).
3. `execute()` sends `POST /graphql` to the API. The JSON body holds the query text and its variables.
   When someone is logged in, it adds their login token in the `Authorization` header.
4. On Render, [`GraphQLController`](../backend/src/Controller/GraphQLController.php) hands the query to the
   GraphQL library, together with the schema from [`backend/graphql/schema.graphql`](../backend/graphql/schema.graphql).
5. The library calls one PHP method per field. The `homepage` field is answered by `QueryResolver::homepage()`,
   which asks [`HomepageService`](../backend/src/Homepage/HomepageService.php) for the blocks.
6. The service reads the database and returns PHP arrays. The library keeps only the fields the website asked
   for and sends them back as JSON.
7. React draws a component for each block.

Every other page works the same way. Only the query changes.

## 2. The API: GraphQL

The API has one address, `POST /graphql`. The website sends a query that names exactly the fields it needs:

```graphql
query {
  product(slug: "clair-obscur-expedition-33-pc-steam-key-global") {
    title
    lowestPrice { cents currency }
    offers { seller { name rating } price { cents } stock }
  }
}
```

**The schema is the contract.** [`schema.graphql`](../backend/graphql/schema.graphql) lists every query
(`homepage`, `products`, `searchSuggestions`, `product`, `cart`, `me`, `myOrders`, `order`), every mutation
(`register`, `login`, `checkout`, `payOrder`) and every type. Both sides are built from it:

- **Backend:** [`SchemaFactory`](../backend/src/GraphQL/SchemaFactory.php) connects each field to a PHP method with
  the same name. `Query.products` is answered by `QueryResolver::products()`, and `Product.offers` by
  `ProductResolver::offers()`. A field without a method, like `Product.title`, is read from the array its parent
  returned.
- **Frontend:** all queries are in [`frontend/src/api/documents.ts`](../frontend/src/api/documents.ts).
  `npm run codegen` generates TypeScript types from the schema and these queries into `frontend/src/gql/`.
  Asking for a field that doesn't exist becomes a compile error instead of a bug found later.

**Extra queries run only when asked for.** `Product.offers` needs its own SQL query. The store grid never asks for
offers, so it never pays for them. The product page does.

**Errors.** When the user did something wrong (bad input, not logged in, sold out), the code throws a
[`UserError`](../backend/src/Exception/UserError.php) with a code: `BAD_USER_INPUT`, `UNAUTHENTICATED`, `NOT_FOUND`,
`CONFLICT`, `OUT_OF_STOCK`, `ORDER_EXPIRED` or `RATE_LIMITED`. The API returns the message and the code, and the
website shows the message or reacts to the code. Any other error (a bug, or the database being down) is logged in
full, while the browser only sees "Internal server error", so no internal details leak.

**Depth limit.** A query nested more than 12 levels deep is refused before it runs. That is a cheap protection
against very expensive requests.

Questions you might get:

- *Why GraphQL and not REST?* Pages need different shapes of the same data. A product card needs a title and a
  price; the product page also needs offers and sellers. With GraphQL each page asks for exactly that in one
  request, and the schema gives both sides the same types.
- *What is a resolver?* The function that produces the value of one field.
- *How do you avoid the "N+1 queries" problem?* (Running one extra query for every item in a list.) Lists are
  loaded in batches. The cart loads all its products with one `WHERE id IN (...)` query, and order history loads
  any number of orders with four queries in total: orders, items, keys and payments.

## 3. The database

```mermaid
erDiagram
    platforms ||--o{ products : "has"
    regions ||--o{ products : "has"
    products ||--o{ offers : "is sold through"
    sellers ||--o{ offers : "makes"
    offers ||--o{ product_keys : "owns"
    users ||--o{ orders : "places"
    orders ||--o{ order_items : "contains"
    offers ||--o{ order_items : "is bought in"
    order_items ||--o{ product_keys : "gets"
    orders ||--o{ payments : "is paid by"
```

In one sentence: a **product** (for example "ELDEN RING (PC) Steam Key GLOBAL") is sold by several **sellers**
through **offers**, each with its own price, and every offer owns a pool of digital **keys**. An **order** contains
**order items**, and each item gets keys from the offer the buyer chose.

| Table | What one row is |
|---|---|
| `platforms`, `regions` | An entry of a lookup list with its display name ("Steam", "EUROPE"), so labels live in the database, not in the website |
| `products` | One sellable version: a game on one platform in one region. `family` groups the versions of one game, `search_text` is the name prepared for search, and `sold_count` measures popularity. |
| `sellers` | A seller with a rating and a "verified" flag |
| `offers` | One seller's price for one product. A seller has at most one offer per product. |
| `product_keys` | One digital key. Its `status` goes from `available` to `reserved` (at checkout, with a deadline in `reserved_until`) to `sold` (after payment). |
| `users` | An account: email (stored lowercase), password hash and display name |
| `orders` | A purchase: status, total, the reservation deadline `expires_at`, and an `idempotency_key` (section 9) |
| `order_items` | One line of an order. It copies the product title, seller name and price at the moment of purchase. |
| `payments` | Every payment attempt, failed ones too, with only the card brand and the last 4 digits |
| `homepage_blocks`, `banners`, `categories` | Homepage content (section 4) |

Two **views** do the arithmetic. A view is a saved query that can be read like a table:

- `offer_stock` counts each offer's free keys: the `available` ones, plus `reserved` ones whose deadline has passed.
- `product_listing` is a product plus its cheapest in-stock price, the number of sellers with stock, and the
  discount compared with the official price. The store, search and homepage rails read products from this view.

**Money is stored in cents**, as whole numbers (`price_cents INT`). A decimal like 0.10 can't be stored exactly as a
floating-point number, and rounding errors in money are bugs.

**Migrations** in [`backend/migrations/`](../backend/migrations/) create the tables. Each one is a PHP class with SQL,
and Doctrine records which ones already ran. The API container runs them at every start, so the database is always
up to date.

**Demo data** comes from [`backend/data/catalog.json`](../backend/data/catalog.json) (78 games, 2 DLCs, 15 gift
cards, 6 subscriptions, 8 sellers) and [`backend/data/homepage.json`](../backend/data/homepage.json).
`php bin/console app:seed` ([`DemoDataSeeder`](../backend/src/Seed/DemoDataSeeder.php)) turns them into 281 products
with offers, prices and fake keys. It uses a fixed random seed, so every run creates the same data. It does nothing
when products already exist, and `--force` wipes everything and starts over.

Questions you might get:

- *Why a row for every single key?* A key is the thing being sold. With one row per key, "reserve two keys for this
  order" is one SQL statement, and the same key can't be sold twice.
- *Why do order items copy the title and the price?* Prices change all the time. An order must keep showing what the
  buyer actually paid.
- *Why are order ids UUIDs?* They appear in addresses (`/orders/<id>`). Random ids can't be guessed by counting
  up. The API also checks that the order belongs to the signed-in user.

## 4. Homepage

The assignment asks for a homepage made of blocks, where each block gets its content from its own backend service
or database and nothing is hardcoded in the frontend. This is how it works here:

1. The `homepage_blocks` table is the layout. Each row is one block with a `position` (the order), a `type` (which
   service builds it), a `title`, a `config` with options as JSON (for example `{"limit": 12}`) and `is_active`.
2. [`HomepageService`](../backend/src/Homepage/HomepageService.php) reads the active rows in order and hands each one
   to the **provider** for its type.
3. A provider is a class that implements [`HomepageBlockProvider`](../backend/src/Homepage/HomepageBlockProvider.php).
   Symfony finds all of them automatically. There are six:

   | `type` | Provider | Where its data comes from |
   |---|---|---|
   | `banner_carousel` | `BannerCarouselProvider` | the `banners` table: active banners whose start and end times (if set) include the current moment |
   | `category_grid` | `CategoryGridProvider` | the `categories` table |
   | `best_sellers` | `BestSellersProvider` | products with the highest `sold_count`, which grows with every purchase |
   | `deals` | `DealsProvider` | products with the biggest discount |
   | `new_releases` | `NewReleasesProvider` | the most recently released games |
   | `product_type_rail` | `ProductTypeRailProvider` | the most popular products of one type ("Gift cards", "Subscriptions") |

4. Each block is cached on its own for a short time: 60 seconds, unless its `config` says otherwise.
5. If a provider fails, the error is logged and only that block is left out. The rest of the page still loads.
6. In GraphQL, `HomepageBlock` is a **union**: a list whose items can be of different types (`BannerCarouselBlock`,
   `CategoryGridBlock`, `ProductRailBlock`). React's [`HomePage`](../frontend/src/pages/HomePage.tsx) looks at each
   block's `__typename` and draws the matching component.

Product rails show **one version per game** (`DISTINCT ON (family)` in SQL), so "Best sellers" doesn't show
ELDEN RING three times, for PC, Xbox and PlayStation.

Questions you might get:

- *How do you add a new kind of block?* Write a provider class, insert a row into `homepage_blocks`, and add a React
  component for the new type. The homepage code doesn't change.
- *How do you reorder the homepage?* Change `position` in the database. No deploy is needed.
- *Why cache each block separately?* The homepage is the busiest page and its rails change slowly. Each block can
  have its own cache lifetime, and the cache key includes the block's settings, so editing one block refreshes only
  that block.
- *What does the frontend still decide?* Only how each block type looks. Even the category icons come from the
  database as a key (`"pc"`, `"gift"`) that the website maps to a drawing.

## 5. Store and filters

The store page ([`StorePage.tsx`](../frontend/src/pages/StorePage.tsx)) keeps every choice in the address, for example
`/store?q=elden&platforms=steam,xbox&sort=PRICE_ASC`. A results page can be bookmarked or shared, and the back button
works. [`storeParams.ts`](../frontend/src/lib/storeParams.ts) converts between the address and the `ProductFilter`
input of the `products` query, and ignores values that make no sense.

On the server, [`ProductRepository::search()`](../backend/src/Catalog/ProductRepository.php) builds one SQL query:

- **Filters** become `WHERE` conditions: platforms, regions, types, and a price range on the cheapest offer.
  Products nobody has keys for are hidden unless the filter asks for them (`includeOutOfStock`).
- **Sorting** is picked from a fixed list: relevance, popularity, price in both directions, newest, biggest
  discount. Text from the user never becomes part of the SQL.
- **The page and the total come from one query.** A window function, `COUNT(*) OVER ()`, counts all matching rows
  before `LIMIT` cuts out one page.

**Facets** are the counts next to each filter option, like "Steam (89)". Each facet ignores its own filter: after you
tick Steam, the platform list still shows how many Xbox products there are, so you can add Xbox too. The other
filters still apply. The website hides options that would give no results.

Questions you might get:

- *How do you prevent SQL injection?* Every value goes into the query as a parameter (`:name`) and is never pasted
  into the SQL text. Sort orders come from a fixed list.
- *Why does the Xbox count stay when Steam is ticked?* That is how faceted search works on most shops: you see what
  you would get by widening the choice.
- *Why does the price filter use the cheapest offer?* That's the price the buyer sees on the product card.

## 6. Search

Search is used in two places: the search box in the header, with instant suggestions while you type, and the store,
with the full results. Both use the same matching code in
[`ProductRepository`](../backend/src/Catalog/ProductRepository.php).

### Step 1: make both sides comparable

[`TextNormalizer`](../backend/src/Catalog/TextNormalizer.php) turns any text into plain lowercase words:

| Input | Normalized |
|---|---|
| `Marvel’s Spider-Man™ Remastered` | `marvels spider man remastered` |
| `God of War Ragnarök` | `god of war ragnarok` |
| `S.T.A.L.K.E.R. 2` | `stalker 2` |

The same function runs on product names (saved in `products.search_text` when the data is loaded) and on what the
user types, so both sides always look alike.

### Step 2: match every word

A product matches when **every word** of the query matches one of the product's words. Each word is checked with
these rules, in order (`allWordsMatch()`):

1. **As typed:** a word of the product starts with it. `witch` finds "Witcher", and `silks` already finds "Silksong"
   while you type. It must be the start of a word, so `witch` doesn't find "Switch".
2. **Only if no product at all has a word starting with it**, and it has 4 or more letters, the word is probably
   glued or misspelled:
   - **Glued words, or the end of a word:** `hollowknight` finds "Hollow Knight", and `punk` finds "Cyberpunk".
   - **A typo:** the product has a word with the same first letter that is at most 1 edit away, or 2 edits for words
     of 8 or more letters. `cyberpnk` finds "Cyberpunk". Two neighbouring letters swapped also count: `wticher`
     finds "Witcher".

An **edit** is one letter added, removed or changed. The number of edits between two words is called their
*Levenshtein distance*. PostgreSQL computes it with the `fuzzystrmatch` extension.

The rule "only if no product has a word starting with it" keeps the results clean. `elden` is a word of a real
product, so it never finds look-alikes such as "elder". Words shorter than 4 letters must match as typed, so `cod`
doesn't find "god". And a game that isn't sold here finds nothing: `mario` is not close enough to anything.

**A last resort for several words:** when no product matches word by word, the whole query is compared with each
name using trigram similarity (`pg_trgm`, the share of 3-letter chunks two texts have in common). A similarity of 0.5
or more counts as a match, so `red ded redemtion` finds Red Dead Redemption 2.

### Step 3: rank the results

With a query, the store sorts by relevance: names that **start with** the query come first, then names that
**contain** it, then typo matches. Ties go to the more similar name, then to the more popular product.

### Step 4: "Did you mean ...?"

- If nothing matched, `closestName()` tries once more, now allowing typos in 3-letter words too, and suggests the most
  similar name. `eldn rng` gives "Did you mean ELDEN RING?".
- If only typo matches were found, it suggests the name that was matched. `wticher` gives
  "Did you mean The Witcher 3: Wild Hunt?".
- A game that isn't sold here gets no suggestion (`mario`).

### The search box

[`SearchBox.tsx`](../frontend/src/components/layout/SearchBox.tsx) waits until you stop typing for 200 ms (a
*debounce*), so it doesn't send a request for every letter. It needs at least 2 characters and shows up to 6
suggestions with prices. The arrow keys move through them and Enter opens one. Enter without a selection opens the
full results in the store.

### Why it was built this way

The first version used only trigram similarity. It missed swapped letters (`wticher` shares too few 3-letter chunks
with "witcher") and matched games that aren't sold (`mario` looks like "marine" in Space Marine 2). The word rules
above fixed both. The integration tests in [`CatalogTest`](../backend/tests/Integration/CatalogTest.php) pin down each
rule with real searches.

Questions you might get:

- *Why not Elasticsearch or Algolia?* The catalog has 281 products. PostgreSQL handles that well and keeps the system
  to one database. A catalog with millions of products would need a search engine.
- *Would it stay fast with a much bigger catalog?* No. The typo rules compare words one by one across all product
  names. That's fine for a few hundred products, but for millions they would need a separate table of known words
  to look typos up in, or a search engine.
- *Why must the first letter be the same?* People rarely get the first letter wrong, and the rule removes many false
  matches.

## 7. Product page

[`ProductPage.tsx`](../frontend/src/pages/ProductPage.tsx) runs the `product(slug)` query. The slug is the readable
part of the address, as in `/product/clair-obscur-expedition-33-pc-steam-key-global`.

- The details (description, genres, release date, screenshots, and how to activate a key on this platform) come from
  the `products` and `platforms` tables.
- `offers` lists every seller's offer: offers with stock first, cheapest first, then the best-rated seller
  ([`OfferRepository`](../backend/src/Catalog/OfferRepository.php)). Stock is counted live from the keys. The page
  features the cheapest offer with stock as "Best offer".
- `otherVersions` lists the same game on other platforms and regions, found through its `family`.
- The lowest price and the "-xx%" discount come from the `product_listing` view.

"Add to cart" stores only the offer's id. A slug that doesn't exist returns `null`, and the page says the product does
not exist.

## 8. Cart

The cart lives in the browser's `localStorage`, like on most shops, so visitors can fill it without an account
([`CartContext.tsx`](../frontend/src/cart/CartContext.tsx)). It stores only offer ids and quantities, and it stays in
sync between open tabs.

Prices are never stored in the browser. The cart page sends the ids to the `cart` query, and
[`CartService`](../backend/src/Cart/CartService.php) answers with today's price, the stock, and a problem for each line
if there is one: `NOT_FOUND`, `OUT_OF_STOCK` or `INSUFFICIENT_STOCK`. While any line has a problem, checkout is
disabled. [`CartLines`](../backend/src/Cart/CartLines.php) checks the list first: it merges repeated offers, caps each
quantity at 10 and allows at most 20 different offers.

Questions you might get:

- *Can someone change a price in localStorage?* There is no price there to change. At checkout the server reads the
  prices from the database.
- *Why not keep the cart on the server?* Visitors could not use it before signing up, and it would add a table and
  more requests for little benefit in a demo. Saving the cart to the account is a natural next step.

## 9. Checkout and payment

### The steps

1. **Cart page:** "Proceed to checkout" needs an account. Visitors are sent to log in and then come back. The page
   creates a random **idempotency key** for the current cart (explained below).
2. **`checkout` mutation:** [`CheckoutService`](../backend/src/Order/CheckoutService.php) turns the cart into an
   unpaid order and reserves the keys, all in **one database transaction**:
   1. read the prices from the database (the browser never decides what it pays);
   2. insert the order with status `pending_payment` and a deadline 15 minutes from now;
   3. insert one order item per offer;
   4. reserve exactly the right number of keys for each item.

   If any item can't get enough keys, the code throws an error and the database rolls the whole transaction back,
   so no half-created order is left behind.
3. **Payment page** (`/checkout/<order id>`) shows a countdown to the deadline and the test cards.
4. **`payOrder` mutation:** [`PaymentService`](../backend/src/Payment/PaymentService.php) checks the card, charges it
   through the simulated provider, and on success marks the order as paid and its keys as sold.
5. **Order page** (`/orders/<order id>`) shows the keys. The API sends them only once the order is paid. **My orders**
   lists all your orders.

### Two buyers, one key: row locks

Keys are reserved with this SQL:

```sql
WITH picked AS (
    SELECT id FROM product_keys
    WHERE offer_id = :offer
      AND (status = 'available' OR (status = 'reserved' AND reserved_until < now()))
    ORDER BY id
    LIMIT :quantity
    FOR UPDATE SKIP LOCKED
)
UPDATE product_keys k
SET status = 'reserved', reserved_until = :until, order_item_id = :item
FROM picked WHERE k.id = picked.id
RETURNING k.id
```

`FOR UPDATE` locks the chosen rows until the transaction ends. `SKIP LOCKED` makes another checkout that runs at the
same moment skip those rows instead of waiting for them. So when two people buy the last key at the same time, one of
them gets it. The other finds no free key, gets "Only 0 key(s) left", and its transaction is rolled back.

### Reservations that expire by themselves

A key counts as free when it is `available`, **or** when it is `reserved` and its deadline has passed. The stock view
and the reservation query above both use this rule. So when someone abandons a checkout, its keys become free again
after 15 minutes, without any background job, and the order is shown as `EXPIRED`. All deadlines use the database
clock (`now()`), so the whole system works with one clock.

### Idempotency: retrying is safe

An operation is idempotent when doing it twice has the same effect as doing it once. A network error or a double
click can send the same checkout twice. The website sends the same random key with every retry of the same cart, and
the database allows each (user, key) pair only once. The second request finds the order that the first one created
and returns it, instead of reserving more keys.

### Paying exactly once

`PaymentService` locks the order row (`SELECT ... FOR UPDATE`) before charging. If the same payment arrives twice, the
second request waits for the first to finish, then sees that the order is already paid and does nothing more.

It also checks that the order hasn't expired and still holds all its reserved keys. When the charge succeeds, the
same transaction:

- records the payment (failed attempts are recorded too);
- sets the order to `paid` and its keys to `sold`;
- adds the quantities to `products.sold_count`, which feeds the "Best sellers" block.

### The simulated provider

[`MockPaymentProvider`](../backend/src/Payment/MockPaymentProvider.php) behaves like a real provider in test mode, with
the test card numbers Stripe publishes:

| Card | Result |
|---|---|
| 4242 4242 4242 4242 | Paid (Visa) |
| 5555 5555 5555 4444 | Paid (Mastercard) |
| 4000 0000 0000 0002 | Declined |
| 4000 0000 0000 9995 | Insufficient funds |

Any other number is refused, so a real card can never be charged. Before that,
[`CardDetails`](../backend/src/Payment/CardDetails.php) checks the format: 12 to 19 digits with a valid Luhn checksum
(the check digit every card number ends with), an expiry date that hasn't passed, a CVC of 3 or 4 digits, and the
name on the card. The database stores only the card brand and the last 4 digits.

Questions you might get:

- *What happens when a card is declined?* The attempt is saved as failed, the order stays `pending_payment`, and its
  keys stay reserved until the deadline. The buyer can try another card.
- *What if a real payment succeeds but the server crashes before saving it?* With the mock this can't happen: the
  charge and the database changes are one transaction. A real provider charges on its own servers, outside our
  transaction, so we would use its payment intents and webhooks: the provider calls our API when a payment is final,
  and that call marks the order as paid.
- *Why not charge inside the transaction with a real provider?* A network call can take seconds, and the order and
  its keys would stay locked all that time.
- *Why 15 minutes?* Long enough to pay, short enough that abandoned checkouts don't block stock for long. It is one
  constant: `CheckoutService::RESERVATION_MINUTES`.

## 10. Accounts and login

**Signing up** ([`AuthService::register()`](../backend/src/Auth/AuthService.php)) checks the email, a password of 8 to
72 characters and a display name. Then it saves the user with the password hashed by `password_hash()`, which uses
bcrypt with a random salt. The password itself is never stored. Emails are saved in lowercase and must be unique.

**Logging in** checks the password with `password_verify()` and returns a **login token**. Some details:

- The error is "Invalid email or password" in both cases, so nobody can find out which emails have accounts.
- For an unknown email the code still checks the password against a dummy hash, so both cases take the same time
  and the response time gives nothing away either.
- **Rate limits** (Symfony RateLimiter): 10 login attempts per 15 minutes for each IP address and email, and 10 new
  accounts per hour for each IP address. A successful login resets the login counter.

**The token** is a JSON Web Token (JWT) made by [`JwtService`](../backend/src/Auth/JwtService.php). It says
"user 42, valid until this time" and is signed with a secret key (`JWT_SECRET`, HMAC-SHA256). Nobody can change the
user id or the expiry time without the secret, so the API can trust the token without keeping a table of sessions.
Tokens are valid for 7 days. In production, the placeholder secret that is committed in git is rejected.

**On every request**, [`ContextFactory`](../backend/src/GraphQL/ContextFactory.php) reads the
`Authorization: Bearer <token>` header and loads the user. No token, or an invalid one, means a visitor. The protected
fields (`checkout`, `payOrder`, `myOrders`, `order`) call `requireUserId()`, which answers `UNAUTHENTICATED` to
visitors. Order queries always filter by the signed-in user's id, so nobody can read someone else's order, even with
its id.

**In the website**, the token is saved in `localStorage`, so reloading the page keeps you logged in
([`AuthContext.tsx`](../frontend/src/auth/AuthContext.tsx)). If the API answers `UNAUTHENTICATED` to a request that had
a token (for example, it expired), the site logs out quietly. [`RequireAuth`](../frontend/src/auth/RequireAuth.tsx)
sends visitors from protected pages to the login page and brings them back afterwards. That is only for a friendly
UI; the real check happens in the API. The page it goes back to is checked by
[`safeNextPath()`](../frontend/src/auth/nextPath.ts), so a crafted link like `/login?next=https://evil.example` can't
send people to another website after they log in (an "open redirect").

Questions you might get:

- *Why tokens and not session cookies?* The website (Vercel) and the API (Render) are on different domains, and
  browsers block cookies between sites more and more.
- *Is localStorage a safe place for the token?* It is a trade-off. JavaScript on the page can read it, so a
  cross-site scripting (XSS) bug could steal it. React escapes everything it displays, which blocks the usual way in.
  A bigger site could serve the website and the API from one domain and keep the token in an `httpOnly` cookie, which
  JavaScript can't read.
- *What happens at logout?* The website forgets the token. The token itself stays valid until it expires, because the
  server keeps no list of sessions. Short-lived tokens with refresh tokens, or a list of revoked tokens, would fix that.
- *Why at most 72 characters?* bcrypt only uses the first 72 bytes of a password.

## 11. Security checklist

| Risk | What the code does |
|---|---|
| SQL injection | Values are always query parameters, sort orders come from a fixed list, and search words are reduced to letters and digits |
| Stolen passwords | Only bcrypt hashes are stored; passwords are never logged or returned |
| Password guessing | Rate limits on login and sign-up |
| Reading other people's orders | Every order query filters by the signed-in user's id, and order ids are random UUIDs |
| Changing prices in the browser | Prices are read from the database at checkout |
| Selling one key twice | Row locks, and one transaction per checkout and per payment |
| Card data | Only test cards are accepted, and only the brand and last 4 digits are stored |
| Other websites calling the API from a browser | CORS allows only the website's own address |
| Errors that reveal internals | In production the API answers "Internal server error" and logs the details |
| Very expensive requests | Queries deeper than 12 levels are refused, and a page holds at most 60 products |
| Secrets in git | Real secrets live only in Render's settings; the `.env` file in git holds placeholders |

## 12. The website (React)

- [`main.tsx`](../frontend/src/main.tsx) sets up what every page uses: TanStack Query (loading, caching and errors for
  API data), React Router (addresses to pages), and the login and cart state.
- [`App.tsx`](../frontend/src/App.tsx) lists every page and its address. Checkout and the order pages are wrapped in
  `RequireAuth`.
- **TanStack Query** keeps API answers in a cache, keyed by the query and its variables. Going back to a page you just
  saw shows it at once. A failed request is retried only when the server couldn't be reached or crashed: a "not
  found" answer won't change by asking again.
- **Styling:** [`global.css`](../frontend/src/styles/global.css) defines Eneba's colours and the Metropolis font as CSS
  variables. Every component has its own CSS module (`*.module.css`), so class names never clash.
- **A waking server:** when a request takes longer than 4 seconds, the layout shows a notice that the free server is
  waking up.
- **Keyboard and screen readers:** the search box is a combobox with the matching ARIA attributes, so screen readers
  announce the suggestions, and the arrow keys and Enter work.

## 13. Tests

| Where | What is checked |
|---|---|
| `backend/tests/Unit/` (36 tests) | Login tokens (tampered, expired, signed with another secret), cart validation, text normalization, card checks (Luhn, expiry), the payment provider's test cards |
| [`AuthTest`](../backend/tests/Integration/AuthTest.php) | Sign-up, login, protected fields, blocking after too many failed logins |
| [`CatalogTest`](../backend/tests/Integration/CatalogTest.php) | Every search rule with real searches, filters and facet counts, sorting, pagination, the product page |
| [`CheckoutTest`](../backend/tests/Integration/CheckoutTest.php) | Reserving and delivering keys, retried checkouts, stock limits, declined cards, paying twice, expired reservations, private orders, server-side cart prices |
| [`HomepageTest`](../backend/tests/Integration/HomepageTest.php) | Blocks come from the database in order, one version per game, unknown block types are skipped |
| `frontend/src/**/*.test.ts(x)` (28 tests) | Cart helpers, filters in the address, money formatting, pagination, product cards, the login redirect check, and the store page with a fake API |

The integration tests (39 in total) send real HTTP requests to `POST /graphql`, with a real PostgreSQL database
behind them. It is a separate test database, and the demo data is loaded into it again at the start of every run.
The README shows how to run all the tests.

## 14. Deployment

[DEPLOY.md](DEPLOY.md) has the step-by-step setup. In short:

- **API:** Render builds [`backend/Dockerfile`](../backend/Dockerfile): PHP 8.4 with Apache, production dependencies
  only, and a prepared Symfony cache. At every start, [`start.sh`](../backend/docker/start.sh) runs the migrations,
  loads the demo data if the database is empty, and then starts Apache. Render rebuilds only when something in
  `backend/` changes.
- **Website:** Vercel runs `npm run build` in `frontend/`. The API address comes from the `VITE_API_URL` setting and
  is written into the built files.
- **Database:** Neon. The live demo uses the `production` branch. Development used a separate `dev` branch, with its
  own test database for the integration tests.

## 15. What could come next

- A real payment provider (for example Stripe), with payment intents and webhooks.
- Sending the keys and an order confirmation by email.
- Cancelling an unpaid order. The `CANCELLED` status exists in the schema, but nothing sets it yet.
- Password reset and email verification.
- Shorter-lived login tokens with refresh tokens, or an `httpOnly` cookie on a shared domain.
- A seller side: creating offers and uploading keys.
- An admin screen for homepage blocks and banners.
- A table of known words, or a search engine, for a much bigger catalog.
- End-to-end tests in a real browser (for example with Playwright).
