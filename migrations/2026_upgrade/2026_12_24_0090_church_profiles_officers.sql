CREATE TABLE IF NOT EXISTS church_profiles (
    church_id INT NOT NULL PRIMARY KEY,
    denomination VARCHAR(255) NOT NULL DEFAULT '', diocese VARCHAR(150) NOT NULL DEFAULT '',
    circuit VARCHAR(150) NOT NULL DEFAULT '', society VARCHAR(150) NOT NULL DEFAULT '',
    postal_address VARCHAR(255) NOT NULL DEFAULT '', telephone VARCHAR(255) NOT NULL DEFAULT '',
    email VARCHAR(255) NOT NULL DEFAULT '', website VARCHAR(255) NOT NULL DEFAULT '',
    portal VARCHAR(255) NOT NULL DEFAULT '', gps_address VARCHAR(255) NOT NULL DEFAULT '',
    street_address VARCHAR(255) NOT NULL DEFAULT '', online_address VARCHAR(255) NOT NULL DEFAULT '',
    CONSTRAINT fk_church_profile_church FOREIGN KEY (church_id) REFERENCES churches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS church_officers (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, church_id INT NOT NULL, member_id INT NOT NULL,
    position_title VARCHAR(150) NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_church_officer (church_id, member_id, position_title),
    CONSTRAINT fk_church_officer_church FOREIGN KEY (church_id) REFERENCES churches(id) ON DELETE CASCADE,
    CONSTRAINT fk_church_officer_member FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed only the specifically identified Freeman society; preserve existing profiles.
INSERT INTO church_profiles (church_id, denomination, diocese, circuit, society, postal_address, telephone, email, website, portal, gps_address, street_address, online_address)
SELECT id, 'The Methodist Church Ghana', 'Sekondi Diocese', 'Kwesimintsim Circuit', 'Freeman Society',
       'Post Office Box WQ 48', '+233 (0) 500247000 / +233 (0) 595860760', 'info@myfreeman.org',
       'http://myfreeman.org', 'portal.myfreeman.org', 'WS-546-1070', 'D9 Adam Seidu Ave.',
       'W667+R7J, Nketsiakuma Alley 3, Takoradi, Ghana'
FROM churches WHERE church_code = 'FMC' AND name = 'Freeman Methodist Church'
  AND NOT EXISTS (SELECT 1 FROM church_profiles WHERE church_profiles.church_id = churches.id);
