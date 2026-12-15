<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Initial schema of the marketplace.
 *
 * Data model in one sentence: a PRODUCT (e.g. "ELDEN RING (PC) Steam Key GLOBAL")
 * is sold by several SELLERS through OFFERS (each offer has its own price), and
 * every offer owns a pool of digital PRODUCT_KEYS. A buyer's ORDER contains
 * ORDER_ITEMS, and each order item gets keys reserved from the chosen offer.
 */
final class Version20261214000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Initial marketplace schema: catalog, sellers, offers, keys, users, orders, payments, homepage content';
    }

    public function up(Schema $schema): void
    {
        // Trigram matching powers typo-tolerant search ("cyberpnk" -> "Cyberpunk 2077").
        $this->addSql('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        // ---------- Lookup tables (labels live in the DB, not in the frontend) ----------
        $this->addSql(<<<'SQL'
            CREATE TABLE platforms (
                code        VARCHAR(20) PRIMARY KEY,          -- 'steam', 'xbox', 'psn' ...
                name        VARCHAR(60) NOT NULL,             -- 'Steam', 'Xbox Live' ...
                device      VARCHAR(40) NOT NULL,             -- 'PC', 'Xbox Series X|S' ...
                activation  TEXT NOT NULL DEFAULT '',         -- how a buyer redeems a key here
                sort_order  INT NOT NULL DEFAULT 0
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE regions (
                code        VARCHAR(20) PRIMARY KEY,          -- 'global', 'europe' ...
                name        VARCHAR(60) NOT NULL,             -- 'GLOBAL', 'EUROPE' ...
                description VARCHAR(255) NOT NULL,
                sort_order  INT NOT NULL DEFAULT 0
            )
            SQL);

        // ---------- Catalog ----------
        $this->addSql(<<<'SQL'
            CREATE TABLE products (
                id                 SERIAL PRIMARY KEY,
                slug               VARCHAR(180) NOT NULL UNIQUE,
                name               VARCHAR(160) NOT NULL,     -- 'ELDEN RING'
                title              VARCHAR(220) NOT NULL,     -- 'ELDEN RING (PC) Steam Key GLOBAL'
                family             VARCHAR(120) NOT NULL,     -- groups the versions of one game
                type               VARCHAR(20)  NOT NULL CHECK (type IN ('game', 'dlc', 'gift_card', 'subscription')),
                platform           VARCHAR(20)  NOT NULL REFERENCES platforms (code),
                region             VARCHAR(20)  NOT NULL REFERENCES regions (code),
                description        TEXT NOT NULL,
                developer          VARCHAR(160),
                publisher          VARCHAR(160),
                release_date       DATE,
                genres             TEXT[] NOT NULL DEFAULT '{}',
                cover_url          TEXT NOT NULL,             -- portrait image used on cards
                hero_url           TEXT,                      -- wide image used on banners
                screenshots        TEXT[] NOT NULL DEFAULT '{}',
                retail_price_cents INT NOT NULL CHECK (retail_price_cents > 0), -- official price, for "-xx%"
                search_text        TEXT NOT NULL,             -- normalized name + aliases, see TextNormalizer
                sold_count         INT NOT NULL DEFAULT 0,    -- popularity; grows with every purchase
                metacritic         SMALLINT,
                created_at         TIMESTAMPTZ NOT NULL DEFAULT now()
            )
            SQL);
        $this->addSql('CREATE INDEX products_search_trgm_idx ON products USING GIN (search_text gin_trgm_ops)');
        $this->addSql('CREATE INDEX products_family_idx ON products (family)');
        $this->addSql('CREATE INDEX products_filters_idx ON products (type, platform, region)');

        $this->addSql(<<<'SQL'
            CREATE TABLE sellers (
                id            SERIAL PRIMARY KEY,
                name          VARCHAR(80) NOT NULL UNIQUE,
                rating        NUMERIC(4, 2) NOT NULL CHECK (rating BETWEEN 0 AND 10),
                reviews_count INT NOT NULL DEFAULT 0,
                verified      BOOLEAN NOT NULL DEFAULT FALSE,
                created_at    TIMESTAMPTZ NOT NULL DEFAULT now()
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE offers (
                id          SERIAL PRIMARY KEY,
                product_id  INT NOT NULL REFERENCES products (id) ON DELETE CASCADE,
                seller_id   INT NOT NULL REFERENCES sellers (id),
                price_cents INT NOT NULL CHECK (price_cents > 0),
                currency    CHAR(3) NOT NULL DEFAULT 'EUR',
                created_at  TIMESTAMPTZ NOT NULL DEFAULT now(),
                UNIQUE (product_id, seller_id)
            )
            SQL);

        // ---------- Users & orders ----------
        $this->addSql(<<<'SQL'
            CREATE TABLE users (
                id            BIGSERIAL PRIMARY KEY,
                email         VARCHAR(180) NOT NULL UNIQUE,   -- always stored lowercase
                password_hash VARCHAR(255) NOT NULL,          -- bcrypt via password_hash()
                display_name  VARCHAR(60) NOT NULL,
                created_at    TIMESTAMPTZ NOT NULL DEFAULT now()
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE orders (
                id              UUID PRIMARY KEY DEFAULT gen_random_uuid(), -- not guessable in URLs
                user_id         BIGINT NOT NULL REFERENCES users (id),
                status          VARCHAR(20) NOT NULL CHECK (status IN ('pending_payment', 'paid', 'cancelled')),
                total_cents     INT NOT NULL CHECK (total_cents > 0),
                currency        CHAR(3) NOT NULL DEFAULT 'EUR',
                idempotency_key VARCHAR(64) NOT NULL,
                expires_at      TIMESTAMPTZ NOT NULL,          -- reservation deadline for unpaid orders
                paid_at         TIMESTAMPTZ,
                created_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
                UNIQUE (user_id, idempotency_key)               -- a double-click can't create two orders
            )
            SQL);
        $this->addSql('CREATE INDEX orders_user_idx ON orders (user_id, created_at DESC)');

        $this->addSql(<<<'SQL'
            CREATE TABLE order_items (
                id               BIGSERIAL PRIMARY KEY,
                order_id         UUID NOT NULL REFERENCES orders (id) ON DELETE CASCADE,
                offer_id         INT NOT NULL REFERENCES offers (id),
                product_id       INT NOT NULL REFERENCES products (id),
                product_title    VARCHAR(220) NOT NULL,         -- snapshot at purchase time
                seller_name      VARCHAR(80) NOT NULL,          -- snapshot at purchase time
                unit_price_cents INT NOT NULL CHECK (unit_price_cents > 0),
                quantity         INT NOT NULL CHECK (quantity BETWEEN 1 AND 10)
            )
            SQL);
        $this->addSql('CREATE INDEX order_items_order_idx ON order_items (order_id)');

        // Every row is one sellable digital key. Status flow:
        // available -> reserved (checkout, with a deadline) -> sold (payment succeeded).
        // A reservation whose deadline passed counts as available again, so abandoned
        // checkouts release stock automatically without any background job.
        $this->addSql(<<<'SQL'
            CREATE TABLE product_keys (
                id             BIGSERIAL PRIMARY KEY,
                offer_id       INT NOT NULL REFERENCES offers (id) ON DELETE CASCADE,
                code           VARCHAR(64) NOT NULL,
                status         VARCHAR(12) NOT NULL DEFAULT 'available' CHECK (status IN ('available', 'reserved', 'sold')),
                reserved_until TIMESTAMPTZ,
                order_item_id  BIGINT REFERENCES order_items (id),
                created_at     TIMESTAMPTZ NOT NULL DEFAULT now()
            )
            SQL);
        $this->addSql('CREATE INDEX product_keys_offer_status_idx ON product_keys (offer_id, status)');
        $this->addSql('CREATE INDEX product_keys_order_item_idx ON product_keys (order_item_id)');

        $this->addSql(<<<'SQL'
            CREATE TABLE payments (
                id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                order_id        UUID NOT NULL REFERENCES orders (id) ON DELETE CASCADE,
                provider        VARCHAR(20) NOT NULL DEFAULT 'mockpay',
                status          VARCHAR(12) NOT NULL CHECK (status IN ('succeeded', 'failed')),
                amount_cents    INT NOT NULL,
                card_brand      VARCHAR(20),
                card_last4      CHAR(4),                        -- never the full card number
                failure_code    VARCHAR(40),
                failure_message VARCHAR(255),
                created_at      TIMESTAMPTZ NOT NULL DEFAULT now()
            )
            SQL);
        $this->addSql('CREATE INDEX payments_order_idx ON payments (order_id)');

        // ---------- Homepage content (each block type has its own data source) ----------
        $this->addSql(<<<'SQL'
            CREATE TABLE homepage_blocks (
                id        SERIAL PRIMARY KEY,
                position  INT NOT NULL,                  -- display order
                type      VARCHAR(40) NOT NULL,          -- which provider service builds it
                title     VARCHAR(120),
                config    JSONB NOT NULL DEFAULT '{}',   -- provider options, e.g. {"limit": 12}
                is_active BOOLEAN NOT NULL DEFAULT TRUE
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE banners (
                id         SERIAL PRIMARY KEY,
                title      VARCHAR(120) NOT NULL,
                subtitle   VARCHAR(200),
                image_url  TEXT NOT NULL,
                cta_label  VARCHAR(40) NOT NULL,
                link_url   VARCHAR(255) NOT NULL,
                position   INT NOT NULL DEFAULT 0,
                starts_at  TIMESTAMPTZ,
                ends_at    TIMESTAMPTZ,
                is_active  BOOLEAN NOT NULL DEFAULT TRUE
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE categories (
                id       SERIAL PRIMARY KEY,
                name     VARCHAR(60) NOT NULL,
                icon     VARCHAR(30) NOT NULL,           -- icon key the frontend knows how to draw
                link_url VARCHAR(255) NOT NULL,
                position INT NOT NULL DEFAULT 0
            )
            SQL);

        // ---------- Read models (views) ----------
        // Stock = keys that are free right now (available, or reserved with an expired deadline).
        $this->addSql(<<<'SQL'
            CREATE VIEW offer_stock AS
            SELECT o.id AS offer_id,
                   COUNT(k.id) FILTER (
                       WHERE k.status = 'available'
                          OR (k.status = 'reserved' AND k.reserved_until < now())
                   )::INT AS stock
            FROM offers o
            LEFT JOIN product_keys k ON k.offer_id = o.id
            GROUP BY o.id
            SQL);

        // One row per product with its cheapest in-stock offer, used by the store and search.
        $this->addSql(<<<'SQL'
            CREATE VIEW product_listing AS
            SELECT p.*,
                   best.min_price_cents,
                   COALESCE(best.offer_count, 0)::INT AS offer_count,
                   CASE WHEN best.min_price_cents IS NULL OR best.min_price_cents >= p.retail_price_cents THEN 0
                        ELSE ROUND(100.0 * (p.retail_price_cents - best.min_price_cents) / p.retail_price_cents)::INT
                   END AS discount_percent
            FROM products p
            LEFT JOIN LATERAL (
                SELECT MIN(o.price_cents) AS min_price_cents, COUNT(*) AS offer_count
                FROM offers o
                JOIN offer_stock s ON s.offer_id = o.id
                WHERE o.product_id = p.id AND s.stock > 0
            ) best ON TRUE
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP VIEW IF EXISTS product_listing');
        $this->addSql('DROP VIEW IF EXISTS offer_stock');
        foreach (['categories', 'banners', 'homepage_blocks', 'payments', 'product_keys', 'order_items', 'orders', 'users', 'offers', 'sellers', 'products', 'regions', 'platforms'] as $table) {
            $this->addSql("DROP TABLE IF EXISTS {$table}");
        }
    }
}
