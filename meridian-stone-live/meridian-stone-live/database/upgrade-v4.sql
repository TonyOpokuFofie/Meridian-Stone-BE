-- Run ONCE after upgrade-v3.sql (or after a fresh setup.sql you do NOT need this file).
USE meridian;

-- v4: staff roles and offers
ALTER TABLE admins ADD COLUMN name VARCHAR(100) NULL, ADD COLUMN role VARCHAR(20) DEFAULT 'agent', ADD COLUMN active TINYINT(1) DEFAULT 1;
UPDATE admins SET role='super_admin', name='Administrator' WHERE email='admin@meridianandstone.com';
CREATE TABLE IF NOT EXISTS offers(id INT AUTO_INCREMENT PRIMARY KEY, property_id INT NULL, property_title VARCHAR(150), name VARCHAR(100), email VARCHAR(150), phone VARCHAR(40), amount DECIMAL(14,2), message TEXT, status VARCHAR(20) DEFAULT 'new', counter_amount DECIMAL(14,2) NULL, admin_note TEXT, decided_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_status (status), CONSTRAINT fk_offer_property FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE SET NULL);
