-- Run ONCE if you already ran the earlier setup.sql and want to keep your data.
USE meridian;

-- v3: admin accounts (password reset), favourites, live chat, submission photos
CREATE TABLE IF NOT EXISTS admins(id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(150) UNIQUE, password_hash VARCHAR(255), reset_hash VARCHAR(64) NULL, reset_expires DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
-- Demo login (static for now): admin@meridianandstone.com / meridian2026. Change it from the portal's Account page.
INSERT IGNORE INTO admins (email,password_hash) VALUES ('admin@meridianandstone.com','$2y$10$lRSg7vSdGe7WQyIldYdPXekEYppqM1/tDP1BugLNxBUbZrUaZp1mS');
CREATE TABLE IF NOT EXISTS favorites(id INT AUTO_INCREMENT PRIMARY KEY, visitor_id VARCHAR(64), property_ref VARCHAR(40), property_title VARCHAR(150), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_fav (visitor_id, property_ref));
CREATE TABLE IF NOT EXISTS chat_threads(id INT AUTO_INCREMENT PRIMARY KEY, token CHAR(32) UNIQUE, name VARCHAR(100), email VARCHAR(150), property_ref VARCHAR(40), property_title VARCHAR(150), admin_unread INT DEFAULT 0, visitor_seen_at DATETIME NULL, last_message_at DATETIME DEFAULT CURRENT_TIMESTAMP, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS chat_messages(id INT AUTO_INCREMENT PRIMARY KEY, thread_id INT, sender VARCHAR(10), body TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_thread (thread_id), FOREIGN KEY (thread_id) REFERENCES chat_threads(id) ON DELETE CASCADE);
ALTER TABLE submissions ADD COLUMN images MEDIUMTEXT NULL;
