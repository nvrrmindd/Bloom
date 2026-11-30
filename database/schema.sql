-- Bloom Salon: структура базы данных (MySQL / MariaDB)
-- ВНИМАНИЕ: скрипт пересоздаёт базу bloom_db с нуля.
DROP DATABASE IF EXISTS bloom_db;
CREATE DATABASE bloom_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bloom_db;

CREATE TABLE roles (
    id   TINYINT UNSIGNED PRIMARY KEY,
    name VARCHAR(20) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    role_id       TINYINT UNSIGNED NOT NULL DEFAULT 2,
    first_name    VARCHAR(50)  NOT NULL,
    last_name     VARCHAR(50)  NOT NULL DEFAULT '',
    email         VARCHAR(100) NOT NULL UNIQUE,
    phone         VARCHAR(20)  NOT NULL DEFAULT '',
    dob           DATE NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB;

CREATE TABLE categories (
    id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(20) NOT NULL UNIQUE,
    name VARCHAR(50) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE services (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id  INT UNSIGNED NOT NULL,
    name         VARCHAR(80)  NOT NULL UNIQUE,
    description  VARCHAR(500) NOT NULL DEFAULT '',
    duration_min SMALLINT UNSIGNED NOT NULL,
    price        INT UNSIGNED NOT NULL,
    image        VARCHAR(120) NOT NULL DEFAULT 'images/salon.png',
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT fk_services_category FOREIGN KEY (category_id) REFERENCES categories(id),
    CONSTRAINT chk_services_duration CHECK (duration_min BETWEEN 10 AND 480),
    CONSTRAINT chk_services_price CHECK (price > 0),
    INDEX idx_services_active (is_active, category_id)
) ENGINE=InnoDB;

CREATE TABLE service_features (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    service_id INT UNSIGNED NOT NULL,
    feature    VARCHAR(120) NOT NULL,
    CONSTRAINT fk_features_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE masters (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name      VARCHAR(80)  NOT NULL UNIQUE,
    title     VARCHAR(80)  NOT NULL,
    photo     VARCHAR(120) NOT NULL DEFAULT 'images/team.jpg',
    is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- какие услуги выполняет мастер (связь многие-ко-многим)
CREATE TABLE master_services (
    master_id  INT UNSIGNED NOT NULL,
    service_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (master_id, service_id),
    CONSTRAINT fk_ms_master  FOREIGN KEY (master_id)  REFERENCES masters(id)  ON DELETE CASCADE,
    CONSTRAINT fk_ms_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE booking_statuses (
    code  VARCHAR(12) PRIMARY KEY,
    label VARCHAR(20) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE bookings (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NOT NULL,
    service_id   INT UNSIGNED NOT NULL,
    master_id    INT UNSIGNED NOT NULL,
    booking_date DATE NOT NULL,
    start_time   TIME NOT NULL,
    end_time     TIME NOT NULL,
    price        INT UNSIGNED NOT NULL,          -- цена на момент записи
    note         VARCHAR(500) NOT NULL DEFAULT '',
    status       VARCHAR(12) NOT NULL DEFAULT 'pending',
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_b_user    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
    CONSTRAINT fk_b_service FOREIGN KEY (service_id) REFERENCES services(id),
    CONSTRAINT fk_b_master  FOREIGN KEY (master_id)  REFERENCES masters(id),
    CONSTRAINT fk_b_status  FOREIGN KEY (status)     REFERENCES booking_statuses(code),
    CONSTRAINT chk_b_time CHECK (end_time > start_time),
    INDEX idx_b_master_day (master_id, booking_date),
    INDEX idx_b_user (user_id)
) ENGINE=InnoDB;

-- журнал изменений статуса записи
CREATE TABLE booking_history (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL,
    status     VARCHAR(12) NOT NULL,
    changed_by INT UNSIGNED NULL,
    comment    VARCHAR(100) NOT NULL DEFAULT '',
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_h_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_h_status  FOREIGN KEY (status)     REFERENCES booking_statuses(code),
    CONSTRAINT fk_h_user    FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- отзыв: не больше одного на выполненную запись
CREATE TABLE reviews (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL UNIQUE,
    rating     TINYINT UNSIGNED NOT NULL,
    comment    VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_r_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT chk_r_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB;
