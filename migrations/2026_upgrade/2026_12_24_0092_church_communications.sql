CREATE TABLE IF NOT EXISTS church_communications (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 church_id INT NOT NULL,
 kind ENUM('announcement','notice') NOT NULL,
 title VARCHAR(200) NOT NULL,
 body TEXT NOT NULL,
 urgent TINYINT(1) NOT NULL DEFAULT 0,
 starts_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 expires_at DATETIME NULL,
 archived TINYINT(1) NOT NULL DEFAULT 0,
 attachment_name VARCHAR(255) NULL,
 attachment_type VARCHAR(100) NULL,
 attachment_data MEDIUMBLOB NULL,
 created_by INT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_communication_visible (church_id, kind, archived, starts_at, expires_at),
 CONSTRAINT fk_communication_church FOREIGN KEY (church_id) REFERENCES churches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
