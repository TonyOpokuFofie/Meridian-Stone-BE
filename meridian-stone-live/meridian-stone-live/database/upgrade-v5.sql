-- v5: security hardening — token revocation, rate limiting, repair offers table
USE meridian;

-- Token revocation: bumping invalidates every issued token for that user.
ALTER TABLE admins ADD COLUMN token_version INT NOT NULL DEFAULT 0;

-- Server-side rate limiting (works without Redis; survives restarts).
CREATE TABLE IF NOT EXISTS rate_limits (
  bucket       VARCHAR(64) NOT NULL,
  ip           VARCHAR(45) NOT NULL,
  hits         INT NOT NULL DEFAULT 1,
  window_start DATETIME NOT NULL,
  PRIMARY KEY (bucket, ip),
  INDEX idx_window (window_start)
);

-- Complete the offers table if it was created from the truncated setup.sql.
CREATE TABLE IF NOT EXISTS offers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  property_id INT NULL,
  property_title VARCHAR(150),
  name VARCHAR(100),
  email VARCHAR(150),
  phone VARCHAR(40),
  amount DECIMAL(14,2),
  message TEXT,
  status VARCHAR(20) DEFAULT 'new',
  counter_amount DECIMAL(14,2) NULL,
  admin_note TEXT,
  decided_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_status (status)
);

-- Useful indexes for the polled lists.
CREATE INDEX IF NOT EXISTS idx_submissions_status ON submissions(status);
CREATE INDEX IF NOT EXISTS idx_viewings_status    ON viewings(status);
CREATE INDEX IF NOT EXISTS idx_enquiries_status   ON enquiries(status);
CREATE INDEX IF NOT EXISTS idx_activity_created   ON activity_log(created_at);