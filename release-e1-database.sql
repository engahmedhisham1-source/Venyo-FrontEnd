-- Venyo Release E1 (closing reliability). Run ONCE, after the Release D5 update.
-- It only ADDS columns; it changes no existing data.
-- Safe to run on MariaDB 10.6 (uses IF NOT EXISTS).

ALTER TABLE restaurants ADD COLUMN IF NOT EXISTS ops_director_name VARCHAR(120) NULL;
ALTER TABLE restaurants ADD COLUMN IF NOT EXISTS ops_director_phone VARCHAR(40) NULL;
ALTER TABLE restaurants ADD COLUMN IF NOT EXISTS ops_director_consent TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE restaurants ADD COLUMN IF NOT EXISTS ops_director_consent_at TIMESTAMP NULL;
ALTER TABLE restaurants ADD COLUMN IF NOT EXISTS ops_director_consent_text VARCHAR(500) NULL;

ALTER TABLE reservations ADD COLUMN IF NOT EXISTS auto_completed_at TIMESTAMP NULL;
ALTER TABLE reservations ADD COLUMN IF NOT EXISTS status_corrected_at TIMESTAMP NULL;
ALTER TABLE reservations ADD COLUMN IF NOT EXISTS closing_reminder_sent_at TIMESTAMP NULL;
ALTER TABLE reservations ADD COLUMN IF NOT EXISTS next_day_reminder_sent_at TIMESTAMP NULL;

-- Mark the migration as done, so "php artisan migrate" does not try it again.
INSERT INTO migrations (migration, batch)
SELECT '2026_12_15_000001_release_e1_closing_reliability', COALESCE(MAX(batch), 0) + 1 FROM migrations
WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_12_15_000001_release_e1_closing_reliability');
