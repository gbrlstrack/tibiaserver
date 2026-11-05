-- Operational recovery and quarantined financial observations. No existing
-- contract or delivery identity is changed by this additive migration.
CREATE TABLE IF NOT EXISTS myaac_payment_recovery_cursors (
 environment VARCHAR(16) NOT NULL, stream VARCHAR(16) NOT NULL,
 cursor_id BIGINT UNSIGNED NOT NULL DEFAULT 0, updated_at BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(environment,stream),
 FOREIGN KEY(environment) REFERENCES myaac_payment_campaign_environments(environment) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_recovery_queue (
 environment VARCHAR(16) NOT NULL, stream VARCHAR(16) NOT NULL, item_id BIGINT UNSIGNED NOT NULL,
 attempts INT UNSIGNED NOT NULL DEFAULT 0, next_attempt_at BIGINT UNSIGNED NOT NULL DEFAULT 0,
 lease_until BIGINT UNSIGNED NOT NULL DEFAULT 0, state VARCHAR(24) NOT NULL DEFAULT 'pending',
 last_error VARCHAR(64) NULL, created_at BIGINT UNSIGNED NOT NULL, updated_at BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(environment,stream,item_id), KEY campaign_recovery_due(environment,state,next_attempt_at,lease_until),
 FOREIGN KEY(environment) REFERENCES myaac_payment_campaign_environments(environment) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_observations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 environment VARCHAR(16) NOT NULL, provider VARCHAR(32) NOT NULL,
 external_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 order_id BIGINT UNSIGNED NULL, payment_id BIGINT UNSIGNED NULL, case_id BIGINT UNSIGNED NULL,
 reason VARCHAR(64) NOT NULL, evidence_json LONGTEXT NOT NULL,
 evidence_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 observed_at BIGINT UNSIGNED NOT NULL,
 UNIQUE KEY observation_identity(environment,evidence_hash), KEY observation_order(order_id,id),
 FOREIGN KEY(order_id) REFERENCES myaac_payment_orders(id) ON DELETE RESTRICT,
 FOREIGN KEY(payment_id) REFERENCES myaac_provider_payments(id) ON DELETE RESTRICT,
 FOREIGN KEY(case_id) REFERENCES myaac_payment_review_cases(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
INSERT IGNORE INTO myaac_payment_schema(version,applied_at) VALUES(4,UNIX_TIMESTAMP());
