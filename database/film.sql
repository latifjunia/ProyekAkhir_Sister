CREATE DATABASE IF NOT EXISTS film_db
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE film_db;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'user') NOT NULL DEFAULT 'user',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS film (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kode_film VARCHAR(30) NOT NULL UNIQUE,
    judul VARCHAR(150) NOT NULL,
    genre VARCHAR(80) NOT NULL,
    durasi_menit INT NOT NULL,
    rating DECIMAL(3,1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS log_api (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    waktu DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    method VARCHAR(10) NOT NULL,
    path VARCHAR(500) NOT NULL,
    status SMALLINT NOT NULL,
    ip VARCHAR(45) NOT NULL,
    username VARCHAR(50) NULL,
    pesan VARCHAR(500) NULL,
    INDEX idx_log_waktu (waktu),
    INDEX idx_log_ip_waktu (ip, waktu)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_log (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    waktu DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    aksi VARCHAR(50) NOT NULL,
    resource VARCHAR(50) NOT NULL,
    resource_id INT NULL,
    actor VARCHAR(50) NULL,
    ip VARCHAR(45) NOT NULL,
    hasil VARCHAR(20) NOT NULL,
    ringkasan TEXT NULL,
    INDEX idx_audit_waktu (waktu),
    INDEX idx_audit_resource (resource, resource_id),
    INDEX idx_audit_actor (actor)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS token_blacklist (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    jti VARCHAR(64) NOT NULL UNIQUE,
    sid VARCHAR(64) NOT NULL,
    user_id INT NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_blacklist_sid (sid),
    INDEX idx_blacklist_expires (expires_at)
) ENGINE=InnoDB;

-- Akun awal:
-- Password hash dibuat menggunakan password_hash() PHP.
-- Ganti password akun setelah instalasi.

INSERT IGNORE INTO users (username, password, role)
VALUES (
    'admin',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    'admin'
);

INSERT IGNORE INTO users (username, password, role)
VALUES (
    'budi',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    'user'
);

INSERT IGNORE INTO film
(kode_film, judul, genre, durasi_menit, rating)
VALUES
('FLM001', 'Laskar Pelangi', 'Drama', 125, 8.5),
('FLM002', 'Petualangan Sherina', 'Musikal', 112, 8.0),
('FLM003', 'KKN di Desa Penari', 'Horor', 130, 6.5),
('FLM004', 'Habibie dan Ainun', 'Romansa', 118, 8.0),
('FLM005', 'Pengabdi Setan', 'Horor', 107, 7.0);
