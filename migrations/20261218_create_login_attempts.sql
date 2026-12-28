-- Additive migration for the database-backed ExamFlow login limiter.
-- Review and back up the target database before applying. This does not alter
-- existing application tables or records.
CREATE TABLE login_attempts (
  bucket_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  bucket_type ENUM('account','ip') NOT NULL,
  failure_count INT UNSIGNED NOT NULL DEFAULT 0,
  window_started_at DATETIME NOT NULL,
  blocked_until DATETIME NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (bucket_hash),
  INDEX idx_login_attempts_expiry (updated_at),
  INDEX idx_login_attempts_blocked (blocked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;