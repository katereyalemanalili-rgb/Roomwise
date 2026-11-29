-- RoomWise database schema
CREATE DATABASE IF NOT EXISTS roomwise CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE roomwise;

CREATE TABLE users (
  user_id       INT AUTO_INCREMENT PRIMARY KEY,
  full_name     VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('user','admin') NOT NULL DEFAULT 'user',
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE devices (
  device_id   INT AUTO_INCREMENT PRIMARY KEY,
  device_name VARCHAR(100) NOT NULL,
  location    VARCHAR(100) NULL,
  api_key     VARCHAR(64)  NOT NULL UNIQUE,   -- secret the ESP32 sends so only YOUR device can post data
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  last_seen   DATETIME NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE device_assignments (
  assignment_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id   INT NOT NULL,
  device_id INT NOT NULL,
  UNIQUE KEY uq_user_device (user_id, device_id),
  FOREIGN KEY (user_id)   REFERENCES users(user_id)     ON DELETE CASCADE,
  FOREIGN KEY (device_id) REFERENCES devices(device_id) ON DELETE CASCADE
);

CREATE TABLE sensor_readings (
  reading_id   BIGINT AUTO_INCREMENT PRIMARY KEY,
  device_id    INT NOT NULL,
  temperature  DECIMAL(5,2) NULL,
  humidity     DECIMAL(5,2) NULL,
  brightness   INT NULL,
  motion_status TINYINT(1) NOT NULL DEFAULT 0,
  light_status  TINYINT(1) NOT NULL DEFAULT 0,
  system_state  ENUM('IDLE','ACTIVE','FAULT') NOT NULL DEFAULT 'IDLE',
  recorded_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_device_time (device_id, recorded_at),
  FOREIGN KEY (device_id) REFERENCES devices(device_id) ON DELETE CASCADE
);

CREATE TABLE device_settings (
  setting_id           INT AUTO_INCREMENT PRIMARY KEY,
  device_id            INT NOT NULL UNIQUE,
  brightness_threshold INT NOT NULL DEFAULT 500,
  inactivity_timeout   INT NOT NULL DEFAULT 60,   -- seconds
  automatic_mode       TINYINT(1) NOT NULL DEFAULT 1,
  temperature_threshold DECIMAL(5,2) NOT NULL DEFAULT 35.00,
  updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (device_id) REFERENCES devices(device_id) ON DELETE CASCADE
);

CREATE TABLE alerts (
  alert_id   INT AUTO_INCREMENT PRIMARY KEY,
  device_id  INT NOT NULL,
  alert_type VARCHAR(50)  NOT NULL,      -- e.g. SENSOR_FAULT, OFFLINE
  message    VARCHAR(255) NOT NULL,
  is_resolved TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (device_id) REFERENCES devices(device_id) ON DELETE CASCADE
);

CREATE TABLE device_commands (
  command_id      INT AUTO_INCREMENT PRIMARY KEY,
  device_id       INT NOT NULL,
  requested_by    INT NOT NULL,
  command_type    VARCHAR(50) NOT NULL,  -- BRIGHTNESS_THRESHOLD, INACTIVITY_TIMEOUT, AUTO_MODE
  command_value   VARCHAR(50) NOT NULL,
  command_status  ENUM('PENDING','SENT','ACKNOWLEDGED','FAILED') NOT NULL DEFAULT 'PENDING',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  acknowledged_at DATETIME NULL,
  FOREIGN KEY (device_id)    REFERENCES devices(device_id) ON DELETE CASCADE,
  FOREIGN KEY (requested_by) REFERENCES users(user_id)     ON DELETE CASCADE
);

CREATE TABLE activity_logs (
  log_id     INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NULL,
  action     VARCHAR(100) NOT NULL,
  details    VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE ai_reports (
  report_id    INT AUTO_INCREMENT PRIMARY KEY,
  user_id      INT NOT NULL,
  device_id    INT NULL,
  report_type  ENUM('ENVIRONMENT','LIGHTING') NOT NULL,
  range_start  DATETIME NOT NULL,
  range_end    DATETIME NOT NULL,
  stats_json   TEXT NOT NULL,            -- calculated statistics (what PHP computed)
  ai_response  TEXT NOT NULL,            -- what the AI said
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);
