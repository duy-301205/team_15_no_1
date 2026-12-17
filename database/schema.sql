-- No1: Quan ly muon va tra thiet bi
-- MySQL / MariaDB, development only. Import into an empty database.
SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS final_course CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE final_course;

CREATE TABLE IF NOT EXISTS admins (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 login_id VARCHAR(20) NOT NULL UNIQUE,
 password VARCHAR(64) NOT NULL,
 actived_flag INT NOT NULL DEFAULT 1,
 reset_password_token VARCHAR(100) DEFAULT NULL,
 updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT chk_admins_actived CHECK (actived_flag IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 email VARCHAR(100) NOT NULL UNIQUE,
 password VARCHAR(255) NOT NULL,
 name VARCHAR(50) NOT NULL,
 avatar VARCHAR(250) NOT NULL DEFAULT '',
 introduction TEXT,
 status INT NOT NULL DEFAULT 0,
 activation_token VARCHAR(64) NOT NULL DEFAULT '',
 token_expired DATETIME DEFAULT NULL,
 last_login DATETIME DEFAULT NULL,
 reset_requested INT NOT NULL DEFAULT 0,
 reset_requested_at DATETIME DEFAULT NULL,
 updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT chk_users_status CHECK (status IN (0, 1, 2)),
 CONSTRAINT chk_users_reset_requested CHECK (reset_requested IN (0, 1)),
 INDEX idx_users_status_created (status, created),
 INDEX idx_users_activation (activation_token)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS classrooms (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(250) NOT NULL,
 avatar VARCHAR(250) NOT NULL,
 description TEXT NOT NULL,
 building CHAR(10) NOT NULL,
 updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_classrooms_name_building (name, building),
 INDEX idx_classrooms_building (building)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS device_types (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 code CHAR(2) NOT NULL UNIQUE,
 name VARCHAR(50) NOT NULL UNIQUE,
 max_hours INT NOT NULL DEFAULT 8,
 description VARCHAR(500) DEFAULT NULL,
 updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT chk_device_types_code CHECK (code COLLATE utf8mb4_bin REGEXP '^[A-Z]{2}$'),
 CONSTRAINT chk_max_hours CHECK (max_hours BETWEEN 1 AND 168)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS devices (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 code CHAR(6) NOT NULL UNIQUE,
 device_type_id INT NOT NULL,
 name VARCHAR(250) NOT NULL,
 description TEXT NOT NULL,
 available_flag INT NOT NULL DEFAULT 1,
 updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT chk_devices_code CHECK (code COLLATE utf8mb4_bin REGEXP '^[A-Z]{2}[A-Z0-9]{4}$'),
 CONSTRAINT chk_devices_available CHECK (available_flag IN (0, 1)),
 CONSTRAINT fk_devices_type FOREIGN KEY (device_type_id) REFERENCES device_types(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 INDEX idx_devices_available (available_flag)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS device_images (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 device_id INT NOT NULL,
 file_name VARCHAR(250) NOT NULL,
 sort_order INT NOT NULL DEFAULT 1,
 created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_device_images_device FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE CASCADE ON UPDATE RESTRICT,
 INDEX idx_device_images_order (device_id, sort_order)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transactions (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 device_id INT NOT NULL,
 user_id INT NOT NULL,
 classroom_id INT NOT NULL,
 start_transaction_plan DATETIME NOT NULL,
 end_transaction_plan DATETIME NOT NULL,
 borrow_note TEXT,
 returned_date DATETIME DEFAULT NULL,
 return_note TEXT,
 reminded_at DATETIME DEFAULT NULL,
 updated DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_transactions_device FOREIGN KEY (device_id) REFERENCES devices(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT fk_transactions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT fk_transactions_classroom FOREIGN KEY (classroom_id) REFERENCES classrooms(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT chk_transaction_time CHECK (end_transaction_plan > start_transaction_plan)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transaction_images (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 transaction_id INT NOT NULL,
 type INT NOT NULL COMMENT '1: borrow, 2: return',
 file_name VARCHAR(250) NOT NULL,
 sort_order INT NOT NULL DEFAULT 1,
 created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_transaction_images_transaction FOREIGN KEY (transaction_id) REFERENCES transactions(id) ON DELETE CASCADE ON UPDATE RESTRICT,
 CONSTRAINT chk_transaction_images_type CHECK (type IN (1, 2))
) ENGINE=InnoDB;
