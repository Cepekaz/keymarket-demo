# keymarket

A marketplace for digital game keys in the style of [eneba.com](https://www.eneba.com), built for the
Eneba Software Engineer Intern assignment.

**This is a demo.** It is not affiliated with Eneba. Payments are simulated and every key is fake.

| | |
|---|---|
| **Website** | https://keymarket-demo-zeta.vercel.app |
| **API (GraphQL)** | https://keymarket-api-s86d.onrender.com/graphql ([health check](https://keymarket-api-s86d.onrender.com/health)) |
| **Code** | https://github.com/Cepekaz/keymarket-demo |
| **AI chat log** | [docs/ai-chat-log.md](docs/ai-chat-log.md), the whole conversation with the coding agent |

> The API runs on Render's free plan, which sleeps after 15 minutes without visitors. If the first page loads
> slowly, wait about a minute: the site shows a notice while the server wakes up.

## Try it

1. Open the website and search for a game, for example `witcher`, or misspell one: `cyberpnk`.
2. On the product page, pick a seller and add the key to the cart.
3. Log in with the demo account `demo@eneba.test` / `demo1234` (the login page fills it in for you),
   or create your own account.
4. Check out. Your keys are now reserved for 15 minutes.
5. Pay with the test card `4242 4242 4242 4242`, any future expiry date and any 3-digit CVC.
   `4000 0000 0000 0002` gets declined and `4000 0000 0000 9995` has insufficient funds.
6. The order page shows your keys. Earlier orders are under **My orders** in the account menu.

## What is built

| Assignment part | How it works here |
|---|---|
| **Store** | 281 products: 78 real games and 2 DLCs in different platform and region versions, plus 15 gift cards and 6 subscriptions. Filter by platform, region, type and price, and each option shows how many results it would give. Six sort orders and pagination. The filters live in the URL, so any result page can be shared. |
| **Homepage** | Seven blocks: a banner carousel, a category grid and five product rails. The `homepage_blocks` table decides which blocks appear and in what order. Each block type has its own provider service in the backend, and the React page only picks a component for each block it receives. |
| **Search** | A search box on every page with instant suggestions, and full results in the store. It finds partial words (`witch` finds The Witcher), glued words (`hollowknight`) and typos (`cyberpnk`, `wticher`). For `eldn rng` it asks "Did you mean ELDEN RING?". A game that isn't sold here finds nothing (`mario`). |
| **Product page** | Details, screenshots and the offers of several sellers, cheapest first, with each seller's rating and stock. Links to the same game on other platforms and regions. |
| **Checkout** | Cart, checkout, payment, keys. Checkout reserves real key rows in the database for 15 minutes. A simulated card payment marks them as sold, and the order page shows them. |
| **Authentication** | Sign up and log in. Passwords are hashed with bcrypt, a login returns a signed token (JWT), and too many attempts are blocked for a while. Checkout and order history need an account, and the API checks the token on every request. |
| **Eneba styling** | Eneba's colours, the Metropolis font, and its header, product card and store layouts, rebuilt with plain CSS modules (no UI library). |

### Done in depth

The assignment says a few features done extensively beat many minimal ones. Three got the most attention:

- **Search that copes with typos.** Every word of the query must match a word of the product name. A word is
  first matched as typed. Only when no product at all has that word is it treated as glued words or a typo
  (one wrong letter, two in long words, or two swapped letters). That rule keeps results clean: `elden` never
  finds "elder". It all runs in PostgreSQL with the `pg_trgm` and `fuzzystrmatch` extensions.
- **A checkout that can't sell one key twice.** Prices always come from the database, never from the browser.
  The order and its key reservations are saved in one transaction, so a failure leaves nothing half done.
  Reserving locks the key rows, so two buyers can't get the same key. A retried checkout creates only one
  order, and a payment sent twice charges only once. Unpaid reservations expire by themselves after
  15 minutes, without a background job.
- **A server-driven homepage.** Each block type is its own service with its own query. Blocks are cached one by
  one, and a block that fails is skipped, so the rest of the page still loads. A new block type needs a provider
  class, a database row and a React component; the homepage code itself doesn't change.

Integration tests cover all three by sending real requests to the API, with a real PostgreSQL database behind it.

## Scope decisions

The assignment leaves the scope open. These are the choices and shortcuts, and the reasons for them:

- **Simulated payment.** A small built-in provider ("MockPay") accepts only Stripe's published test card numbers,
  so a real card can never be charged. A real provider would replace one class. It would also need payment
  intents and webhooks instead of a charge inside a database transaction.
- **Buyers only.** Sellers, offers and keys are demo data. There is no seller dashboard, no reviews and no wishlist.
- **No admin screens.** The homepage layout, banners and categories are database rows; changing a row changes the page.
- **Basic accounts.** Email and password only: no email verification, password reset or social login.
- **One currency, one language.** Prices are in euros and the site is in English.
- **Real game names and pictures.** The catalog uses 78 real games and 2 DLCs, with images from Steam's public image servers,
  so the store looks real. Prices, sellers and keys are made up. Names and images belong to their owners.
- **SQL instead of an ORM.** The backend uses Doctrine DBAL with plain SQL. Search and checkout rely on PostgreSQL
  features (window functions, row locks, edit distance) that are easier to read as SQL than hidden behind an ORM.
- **The cart lives in the browser**, as on most shops, so visitors can fill it without an account. The server
  re-prices it every time it is shown.

## Tech stack

| Part | Technology |
|---|---|
| Website | React 19, TypeScript, Vite, React Router, TanStack Query, CSS modules. TypeScript types for every query are generated from the GraphQL schema (GraphQL Code Generator). |
| API | PHP 8.4, Symfony 7.4, GraphQL with webonyx/graphql-php. The whole API is one schema file: [`backend/graphql/schema.graphql`](backend/graphql/schema.graphql). |
| Database | PostgreSQL 18 on Neon, with the `pg_trgm` and `fuzzystrmatch` extensions. Doctrine DBAL and Doctrine Migrations. |
| Security | bcrypt passwords, JWT login tokens (firebase/php-jwt), Symfony RateLimiter, CORS limited to the website's address |
| Tests | PHPUnit (36 unit and 39 integration tests), Vitest with Testing Library (28 tests) |
| Hosting | Vercel (website), Render with Docker (API), Neon (database), all on free plans |

## How it fits together

```mermaid
flowchart LR
    Browser["Browser<br/>React website from Vercel"] -- "POST /graphql (JSON)" --> API["Symfony API<br/>Docker on Render"]
    API -- "SQL" --> DB[("PostgreSQL<br/>Neon")]
```

The website is a static React app. All its data comes from one API endpoint, `POST /graphql`, and the API reads
and writes PostgreSQL.

- [docs/HOW-IT-WORKS.md](docs/HOW-IT-WORKS.md) explains every part in plain words: the data model, search,
  checkout, login and the tests.
- [docs/DEPLOY.md](docs/DEPLOY.md) explains how the live demo is deployed.

## Project structure

```
backend/                     Symfony API
  graphql/schema.graphql     the whole API: every query, mutation and type
  src/Catalog/               products, store filters, search
  src/Homepage/              homepage blocks and their providers
  src/Cart/ Order/ Payment/  cart pricing, checkout, simulated payment
  src/Auth/                  accounts, passwords, login tokens
  src/GraphQL/               connects the schema to the services above
  migrations/                database tables and views
  data/                      demo catalog: games, sellers, homepage content
  tests/                     PHPUnit: Unit/ and Integration/
frontend/                    React website
  src/pages/                 one file per page
  src/components/            header, search box, product cards, homepage blocks, store filters
  src/api/                   the GraphQL client and every query the site sends
  src/auth/ cart/            login state and the cart
docs/                        how it works, deployment, AI chat log
render.yaml                  Render setup for the API
neon.ts                      Neon CLI settings for database branches
```

## Run it locally

You need PHP 8.4 with the `pdo_pgsql` and `intl` extensions, Composer, Node.js 22 or newer, and a PostgreSQL
database where the `pg_trgm` and `fuzzystrmatch` extensions can be created (a free Neon database works).

**API** on http://localhost:8000:

```bash
cd backend
composer install
# Create the file backend/.env.local with your database address (git ignores this file):
#   DATABASE_URL="postgresql://USER:PASSWORD@HOST/DATABASE?sslmode=require"
php bin/console doctrine:migrations:migrate --no-interaction   # creates the tables
php bin/console app:seed                                       # loads the demo data
php -S localhost:8000 -t public
```

**Website** on http://localhost:5173 (it calls the local API by default):

```bash
cd frontend
npm install
npm run dev
```

**Tests:**

```bash
cd backend
vendor/bin/phpunit --testsuite unit           # no database needed
vendor/bin/phpunit --testsuite integration    # needs a test database, see tests/Integration/ApiTestCase.php
cd ../frontend
npm test
```

## How AI was used

The assignment encourages agentic coding, and this project was built that way, with Claude Code
(Anthropic's coding agent):

- **The decisions were mine.** The agent asked me multiple-choice questions about the stack, the scope,
  the data and the payment, and built to my answers.
- **The agent wrote the code, the tests and these docs.** It ran the tests and checked the app in a browser.
- **Accounts and secrets stayed with me.** I did the sign-ins and authorizations, and I pasted the
  production database password into Render myself.
- **Explaining the code:** [docs/HOW-IT-WORKS.md](docs/HOW-IT-WORKS.md) walks through every part, with the
  questions a reviewer might ask.
- **The full chat log** is in [docs/ai-chat-log.md](docs/ai-chat-log.md): my prompts and the agent's replies
  word for word, the agent's question cards with my answers, and one line for each tool call it made.
