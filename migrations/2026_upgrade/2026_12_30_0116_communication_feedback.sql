CREATE TABLE IF NOT EXISTS communication_feedback (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 church_id INT NOT NULL,
 member_id INT NOT NULL,
 title VARCHAR(200) NOT NULL,
 message TEXT NOT NULL,
 status ENUM('open','resolved') NOT NULL DEFAULT 'open',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_feedback_church_status (church_id,status,updated_at),
 INDEX idx_feedback_member (member_id,church_id,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS communication_feedback_replies (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 feedback_id INT NOT NULL,
 sender_type ENUM('member','user') NOT NULL,
 sender_id INT NOT NULL,
 message TEXT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_feedback_reply (feedback_id,id),
 CONSTRAINT fk_communication_feedback_reply FOREIGN KEY (feedback_id) REFERENCES communication_feedback(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
