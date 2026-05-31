-- RentEase final project setup for MySQL on WAMP/XAMPP.
-- Importing this file resets the RentEase demo tables and sample data.

CREATE DATABASE IF NOT EXISTS rentease_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE rentease_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS damage_reports;
DROP TABLE IF EXISTS chat_messages;
DROP TABLE IF EXISTS sustainability_tracker;
DROP TABLE IF EXISTS booking_status;
DROP TABLE IF EXISTS renter_reviews;
DROP TABLE IF EXISTS guarantee_charges;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS wishlist;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS bookings;
DROP TABLE IF EXISTS item_images;
DROP TABLE IF EXISTS item_locations;
DROP TABLE IF EXISTS items;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_id INT UNSIGNED NULL,
    name VARCHAR(100) NOT NULL,
    category VARCHAR(40) NOT NULL DEFAULT 'Other',
    condition_label VARCHAR(40) NOT NULL DEFAULT 'Good condition',
    description TEXT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    weekly_price DECIMAL(10,2) NOT NULL,
    security_deposit DECIMAL(10,2) NOT NULL,
    replacement_cost DECIMAL(10,2) NOT NULL,
    available_from DATE NULL,
    available_until DATE NULL,
    image VARCHAR(255) NOT NULL DEFAULT 'assets/item_placeholder.webp',
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_items_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_items_price CHECK (price > 0),
    CONSTRAINT chk_items_weekly_price CHECK (weekly_price > 0),
    CONSTRAINT chk_items_deposit CHECK (security_deposit >= 0),
    CONSTRAINT chk_items_replacement CHECK (replacement_cost >= security_deposit),
    CONSTRAINT chk_items_availability CHECK (available_until IS NULL OR available_from IS NULL OR available_until >= available_from)
) ENGINE=InnoDB;

CREATE TABLE item_locations (
    item_id INT UNSIGNED PRIMARY KEY,
    pickup_address VARCHAR(255) NOT NULL,
    dropoff_preference VARCHAR(100) NOT NULL,
    suburb_city VARCHAR(100) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_item_locations_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE item_images (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    item_id INT UNSIGNED NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_item_images_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
    INDEX idx_item_images_item (item_id)
) ENGINE=InnoDB;

CREATE TABLE bookings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    item_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    days INT UNSIGNED NOT NULL,
    daily_price DECIMAL(10,2) NOT NULL,
    rental_cost DECIMAL(10,2) NOT NULL,
    security_amount DECIMAL(10,2) NOT NULL,
    total_price DECIMAL(10,2) NOT NULL,
    late_fee_per_day DECIMAL(10,2) NOT NULL,
    returned_date DATE NULL,
    late_days INT UNSIGNED NOT NULL DEFAULT 0,
    late_penalty DECIMAL(10,2) NOT NULL DEFAULT 0,
    return_condition ENUM('returned_safely', 'minor_damage', 'major_damage', 'lost_item') NULL,
    status ENUM('pending', 'approved', 'rejected', 'active', 'returned', 'cancelled', 'damage_reported') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_bookings_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE RESTRICT,
    CONSTRAINT fk_bookings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_booking_days CHECK (days > 0),
    CONSTRAINT chk_booking_daily CHECK (daily_price > 0),
    CONSTRAINT chk_booking_cost CHECK (rental_cost > 0 AND security_amount >= 0 AND total_price > 0),
    INDEX idx_booking_availability (item_id, start_date, end_date, status)
) ENGINE=InnoDB;

CREATE TABLE booking_status (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL,
    status VARCHAR(30) NOT NULL,
    changed_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_booking_status_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_booking_status_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_booking_status_booking (booking_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE payments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL UNIQUE,
    user_id INT UNSIGNED NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_reference VARCHAR(40) NOT NULL UNIQUE,
    card_last_four CHAR(4) NOT NULL,
    status ENUM('successful', 'failed', 'refunded') NOT NULL DEFAULT 'successful',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_payments_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_payments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE guarantee_charges (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL UNIQUE,
    payment_id INT UNSIGNED NOT NULL,
    charged_by INT UNSIGNED NOT NULL,
    damage_status ENUM('minor_damage', 'major_damage', 'lost_item') NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_reference VARCHAR(40) NOT NULL,
    card_last_four CHAR(4) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_guarantee_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_guarantee_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_guarantee_lister FOREIGN KEY (charged_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_guarantee_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE sustainability_tracker (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL UNIQUE,
    renter_id INT UNSIGNED NOT NULL,
    owner_id INT UNSIGNED NULL,
    category VARCHAR(40) NOT NULL,
    avoided_kg DECIMAL(8,2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_sustainability_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_sustainability_renter FOREIGN KEY (renter_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_sustainability_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    item_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reviews_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE RESTRICT,
    CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5),
    UNIQUE KEY uq_review_item_user (item_id, user_id)
) ENGINE=InnoDB;

CREATE TABLE renter_reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL UNIQUE,
    owner_id INT UNSIGNED NOT NULL,
    renter_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    written_review TEXT NOT NULL,
    behaviour_feedback TEXT NOT NULL,
    return_condition ENUM('returned_safely', 'minor_damage', 'major_damage', 'lost_item') NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_renter_reviews_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_renter_reviews_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_renter_reviews_renter FOREIGN KEY (renter_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_renter_review_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB;

CREATE TABLE wishlist (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    item_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_wishlist_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_wishlist_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
    UNIQUE KEY uq_wishlist_user_item (user_id, item_id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    message VARCHAR(255) NOT NULL,
    link VARCHAR(255) NOT NULL DEFAULT 'dashboard.php',
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE chat_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL,
    sender_id INT UNSIGNED NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_chat_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_chat_sender FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_chat_conversation (booking_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE damage_reports (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL,
    reported_by INT UNSIGNED NOT NULL,
    description TEXT NOT NULL,
    evidence_image VARCHAR(255) NULL,
    charge_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    status ENUM('open', 'reviewing', 'resolved') NOT NULL DEFAULT 'open',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_damage_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_damage_reporter FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Passwords use password_hash(): Admin@123, Demo@123 and Lender@123.
INSERT INTO users (id, name, email, password, role) VALUES
(1, 'RentEase Admin', 'admin@rentease.com', '$2y$12$I1U3bWvflPx8yUi340WimugJlyEt/dhyItMjIJH1RPCA370txVePW', 'admin'),
(2, 'Demo Renter', 'demo@rentease.com', '$2y$12$/xm/6cY7kXpnVXiUf0VwSe..dQwMvCjaCo38jtOsnSXLb6vUhCsE6', 'user'),
(3, 'Community Lender', 'lender@rentease.com', '$2y$12$8GtgsQ75rm4/AvXKv.vj2.ezDqY8mVoNgpKNF55MWGSG84Ppy9iIy', 'user');

INSERT INTO items (id, owner_id, name, category, condition_label, description, price, weekly_price, security_deposit, replacement_cost, available_from, available_until, image, status) VALUES
(1, 3, 'DSLR Camera', 'Electronics', 'Excellent condition', 'A reliable camera kit for events and creative weekend projects.', 25.00, 145.00, 120.00, 650.00, '2026-01-01', NULL, 'assets/camera_listing.webp', 'active'),
(2, 3, 'Cordless Drill', 'Tools', 'Good condition', 'Compact cordless drill with charger for home improvement jobs.', 12.00, 68.00, 60.00, 180.00, '2026-01-01', NULL, 'assets/drill_listing.webp', 'active'),
(3, 1, 'Portable Projector', 'Electronics', 'Like new', 'Bright portable projector for movie nights and presentations.', 20.00, 112.00, 100.00, 420.00, '2026-01-01', NULL, 'assets/projector_listing.webp', 'active'),
(4, 2, 'Camping Starter Kit', 'Outdoors', 'Good condition', 'Tent, lantern and two folding chairs, ready for a short trip.', 18.00, 99.00, 80.00, 260.00, '2026-01-01', NULL, 'assets/item_placeholder.webp', 'active');

INSERT INTO item_locations (item_id, pickup_address, dropoff_preference, suburb_city) VALUES
(1, 'Private pickup shared through booking coordination', 'Return to pickup point', 'Sydney CBD'),
(2, 'Private pickup shared through booking coordination', 'Flexible meetup', 'Parramatta'),
(3, 'Private pickup shared through booking coordination', 'Return to pickup point', 'North Sydney'),
(4, 'Private pickup shared through booking coordination', 'Flexible meetup', 'Newtown');

INSERT INTO item_images (item_id, image_path, is_primary) VALUES
(1, 'assets/camera_listing.webp', 1),
(2, 'assets/drill_listing.webp', 1),
(3, 'assets/projector_listing.webp', 1),
(4, 'assets/item_placeholder.webp', 1);

INSERT INTO bookings (id, item_id, user_id, start_date, end_date, days, daily_price, rental_cost, security_amount, total_price, late_fee_per_day, returned_date, return_condition, status) VALUES
(1, 1, 2, '2026-04-15', '2026-04-16', 2, 25.00, 50.00, 120.00, 50.00, 6.25, '2026-04-16', 'returned_safely', 'returned');

INSERT INTO booking_status (booking_id, status, changed_by, created_at) VALUES
(1, 'pending', 2, '2026-04-10 09:00:00'),
(1, 'approved', 3, '2026-04-10 09:30:00'),
(1, 'active', 2, '2026-04-10 09:45:00'),
(1, 'returned', 3, '2026-04-16 18:00:00');

INSERT INTO payments (booking_id, user_id, amount, payment_reference, card_last_four, status) VALUES
(1, 2, 50.00, 'RE-DEMO-000001', '4242', 'successful');

INSERT INTO sustainability_tracker (booking_id, renter_id, owner_id, category, avoided_kg) VALUES
(1, 2, 3, 'Electronics', 5.00);

INSERT INTO reviews (item_id, user_id, rating, comment) VALUES
(1, 2, 5, 'Easy pickup and excellent camera quality. I would happily rent it again.');

INSERT INTO wishlist (user_id, item_id) VALUES (2, 2);

INSERT INTO notifications (user_id, message, link) VALUES
(2, 'Your DSLR Camera rental was returned successfully. Thanks for sharing sustainably!', 'dashboard.php'),
(3, 'A returned DSLR Camera rental was added to your earnings summary.', 'dashboard.php');
