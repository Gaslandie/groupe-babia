CREATE TABLE IF NOT EXISTS publication_details (
  realisation_id INT UNSIGNED PRIMARY KEY,
  kind ENUM('project','article') NOT NULL DEFAULT 'project',
  title_en VARCHAR(180) NULL,
  summary_en VARCHAR(320) NULL,
  body_en TEXT NULL,
  cover_alt_en VARCHAR(255) NULL,
  publish_at DATETIME NULL,
  revision INT UNSIGNED NOT NULL DEFAULT 1,
  INDEX by_kind_date (kind, publish_at),
  FOREIGN KEY (realisation_id) REFERENCES realisations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
