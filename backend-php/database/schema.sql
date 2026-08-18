SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE users (
  id CHAR(26) CHARACTER SET ascii PRIMARY KEY,
  email VARCHAR(254) NOT NULL,
  display_name VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  email_verified_at DATETIME(6) NULL,
  locale VARCHAR(10) NOT NULL DEFAULT 'de-DE',
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  deleted_at DATETIME(6) NULL,
  UNIQUE KEY users_email_uq (email)
) ENGINE=InnoDB;

CREATE TABLE user_sessions (
  id CHAR(64) CHARACTER SET ascii PRIMARY KEY,
  user_id CHAR(26) CHARACTER SET ascii NOT NULL,
  csrf_token_hash CHAR(64) CHARACTER SET ascii NOT NULL,
  ip_hash CHAR(64) CHARACTER SET ascii NULL,
  user_agent_hash CHAR(64) CHARACTER SET ascii NULL,
  expires_at DATETIME(6) NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  last_seen_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT sessions_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  KEY sessions_user_exp_idx (user_id, expires_at),
  KEY sessions_exp_idx (expires_at)
) ENGINE=InnoDB;

CREATE TABLE payment_handles (
  id CHAR(26) CHARACTER SET ascii PRIMARY KEY,
  user_id CHAR(26) CHARACTER SET ascii NOT NULL,
  provider ENUM('paypal','wero') NOT NULL,
  handle_ciphertext TEXT NOT NULL,
  handle_nonce VARBINARY(24) NOT NULL,
  masked_handle VARCHAR(120) NOT NULL,
  verified_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  CONSTRAINT payment_handles_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  UNIQUE KEY payment_handles_user_provider_uq (user_id, provider)
) ENGINE=InnoDB;

CREATE TABLE groups (
  id CHAR(26) CHARACTER SET ascii PRIMARY KEY,
  owner_user_id CHAR(26) CHARACTER SET ascii NOT NULL,
  name VARCHAR(120) NOT NULL,
  currency CHAR(3) CHARACTER SET ascii NOT NULL DEFAULT 'EUR',
  ledger_version BIGINT UNSIGNED NOT NULL DEFAULT 0,
  archived_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  CONSTRAINT groups_owner_fk FOREIGN KEY (owner_user_id) REFERENCES users(id),
  KEY groups_owner_idx (owner_user_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE group_members (
  id CHAR(26) CHARACTER SET ascii PRIMARY KEY,
  group_id CHAR(26) CHARACTER SET ascii NOT NULL,
  user_id CHAR(26) CHARACTER SET ascii NULL,
  display_name VARCHAR(120) NOT NULL,
  role ENUM('owner','admin','member') NOT NULL DEFAULT 'member',
  status ENUM('invited','active','left') NOT NULL DEFAULT 'invited',
  joined_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT group_members_group_fk FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE,
  CONSTRAINT group_members_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  UNIQUE KEY group_members_group_user_uq (group_id, user_id),
  KEY group_members_group_status_idx (group_id, status, id)
) ENGINE=InnoDB;

CREATE TABLE subgroups (
  id CHAR(26) CHARACTER SET ascii PRIMARY KEY,
  group_id CHAR(26) CHARACTER SET ascii NOT NULL,
  name VARCHAR(120) NOT NULL,
  kind ENUM('family','custom') NOT NULL DEFAULT 'family',
  created_by_member_id CHAR(26) CHARACTER SET ascii NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT subgroups_group_fk FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE,
  CONSTRAINT subgroups_creator_fk FOREIGN KEY (created_by_member_id) REFERENCES group_members(id),
  UNIQUE KEY subgroups_group_name_uq (group_id, name)
) ENGINE=InnoDB;

CREATE TABLE subgroup_members (
  subgroup_id CHAR(26) CHARACTER SET ascii NOT NULL,
  group_member_id CHAR(26) CHARACTER SET ascii NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (subgroup_id, group_member_id),
  CONSTRAINT subgroup_members_subgroup_fk FOREIGN KEY (subgroup_id) REFERENCES subgroups(id) ON DELETE CASCADE,
  CONSTRAINT subgroup_members_member_fk FOREIGN KEY (group_member_id) REFERENCES group_members(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE group_invites (
  id CHAR(26) CHARACTER SET ascii PRIMARY KEY,
  group_id CHAR(26) CHARACTER SET ascii NOT NULL,
  invited_by_member_id CHAR(26) CHARACTER SET ascii NOT NULL,
  placeholder_member_id CHAR(26) CHARACTER SET ascii NULL,
  email VARCHAR(254) NULL,
  token_hash CHAR(64) CHARACTER SET ascii NOT NULL,
  expires_at DATETIME(6) NOT NULL,
  accepted_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT invites_group_fk FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE,
  CONSTRAINT invites_inviter_fk FOREIGN KEY (invited_by_member_id) REFERENCES group_members(id),
  CONSTRAINT invites_placeholder_fk FOREIGN KEY (placeholder_member_id) REFERENCES group_members(id) ON DELETE SET NULL,
  UNIQUE KEY invites_token_uq (token_hash),
  KEY invites_group_exp_idx (group_id, expires_at)
) ENGINE=InnoDB;

CREATE TABLE transactions (
  id CHAR(26) CHARACTER SET ascii PRIMARY KEY,
  group_id CHAR(26) CHARACTER SET ascii NOT NULL,
  created_by_member_id CHAR(26) CHARACTER SET ascii NOT NULL,
  payer_member_id CHAR(26) CHARACTER SET ascii NULL,
  type ENUM('expense','income') NOT NULL,
  description VARCHAR(180) NOT NULL,
  amount_minor BIGINT UNSIGNED NOT NULL,
  currency CHAR(3) CHARACTER SET ascii NOT NULL,
  occurred_on DATE NOT NULL,
  allocation_method ENUM('equal','weight','exact') NOT NULL,
  note TEXT NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  voided_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
  CONSTRAINT transactions_group_fk FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE,
  CONSTRAINT transactions_creator_fk FOREIGN KEY (created_by_member_id) REFERENCES group_members(id),
  CONSTRAINT transactions_payer_fk FOREIGN KEY (payer_member_id) REFERENCES group_members(id),
  KEY transactions_group_feed_idx (group_id, occurred_on DESC, id DESC),
  KEY transactions_group_payer_idx (group_id, payer_member_id, voided_at),
  CHECK (amount_minor > 0)
) ENGINE=InnoDB;

CREATE TABLE transaction_targets (
  id CHAR(26) CHARACTER SET ascii PRIMARY KEY,
  transaction_id CHAR(26) CHARACTER SET ascii NOT NULL,
  target_type ENUM('member','subgroup') NOT NULL,
  target_id CHAR(26) CHARACTER SET ascii NOT NULL,
  weight INT UNSIGNED NULL,
  exact_amount_minor BIGINT UNSIGNED NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT targets_transaction_fk FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
  UNIQUE KEY targets_transaction_target_uq (transaction_id, target_type, target_id)
) ENGINE=InnoDB;

CREATE TABLE transaction_shares (
  transaction_id CHAR(26) CHARACTER SET ascii NOT NULL,
  group_member_id CHAR(26) CHARACTER SET ascii NOT NULL,
  amount_minor BIGINT UNSIGNED NOT NULL,
  source_target_id CHAR(26) CHARACTER SET ascii NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (transaction_id, group_member_id),
  CONSTRAINT shares_transaction_fk FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE,
  CONSTRAINT shares_member_fk FOREIGN KEY (group_member_id) REFERENCES group_members(id),
  CONSTRAINT shares_target_fk FOREIGN KEY (source_target_id) REFERENCES transaction_targets(id),
  KEY shares_member_idx (group_member_id, transaction_id),
  CHECK (amount_minor >= 0)
) ENGINE=InnoDB;

CREATE TABLE settlements (
  id CHAR(26) CHARACTER SET ascii PRIMARY KEY,
  group_id CHAR(26) CHARACTER SET ascii NOT NULL,
  from_member_id CHAR(26) CHARACTER SET ascii NOT NULL,
  to_member_id CHAR(26) CHARACTER SET ascii NOT NULL,
  amount_minor BIGINT UNSIGNED NOT NULL,
  currency CHAR(3) CHARACTER SET ascii NOT NULL,
  provider ENUM('manual','paypal','wero') NOT NULL DEFAULT 'manual',
  status ENUM('proposed','confirmed','cancelled') NOT NULL DEFAULT 'confirmed',
  confirmed_by_member_id CHAR(26) CHARACTER SET ascii NOT NULL,
  occurred_at DATETIME(6) NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT settlements_group_fk FOREIGN KEY (group_id) REFERENCES groups(id) ON DELETE CASCADE,
  CONSTRAINT settlements_from_fk FOREIGN KEY (from_member_id) REFERENCES group_members(id),
  CONSTRAINT settlements_to_fk FOREIGN KEY (to_member_id) REFERENCES group_members(id),
  CONSTRAINT settlements_confirmer_fk FOREIGN KEY (confirmed_by_member_id) REFERENCES group_members(id),
  KEY settlements_group_time_idx (group_id, occurred_at DESC, id DESC),
  CHECK (amount_minor > 0),
  CHECK (from_member_id <> to_member_id)
) ENGINE=InnoDB;

CREATE TABLE idempotency_keys (
  user_id CHAR(26) CHARACTER SET ascii NOT NULL,
  scope VARCHAR(80) CHARACTER SET ascii NOT NULL,
  idempotency_key VARCHAR(100) CHARACTER SET ascii NOT NULL,
  request_hash CHAR(64) CHARACTER SET ascii NOT NULL,
  response_code SMALLINT UNSIGNED NULL,
  response_body JSON NULL,
  expires_at DATETIME(6) NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (user_id, scope, idempotency_key),
  CONSTRAINT idempotency_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  KEY idempotency_exp_idx (expires_at)
) ENGINE=InnoDB;

CREATE TABLE audit_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id CHAR(26) CHARACTER SET ascii NULL,
  actor_user_id CHAR(26) CHARACTER SET ascii NULL,
  action VARCHAR(80) CHARACTER SET ascii NOT NULL,
  entity_type VARCHAR(50) CHARACTER SET ascii NOT NULL,
  entity_id CHAR(26) CHARACTER SET ascii NULL,
  metadata JSON NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  KEY audit_group_time_idx (group_id, created_at DESC, id DESC),
  KEY audit_actor_time_idx (actor_user_id, created_at DESC, id DESC)
) ENGINE=InnoDB;

CREATE TABLE outbox_events (
  id CHAR(26) CHARACTER SET ascii PRIMARY KEY,
  event_type VARCHAR(100) CHARACTER SET ascii NOT NULL,
  aggregate_type VARCHAR(50) CHARACTER SET ascii NOT NULL,
  aggregate_id CHAR(26) CHARACTER SET ascii NOT NULL,
  payload JSON NOT NULL,
  available_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  processed_at DATETIME(6) NULL,
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  KEY outbox_pending_idx (processed_at, available_at, id)
) ENGINE=InnoDB;
