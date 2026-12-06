-- Venyo Release C (weekly payouts). Run ONCE, after the Release B update.
-- It only ADDS a table and columns; it changes no existing money value.
-- Safe to run on MariaDB 10.6 (uses IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS payout_batches (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  cutoff_at DATETIME NOT NULL,
  send_at DATETIME NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'frozen',
  paused TINYINT(1) NOT NULL DEFAULT 0,
  total DECIMAL(12,2) NOT NULL DEFAULT 0,
  restaurants_count INT UNSIGNED NOT NULL DEFAULT 0,
  sent_at DATETIME NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  UNIQUE KEY payout_batches_cutoff_at_unique (cutoff_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE payouts ADD COLUMN IF NOT EXISTS payout_batch_id BIGINT UNSIGNED NULL AFTER id;
ALTER TABLE payouts ADD COLUMN IF NOT EXISTS orders_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER amount;
ALTER TABLE payouts ADD INDEX IF NOT EXISTS payouts_payout_batch_id_index (payout_batch_id);
ALTER TABLE payouts MODIFY order_id BIGINT UNSIGNED NULL;
ALTER TABLE payouts MODIFY status ENUM('pending','processing','success','failed','skipped','scheduled') NOT NULL DEFAULT 'pending';

ALTER TABLE orders ADD COLUMN IF NOT EXISTS payout_id BIGINT UNSIGNED NULL;
ALTER TABLE orders ADD INDEX IF NOT EXISTS orders_payout_id_index (payout_id);

-- Mark the migration as done, so "php artisan migrate" does not try it again.
INSERT INTO migrations (migration, batch)
SELECT '2026_12_07_000001_release_c_weekly_payouts', COALESCE(MAX(batch), 0) + 1 FROM migrations
WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_12_07_000001_release_c_weekly_payouts');
