-- Orders retain their environment even if operator configuration changes.
ALTER TABLE myaac_payment_orders ADD COLUMN environment VARCHAR(16) NOT NULL DEFAULT 'test' AFTER account_id;
ALTER TABLE myaac_payment_orders DROP INDEX order_idempotency, ADD UNIQUE KEY order_idempotency(account_id,environment,idempotency_key);
ALTER TABLE myaac_payment_orders ADD COLUMN reconcile_offset INT UNSIGNED NOT NULL DEFAULT 0;
INSERT IGNORE INTO myaac_payment_schema(version,applied_at) VALUES(2,UNIX_TIMESTAMP());
