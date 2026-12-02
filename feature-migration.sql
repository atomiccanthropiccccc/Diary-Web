USE diary_db;

ALTER TABLE diaries ADD COLUMN IF NOT EXISTS category VARCHAR(50) NOT NULL DEFAULT 'Personal' AFTER body;
ALTER TABLE diaries ADD COLUMN IF NOT EXISTS is_draft TINYINT(1) NOT NULL DEFAULT 0 AFTER archived;
ALTER TABLE diaries ADD COLUMN IF NOT EXISTS featured TINYINT(1) NOT NULL DEFAULT 0 AFTER is_draft;

ALTER TABLE comments ADD COLUMN IF NOT EXISTS visitor_id VARCHAR(190) NULL AFTER diary_id;
ALTER TABLE comments ADD COLUMN IF NOT EXISTS author_name VARCHAR(100) NULL AFTER visitor_id;

CREATE TABLE IF NOT EXISTS diary_views (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  diary_id VARCHAR(100) NOT NULL,
  visitor_id VARCHAR(190) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_views_diary (diary_id),
  INDEX idx_views_created (created_at),
  CONSTRAINT fk_views_diary FOREIGN KEY (diary_id) REFERENCES diaries(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

UPDATE diaries SET category = 'Personal' WHERE category IS NULL OR category = '';
