-- Campaign schema v3. Existing orders have no snapshot and retain legacy rules.
-- All new tables use RESTRICT; original delivery/outbox unique keys stay intact.
CREATE TABLE IF NOT EXISTS myaac_payment_launches (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 public_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 name VARCHAR(120) NOT NULL, environment VARCHAR(16) NOT NULL,
 opened_at BIGINT UNSIGNED NULL,
 reset_status VARCHAR(24) NOT NULL DEFAULT 'not_started',
 reset_completed_at BIGINT UNSIGNED NULL, revision INT UNSIGNED NOT NULL DEFAULT 1,
 created_at BIGINT UNSIGNED NOT NULL, updated_at BIGINT UNSIGNED NOT NULL,
 UNIQUE KEY launch_identity(environment,public_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_reset_steps (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, launch_id BIGINT UNSIGNED NOT NULL,
 step_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state VARCHAR(24) NOT NULL DEFAULT 'pending', manifest_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_id INT UNSIGNED NOT NULL, reason VARCHAR(1000) NOT NULL,
 started_at BIGINT UNSIGNED NULL, completed_at BIGINT UNSIGNED NULL,
 result_json LONGTEXT NULL, created_at BIGINT UNSIGNED NOT NULL, updated_at BIGINT UNSIGNED NOT NULL,
 UNIQUE KEY reset_step_identity(launch_id,step_key),
 FOREIGN KEY(launch_id) REFERENCES myaac_payment_launches(id) ON DELETE RESTRICT,
 FOREIGN KEY(actor_id) REFERENCES accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_campaign_environments (
 environment VARCHAR(16) PRIMARY KEY,
 phase VARCHAR(24) NOT NULL DEFAULT 'beta', revision INT UNSIGNED NOT NULL DEFAULT 1,
 launch_id BIGINT UNSIGNED NULL,
 sales_enabled TINYINT UNSIGNED NOT NULL DEFAULT 1,
 deliveries_enabled TINYINT UNSIGNED NOT NULL DEFAULT 1,
 updated_at BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY(launch_id) REFERENCES myaac_payment_launches(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
INSERT IGNORE INTO myaac_payment_campaign_environments(environment,updated_at) VALUES('test',UNIX_TIMESTAMP()),('production',UNIX_TIMESTAMP());
CREATE TABLE IF NOT EXISTS myaac_payment_campaigns (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 public_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 name VARCHAR(120) NOT NULL, environment VARCHAR(16) NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'draft', current_revision INT UNSIGNED NOT NULL DEFAULT 1,
 closed_at BIGINT UNSIGNED NULL,
 created_by INT UNSIGNED NOT NULL, created_at BIGINT UNSIGNED NOT NULL, updated_at BIGINT UNSIGNED NOT NULL,
 UNIQUE KEY campaign_identity(environment,public_id), KEY campaign_environment(environment,state),
 FOREIGN KEY(environment) REFERENCES myaac_payment_campaign_environments(environment) ON DELETE RESTRICT,
 FOREIGN KEY(created_by) REFERENCES accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_campaign_revisions (
 campaign_id BIGINT UNSIGNED NOT NULL, revision INT UNSIGNED NOT NULL,
 starts_at BIGINT UNSIGNED NOT NULL, ends_at BIGINT UNSIGNED NULL,
 timezone VARCHAR(64) NOT NULL, multiplier INT UNSIGNED NOT NULL DEFAULT 100,
 restitution_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0, launch_id BIGINT UNSIGNED NULL,
 approval_seconds INT UNSIGNED NOT NULL DEFAULT 86400,
 created_by INT UNSIGNED NOT NULL, reason VARCHAR(1000) NOT NULL, created_at BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(campaign_id,revision),
 FOREIGN KEY(campaign_id) REFERENCES myaac_payment_campaigns(id) ON DELETE RESTRICT,
 FOREIGN KEY(launch_id) REFERENCES myaac_payment_launches(id) ON DELETE RESTRICT,
 FOREIGN KEY(created_by) REFERENCES accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_campaign_products (
 campaign_id BIGINT UNSIGNED NOT NULL, revision INT UNSIGNED NOT NULL,
 product_id VARCHAR(32) NOT NULL, PRIMARY KEY(campaign_id,revision,product_id),
 FOREIGN KEY(campaign_id,revision) REFERENCES myaac_payment_campaign_revisions(campaign_id,revision) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_campaign_order_snapshots (
 order_id BIGINT UNSIGNED PRIMARY KEY,
 campaign_id BIGINT UNSIGNED NULL, campaign_revision INT UNSIGNED NULL,
 campaign_name VARCHAR(120) NULL, offer_revision VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 original_quantity INT UNSIGNED NOT NULL, multiplier INT UNSIGNED NOT NULL DEFAULT 100,
 bonus_quantity INT UNSIGNED NOT NULL DEFAULT 0, total_quantity INT UNSIGNED NOT NULL,
 restitution_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0, launch_id BIGINT UNSIGNED NULL,
 approval_seconds INT UNSIGNED NOT NULL DEFAULT 86400, approval_deadline BIGINT UNSIGNED NOT NULL,
 policy_version INT UNSIGNED NOT NULL DEFAULT 1, created_at BIGINT UNSIGNED NOT NULL,
 FOREIGN KEY(order_id) REFERENCES myaac_payment_orders(id) ON DELETE RESTRICT,
 FOREIGN KEY(campaign_id,campaign_revision) REFERENCES myaac_payment_campaign_revisions(campaign_id,revision) ON DELETE RESTRICT,
 FOREIGN KEY(launch_id) REFERENCES myaac_payment_launches(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_rights (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 order_id BIGINT UNSIGNED NOT NULL, payment_id BIGINT UNSIGNED NOT NULL,
 account_id INT UNSIGNED NOT NULL, launch_id BIGINT UNSIGNED NOT NULL,
 product_type VARCHAR(8) NOT NULL, quantity INT UNSIGNED NOT NULL,
 state VARCHAR(24) NOT NULL DEFAULT 'pending', review_reason VARCHAR(64) NULL,
 provider_approved_at BIGINT UNSIGNED NULL, financial_version BIGINT UNSIGNED NOT NULL,
 created_at BIGINT UNSIGNED NOT NULL, updated_at BIGINT UNSIGNED NOT NULL,
 UNIQUE KEY right_identity(order_id,launch_id), KEY right_pending(launch_id,state,id),
 FOREIGN KEY(order_id) REFERENCES myaac_payment_orders(id) ON DELETE RESTRICT,
 FOREIGN KEY(payment_id) REFERENCES myaac_provider_payments(id) ON DELETE RESTRICT,
 FOREIGN KEY(account_id) REFERENCES accounts(id) ON DELETE RESTRICT,
 FOREIGN KEY(launch_id) REFERENCES myaac_payment_launches(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_restitutions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, right_id BIGINT UNSIGNED NOT NULL,
 account_id INT UNSIGNED NOT NULL, product_type VARCHAR(8) NOT NULL, quantity INT UNSIGNED NOT NULL,
 balance_before BIGINT UNSIGNED NOT NULL, balance_after BIGINT UNSIGNED NOT NULL,
 premium_before_json LONGTEXT NULL, premium_after_json LONGTEXT NULL,
 benefit_starts_at BIGINT UNSIGNED NULL, benefit_expires_at BIGINT UNSIGNED NULL,
 actor_type VARCHAR(16) NOT NULL, actor_id INT UNSIGNED NULL, delivered_at BIGINT UNSIGNED NOT NULL,
 UNIQUE KEY restitution_identity(right_id),
 FOREIGN KEY(right_id) REFERENCES myaac_payment_rights(id) ON DELETE RESTRICT,
 FOREIGN KEY(account_id) REFERENCES accounts(id) ON DELETE RESTRICT,
 FOREIGN KEY(actor_id) REFERENCES accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_restitution_outbox (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, restitution_id BIGINT UNSIGNED NOT NULL,
 account_id INT UNSIGNED NOT NULL, event_type VARCHAR(32) NOT NULL DEFAULT 'account_updated',
 created_at BIGINT UNSIGNED NOT NULL, UNIQUE KEY campaign_outbox_identity(restitution_id),
 FOREIGN KEY(restitution_id) REFERENCES myaac_payment_restitutions(id) ON DELETE RESTRICT,
 FOREIGN KEY(account_id) REFERENCES accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_restitution_consumers (
 world_id INT UNSIGNED PRIMARY KEY, last_event_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 updated_at BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_review_cases (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, environment VARCHAR(16) NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL, payment_id BIGINT UNSIGNED NULL, right_id BIGINT UNSIGNED NULL,
 reason VARCHAR(64) NOT NULL, state VARCHAR(24) NOT NULL DEFAULT 'open',
 evidence_json LONGTEXT NOT NULL, resolution VARCHAR(64) NULL, resolved_by INT UNSIGNED NULL,
 resolved_at BIGINT UNSIGNED NULL, created_at BIGINT UNSIGNED NOT NULL, updated_at BIGINT UNSIGNED NOT NULL,
 case_key VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 UNIQUE KEY case_identity(environment,case_key), UNIQUE KEY case_payment_reason(payment_id,reason), KEY campaign_case_work(environment,state,id),
 FOREIGN KEY(order_id) REFERENCES myaac_payment_orders(id) ON DELETE RESTRICT,
 FOREIGN KEY(payment_id) REFERENCES myaac_provider_payments(id) ON DELETE RESTRICT,
 FOREIGN KEY(right_id) REFERENCES myaac_payment_rights(id) ON DELETE RESTRICT,
 FOREIGN KEY(resolved_by) REFERENCES accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_actions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, environment VARCHAR(16) NOT NULL,
 action_key VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_id INT UNSIGNED NOT NULL, action VARCHAR(48) NOT NULL,
 request_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 result_json LONGTEXT NOT NULL, created_at BIGINT UNSIGNED NOT NULL,
 UNIQUE KEY campaign_action_identity(environment,action_key),
 FOREIGN KEY(actor_id) REFERENCES accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, environment VARCHAR(16) NOT NULL,
 event_type VARCHAR(64) NOT NULL, actor_type VARCHAR(16) NOT NULL,
 actor_id INT UNSIGNED NULL, campaign_id BIGINT UNSIGNED NULL,
 order_id BIGINT UNSIGNED NULL, payment_id BIGINT UNSIGNED NULL,
 right_id BIGINT UNSIGNED NULL, case_id BIGINT UNSIGNED NULL,
 correlation_id VARCHAR(128) NOT NULL, reason VARCHAR(1000) NOT NULL,
 before_json LONGTEXT NULL, after_json LONGTEXT NULL, created_at BIGINT UNSIGNED NOT NULL,
 KEY campaign_audit_order(order_id,id), KEY campaign_audit_campaign(campaign_id,id),
 FOREIGN KEY(campaign_id) REFERENCES myaac_payment_campaigns(id) ON DELETE RESTRICT,
 FOREIGN KEY(order_id) REFERENCES myaac_payment_orders(id) ON DELETE RESTRICT,
 FOREIGN KEY(payment_id) REFERENCES myaac_provider_payments(id) ON DELETE RESTRICT,
 FOREIGN KEY(right_id) REFERENCES myaac_payment_rights(id) ON DELETE RESTRICT,
 FOREIGN KEY(case_id) REFERENCES myaac_payment_review_cases(id) ON DELETE RESTRICT,
 FOREIGN KEY(actor_id) REFERENCES accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_attempts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, environment VARCHAR(16) NOT NULL,
 correlation_id VARCHAR(128) NOT NULL, origin VARCHAR(32) NOT NULL,
 order_public_id CHAR(32) NULL, external_id VARCHAR(128) NULL,
 result VARCHAR(32) NOT NULL, error_code VARCHAR(64) NULL,
 duration_ms INT UNSIGNED NOT NULL DEFAULT 0, created_at BIGINT UNSIGNED NOT NULL,
 KEY campaign_attempt_correlation(correlation_id,id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_compensations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, case_id BIGINT UNSIGNED NOT NULL,
 account_id INT UNSIGNED NOT NULL, product_type VARCHAR(8) NOT NULL, quantity INT UNSIGNED NOT NULL,
 balance_before BIGINT UNSIGNED NOT NULL, balance_after BIGINT UNSIGNED NOT NULL,
 premium_before_json LONGTEXT NULL, premium_after_json LONGTEXT NULL,
 benefit_starts_at BIGINT UNSIGNED NULL, benefit_expires_at BIGINT UNSIGNED NULL,
 actor_id INT UNSIGNED NOT NULL, reason VARCHAR(1000) NOT NULL, evidence_json LONGTEXT NOT NULL,
 created_at BIGINT UNSIGNED NOT NULL, UNIQUE KEY compensation_identity(case_id),
 FOREIGN KEY(case_id) REFERENCES myaac_payment_review_cases(id) ON DELETE RESTRICT,
 FOREIGN KEY(account_id) REFERENCES accounts(id) ON DELETE RESTRICT,
 FOREIGN KEY(actor_id) REFERENCES accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_compensation_outbox (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, compensation_id BIGINT UNSIGNED NOT NULL,
 account_id INT UNSIGNED NOT NULL, event_type VARCHAR(32) NOT NULL DEFAULT 'account_updated',
 created_at BIGINT UNSIGNED NOT NULL, UNIQUE KEY compensation_outbox_identity(compensation_id),
 FOREIGN KEY(compensation_id) REFERENCES myaac_payment_compensations(id) ON DELETE RESTRICT,
 FOREIGN KEY(account_id) REFERENCES accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS myaac_payment_compensation_consumers (
 world_id INT UNSIGNED PRIMARY KEY, last_event_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 updated_at BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB;
INSERT IGNORE INTO myaac_payment_schema(version,applied_at) VALUES(3,UNIX_TIMESTAMP());
