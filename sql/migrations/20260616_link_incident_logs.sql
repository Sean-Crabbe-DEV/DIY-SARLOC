CREATE TABLE IF NOT EXISTS link_incident_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  link_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  entry_type VARCHAR(40) NOT NULL DEFAULT 'Situation update',
  message TEXT NOT NULL,
  is_important TINYINT(1) NOT NULL DEFAULT 0,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY link_incident_logs_link_created_idx (link_id, created_at),
  KEY link_incident_logs_user_created_idx (user_id, created_at),
  CONSTRAINT link_incident_logs_link_fk FOREIGN KEY (link_id) REFERENCES sarloc_links(id) ON DELETE CASCADE,
  CONSTRAINT link_incident_logs_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
