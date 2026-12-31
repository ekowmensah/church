CREATE TABLE IF NOT EXISTS member_extended_details (
 member_id INT NOT NULL PRIMARY KEY,
 nationality VARCHAR(150) NOT NULL DEFAULT '',
 titles_json TEXT NOT NULL,
 education_json TEXT NOT NULL,
 CONSTRAINT fk_extended_details_member FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
