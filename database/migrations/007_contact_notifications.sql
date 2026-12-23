CREATE TABLE IF NOT EXISTS contact_notifications (
  message_id INT UNSIGNED PRIMARY KEY,
  result ENUM('accepted','failed') NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (message_id) REFERENCES contact_messages(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
