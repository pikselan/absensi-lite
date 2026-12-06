-- Riwayat kartu bersifat append-only melalui aplikasi. Tidak mengubah data kartu/absensi lama.
CREATE TABLE IF NOT EXISTS card_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  member_id INT UNSIGNED NOT NULL,
  action VARCHAR(30) NOT NULL,
  old_card_id INT UNSIGNED NULL,
  new_card_id INT UNSIGNED NULL,
  old_uid VARCHAR(64) NULL,
  new_uid VARCHAR(64) NULL,
  reason VARCHAR(500) NOT NULL,
  user_id INT UNSIGNED NULL,
  baseline_card_id INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_card_history_baseline (baseline_card_id),
  KEY idx_card_history_member (member_id, id),
  KEY idx_card_history_old (old_card_id),
  KEY idx_card_history_new (new_card_id),
  CONSTRAINT fk_card_history_member FOREIGN KEY (member_id) REFERENCES members(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_card_history_old FOREIGN KEY (old_card_id) REFERENCES rfid_cards(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_card_history_new FOREIGN KEY (new_card_id) REFERENCES rfid_cards(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_card_history_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_card_history_baseline FOREIGN KEY (baseline_card_id) REFERENCES rfid_cards(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
