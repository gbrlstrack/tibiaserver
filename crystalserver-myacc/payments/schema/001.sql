-- Explicit payments migration, independent of MyAAC database_version 36.
CREATE TABLE IF NOT EXISTS myaac_payment_orders (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 public_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 account_id INT UNSIGNED NOT NULL,
 product_id VARCHAR(32) NOT NULL, product_type VARCHAR(8) NOT NULL,
 quantity INT UNSIGNED NOT NULL, amount_cents INT UNSIGNED NOT NULL,
 currency CHAR(3) NOT NULL DEFAULT 'BRL', catalog_version INT UNSIGNED NOT NULL DEFAULT 1,
 idempotency_key VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 financial_status VARCHAR(24) NOT NULL DEFAULT 'created',
 delivery_status VARCHAR(24) NOT NULL DEFAULT 'not_ready', review_reason VARCHAR(64) NULL,
 checkout_state VARCHAR(24) NOT NULL DEFAULT 'not_started', preference_id VARCHAR(128) NULL,
 checkout_url VARCHAR(1024) NULL, checkout_started_at BIGINT UNSIGNED NULL,
 created_at BIGINT UNSIGNED NOT NULL, expires_at BIGINT UNSIGNED NOT NULL, updated_at BIGINT UNSIGNED NOT NULL,
 UNIQUE KEY order_public(public_id), UNIQUE KEY order_idempotency(account_id,idempotency_key),
 KEY order_account(account_id,id), KEY order_recovery(financial_status,updated_at),
 FOREIGN KEY(account_id) REFERENCES accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_provider_payments (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 provider VARCHAR(32) NOT NULL, environment VARCHAR(16) NOT NULL,
 external_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL, receiver_id VARCHAR(128) NOT NULL,
 amount_cents INT UNSIGNED NOT NULL, currency CHAR(3) NOT NULL, status VARCHAR(24) NOT NULL,
 provider_updated_at BIGINT UNSIGNED NOT NULL, refunded_cents INT UNSIGNED NOT NULL DEFAULT 0,
 review_reason VARCHAR(64) NULL, created_at BIGINT UNSIGNED NOT NULL, updated_at BIGINT UNSIGNED NOT NULL,
 UNIQUE KEY payment_identity(provider,environment,external_id), KEY payment_order(order_id),
 FOREIGN KEY(order_id) REFERENCES myaac_payment_orders(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_deliveries (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 order_id BIGINT UNSIGNED NOT NULL, payment_id BIGINT UNSIGNED NOT NULL,
 product_type VARCHAR(8) NOT NULL, quantity INT UNSIGNED NOT NULL,
 balance_before BIGINT UNSIGNED NOT NULL, balance_after BIGINT UNSIGNED NOT NULL,
 rule_version INT UNSIGNED NOT NULL DEFAULT 1, delivered_at BIGINT UNSIGNED NOT NULL,
 UNIQUE KEY delivery_order(order_id), UNIQUE KEY delivery_payment(payment_id),
 FOREIGN KEY(order_id) REFERENCES myaac_payment_orders(id) ON DELETE RESTRICT,
 FOREIGN KEY(payment_id) REFERENCES myaac_provider_payments(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 provider VARCHAR(32) NOT NULL DEFAULT 'mercadopago', environment VARCHAR(16) NOT NULL,
 external_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, request_id VARCHAR(128) NOT NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'pending', attempts INT UNSIGNED NOT NULL DEFAULT 0,
 next_attempt_at BIGINT UNSIGNED NOT NULL, lease_until BIGINT UNSIGNED NOT NULL DEFAULT 0,
 last_error VARCHAR(64) NULL, created_at BIGINT UNSIGNED NOT NULL, updated_at BIGINT UNSIGNED NOT NULL,
 KEY event_work(status,next_attempt_at,lease_until)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_outbox (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, account_id INT UNSIGNED NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL, event_type VARCHAR(32) NOT NULL DEFAULT 'account_updated',
 created_at BIGINT UNSIGNED NOT NULL, UNIQUE KEY outbox_order(order_id),
 FOREIGN KEY(account_id) REFERENCES accounts(id) ON DELETE RESTRICT,
 FOREIGN KEY(order_id) REFERENCES myaac_payment_orders(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_consumers (
 world_id INT UNSIGNED NOT NULL PRIMARY KEY, last_event_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 updated_at BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_schema (version INT UNSIGNED NOT NULL PRIMARY KEY, applied_at BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB;
INSERT IGNORE INTO myaac_payment_schema(version,applied_at) VALUES(1,UNIX_TIMESTAMP());
