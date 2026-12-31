CREATE TABLE IF NOT EXISTS payment_analysis_changes (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 analysis_id INT NOT NULL,
 changed_by INT NOT NULL,
 action ENUM('update','delete') NOT NULL,
 previous_data LONGTEXT NOT NULL,
 updated_data LONGTEXT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_analysis_changes (analysis_id,id),
 INDEX idx_analysis_changes_actor (changed_by,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
