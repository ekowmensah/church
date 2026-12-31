CREATE TABLE IF NOT EXISTS health_encounter_details (
 health_record_id INT NOT NULL PRIMARY KEY,
 reason_for_visit TEXT NOT NULL,
 symptom_history TEXT NOT NULL,
 examination TEXT NOT NULL,
 assessment TEXT NOT NULL,
 actions_taken TEXT NOT NULL,
 care_plan TEXT NOT NULL,
 CONSTRAINT fk_encounter_details_record FOREIGN KEY (health_record_id) REFERENCES health_records(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS health_bp_readings (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 health_record_id INT NOT NULL,
 reading_sequence SMALLINT UNSIGNED NOT NULL,
 systolic SMALLINT UNSIGNED NOT NULL,
 diastolic SMALLINT UNSIGNED NOT NULL,
 observed_at DATETIME NOT NULL,
 arm VARCHAR(20) NOT NULL DEFAULT '',
 position VARCHAR(20) NOT NULL DEFAULT '',
 method VARCHAR(30) NOT NULL DEFAULT '',
 cuff_size VARCHAR(30) NOT NULL DEFAULT '',
 unusual_confirmed TINYINT(1) NOT NULL DEFAULT 0,
 UNIQUE KEY uq_health_bp_reading (health_record_id, reading_sequence),
 CONSTRAINT fk_health_bp_record FOREIGN KEY (health_record_id) REFERENCES health_records(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
