-- ============================================================
-- Absensi Lite — Skema Database MySQL / MariaDB
-- ============================================================
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
-- Cara pakai:
--   1. Salin file ini ke VPS, lalu jalankan:
--        mysql -u <user> -p < schema.sql
--      ATAU jalankan installer:  php database/install.php
--   2. Buat user owner pertama lewat installer (password di-hash
--      dengan password_hash() PHP). Jangan isi password mentah di SQL.
-- ============================================================

-- Instalasi baru saja. Tidak menghapus atau mengganti tabel yang sudah ada.

-- ------------------------------------------------------------
-- 1. roles — peran pengguna (owner, admin, operator, viewer)
-- ------------------------------------------------------------
CREATE TABLE roles (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(50)  NOT NULL,
  description VARCHAR(255) NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_roles_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. users — akun login website
-- ------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  role_id       INT UNSIGNED NOT NULL,
  name          VARCHAR(100) NOT NULL,
  username      VARCHAR(50)  NOT NULL,
  email         VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  last_login_at DATETIME     NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role (role_id),
  KEY idx_users_active (is_active),
  CONSTRAINT fk_users_role FOREIGN KEY (role_id)
    REFERENCES roles (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. members — data anggota
-- ------------------------------------------------------------
CREATE TABLE members (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  member_code VARCHAR(50)  NOT NULL,
  full_name   VARCHAR(150) NOT NULL,
  email       VARCHAR(150) NULL,
  phone       VARCHAR(30)  NULL,
  department  VARCHAR(100) NULL,
  position    VARCHAR(100) NULL,
  status      ENUM('active','inactive') NOT NULL DEFAULT 'active',
  notes       TEXT NULL,
  created_by  INT UNSIGNED NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_members_code (member_code),
  KEY idx_members_name (full_name),
  KEY idx_members_department (department),
  KEY idx_members_status (status),
  CONSTRAINT fk_members_created_by FOREIGN KEY (created_by)
    REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. rfid_cards — kartu RFID terdaftar (UID unik)
-- ------------------------------------------------------------
CREATE TABLE rfid_cards (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  member_id     INT UNSIGNED NOT NULL,
  uid           VARCHAR(64)  NOT NULL COMMENT 'UID ternormalisasi: huruf besar, tanpa spasi/titik-dua, mis. A1B2C3D4',
  label         VARCHAR(100) NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  registered_by INT UNSIGNED NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cards_uid (uid),
  KEY idx_cards_member (member_id),
  KEY idx_cards_active (is_active),
  CONSTRAINT fk_cards_member FOREIGN KEY (member_id)
    REFERENCES members (id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_cards_registered_by FOREIGN KEY (registered_by)
    REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. devices — perangkat ESP32
--    token_hash = password_hash(token mentah). Token mentah
--    HANYA ditampilkan sekali saat perangkat dibuat.
-- ------------------------------------------------------------
CREATE TABLE devices (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  device_id        VARCHAR(64)  NOT NULL COMMENT 'ID unik perangkat, mis. ESP32-0001',
  name             VARCHAR(150) NOT NULL,
  token_hash       VARCHAR(255) NOT NULL,
  is_active        TINYINT(1)   NOT NULL DEFAULT 1,
  last_seen_at     DATETIME     NULL COMMENT 'Terakhir kali perangkat berkomunikasi (server time)',
  last_ip          VARCHAR(45)  NULL,
  firmware_version VARCHAR(50)  NULL,
  created_by       INT UNSIGNED NULL,
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_devices_device_id (device_id),
  KEY idx_devices_active (is_active),
  KEY idx_devices_last_seen (last_seen_at),
  CONSTRAINT fk_devices_created_by FOREIGN KEY (created_by)
    REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. attendance_settings — aturan absensi (singleton id=1)
-- ------------------------------------------------------------
CREATE TABLE attendance_settings (
  id                         TINYINT UNSIGNED NOT NULL,
  timezone                   VARCHAR(64)  NOT NULL DEFAULT 'Asia/Jakarta',
  check_in_start             TIME NOT NULL DEFAULT '06:00:00',
  check_in_end               TIME NOT NULL DEFAULT '10:00:00',
  check_out_start            TIME NOT NULL DEFAULT '16:00:00',
  check_out_end              TIME NOT NULL DEFAULT '21:00:00',
  late_after                 TIME NOT NULL DEFAULT '08:00:00' COMMENT 'Check-in setelah jam ini = terlambat',
  duplicate_window_seconds   INT UNSIGNED NOT NULL DEFAULT 60 COMMENT 'Scan kartu yang sama dalam jendela ini = duplikat',
  allow_outside_window       TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = izinkan check-in/out di luar jendela (mode toggle)',
  system_name                VARCHAR(150) NOT NULL DEFAULT 'Absensi Lite',
  updated_by                 INT UNSIGNED NULL,
  updated_at                 TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_settings_updated_by FOREIGN KEY (updated_by)
    REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 7. attendance_records — semua transaksi scan (sukses & gagal)
-- ------------------------------------------------------------
CREATE TABLE attendance_records (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  transaction_id  VARCHAR(64)  NOT NULL COMMENT 'UUID unik dari ESP32 — anti-duplikasi saat retry',
  device_id       INT UNSIGNED NOT NULL,
  member_id       INT UNSIGNED NULL,
  card_id         INT UNSIGNED NULL,
  uid             VARCHAR(64)  NOT NULL,
  status          ENUM('success','duplicate','unknown_card','inactive_card','inactive_member','inactive_device','outside_window','already_checked_in','already_checked_out','invalid') NOT NULL,
  attendance_type ENUM('check_in','check_out','unknown') NOT NULL DEFAULT 'unknown',
  is_late         TINYINT(1)   NOT NULL DEFAULT 0,
  server_time     DATETIME     NOT NULL COMMENT 'Waktu transaksi menurut SERVER (bukan ESP32)',
  raw_payload     JSON NULL,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_attendance_transaction (transaction_id),
  KEY idx_attendance_member_time (member_id, server_time),
  KEY idx_attendance_device_time (device_id, server_time),
  KEY idx_attendance_server_time (server_time),
  KEY idx_attendance_status (status),
  KEY idx_attendance_uid (uid),
  CONSTRAINT fk_attendance_device FOREIGN KEY (device_id)
    REFERENCES devices (id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_attendance_member FOREIGN KEY (member_id)
    REFERENCES members (id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_attendance_card FOREIGN KEY (card_id)
    REFERENCES rfid_cards (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 8. activity_logs — audit log aktivitas penting
-- ------------------------------------------------------------
CREATE TABLE activity_logs (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NULL,
  action     VARCHAR(100) NOT NULL,
  entity     VARCHAR(100) NULL,
  entity_id  VARCHAR(64)  NULL,
  description TEXT NULL,
  ip_address VARCHAR(45)  NULL,
  user_agent VARCHAR(512) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_logs_user (user_id),
  KEY idx_logs_action (action),
  KEY idx_logs_created (created_at),
  CONSTRAINT fk_logs_user FOREIGN KEY (user_id)
    REFERENCES users (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Seed: roles + pengaturan default
-- ------------------------------------------------------------
INSERT INTO roles (id, name, description) VALUES
  (1, 'owner',    'Pemilik sistem — akses penuh termasuk manajemen user'),
  (2, 'admin',    'Administrator — kelola anggota, kartu, perangkat, laporan, pengaturan'),
  (3, 'operator', 'Operator — kelola anggota & kartu, lihat perangkat & laporan'),
  (4, 'viewer',   'Viewer — hanya melihat (read-only)');

INSERT INTO attendance_settings (id) VALUES (1);

-- ------------------------------------------------------------
-- Catatan: user owner pertama dibuat lewat database/install.php
-- agar password ter-hash dengan password_hash() PHP.
-- ------------------------------------------------------------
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
