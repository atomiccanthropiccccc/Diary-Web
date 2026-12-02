CREATE DATABASE IF NOT EXISTS diary_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE diary_db;

CREATE TABLE IF NOT EXISTS diaries (
  id VARCHAR(100) NOT NULL,
  title VARCHAR(255) NOT NULL,
  date_iso DATE NOT NULL,
  teaser VARCHAR(500) NULL,
  body LONGTEXT NOT NULL,
  category VARCHAR(50) NOT NULL DEFAULT 'Personal',
  cover_image VARCHAR(255) NULL,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  is_draft TINYINT(1) NOT NULL DEFAULT 0,
  featured TINYINT(1) NOT NULL DEFAULT 0,
  reactions INT UNSIGNED NOT NULL DEFAULT 0,
  views INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_diaries_date (date_iso),
  INDEX idx_diaries_archived (archived),
  INDEX idx_diaries_draft (is_draft),
  INDEX idx_diaries_featured (featured),
  INDEX idx_diaries_category (category)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS comments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  diary_id VARCHAR(100) NOT NULL,
  visitor_id VARCHAR(190) NULL,
  author_name VARCHAR(100) NULL,
  text TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_comments_diary (diary_id),
  INDEX idx_comments_created (created_at),
  CONSTRAINT fk_comments_diary FOREIGN KEY (diary_id) REFERENCES diaries(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reactions (
  diary_id VARCHAR(100) NOT NULL,
  visitor_id VARCHAR(190) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (diary_id, visitor_id),
  INDEX idx_reactions_created (created_at),
  CONSTRAINT fk_reactions_diary FOREIGN KEY (diary_id) REFERENCES diaries(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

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
