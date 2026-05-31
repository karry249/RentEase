USE rentease_db;

ALTER TABLE items
    ADD COLUMN weekly_price DECIMAL(10,2) NULL AFTER price,
    ADD COLUMN available_from DATE NULL AFTER weekly_price,
    ADD COLUMN available_until DATE NULL AFTER available_from;

UPDATE items SET weekly_price = ROUND(price * 6, 2) WHERE weekly_price IS NULL OR weekly_price <= 0;
ALTER TABLE items MODIFY COLUMN weekly_price DECIMAL(10,2) NOT NULL;

CREATE TABLE item_locations (
    item_id INT PRIMARY KEY,
    pickup_address VARCHAR(255) NOT NULL,
    dropoff_preference VARCHAR(100) NOT NULL,
    suburb_city VARCHAR(100) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_item_locations_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
);

CREATE TABLE item_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_item_images_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
    INDEX idx_item_images_item (item_id)
);

INSERT INTO item_locations (item_id, pickup_address, dropoff_preference, suburb_city)
SELECT id, 'Arrange private pickup through booking chat', 'Coordinate in private chat', NULL
FROM items;

UPDATE item_locations l
JOIN items i ON i.id = l.item_id
SET l.suburb_city = CASE LOWER(i.name)
        WHEN 'dslr camera' THEN 'Sydney CBD'
        WHEN 'cordless drill' THEN 'Parramatta'
        WHEN 'portable projector' THEN 'North Sydney'
        WHEN 'camping starter kit' THEN 'Newtown'
        ELSE l.suburb_city
    END,
    l.dropoff_preference = CASE LOWER(i.name)
        WHEN 'dslr camera' THEN 'Return to pickup point'
        WHEN 'cordless drill' THEN 'Flexible meetup'
        WHEN 'portable projector' THEN 'Return to pickup point'
        WHEN 'camping starter kit' THEN 'Flexible meetup'
        ELSE l.dropoff_preference
    END
WHERE l.suburb_city IS NULL
  AND LOWER(i.name) IN ('dslr camera', 'cordless drill', 'portable projector', 'camping starter kit');

INSERT INTO item_images (item_id, image_path, is_primary)
SELECT id, image, 1 FROM items;

ALTER TABLE bookings MODIFY COLUMN status
    ENUM('pending', 'approved', 'rejected', 'active', 'returned', 'cancelled', 'damage_reported', 'confirmed', 'completed', 'declined')
    NOT NULL DEFAULT 'pending';

UPDATE bookings SET status = 'active' WHERE status = 'confirmed';
UPDATE bookings SET status = 'returned' WHERE status = 'completed';
UPDATE bookings SET status = 'rejected' WHERE status = 'declined';

ALTER TABLE bookings MODIFY COLUMN status
    ENUM('pending', 'approved', 'rejected', 'active', 'returned', 'cancelled', 'damage_reported')
    NOT NULL DEFAULT 'pending';

ALTER TABLE bookings ADD COLUMN return_condition
    ENUM('returned_safely', 'minor_damage', 'major_damage', 'lost_item') NULL AFTER late_penalty;

UPDATE bookings b
LEFT JOIN damage_reports d ON d.booking_id = b.id
SET b.return_condition = CASE WHEN d.id IS NULL THEN 'returned_safely' ELSE 'minor_damage' END
WHERE b.status = 'returned' AND b.return_condition IS NULL;

UPDATE bookings SET total_price = rental_cost;
UPDATE payments p JOIN bookings b ON b.id = p.booking_id SET p.amount = b.rental_cost
WHERE p.status = 'successful';

CREATE TABLE booking_status (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    status VARCHAR(30) NOT NULL,
    changed_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_booking_status_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_booking_status_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_booking_status_booking (booking_id, created_at)
);

CREATE TABLE sustainability_tracker (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL UNIQUE,
    renter_id INT NOT NULL,
    owner_id INT NULL,
    category VARCHAR(80) NOT NULL,
    avoided_kg DECIMAL(8,2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_sustainability_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_sustainability_renter FOREIGN KEY (renter_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_sustainability_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE guarantee_charges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL UNIQUE,
    payment_id INT NOT NULL,
    charged_by INT NOT NULL,
    damage_status ENUM('minor_damage', 'major_damage', 'lost_item') NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_reference VARCHAR(40) NOT NULL,
    card_last_four CHAR(4) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_guarantee_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_guarantee_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_guarantee_lister FOREIGN KEY (charged_by) REFERENCES users(id) ON DELETE RESTRICT
);

CREATE TABLE renter_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL UNIQUE,
    owner_id INT NOT NULL,
    renter_id INT NOT NULL,
    rating TINYINT NOT NULL,
    written_review TEXT NOT NULL,
    behaviour_feedback TEXT NOT NULL,
    return_condition ENUM('returned_safely', 'minor_damage', 'major_damage', 'lost_item') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_renter_reviews_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_renter_reviews_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_renter_reviews_renter FOREIGN KEY (renter_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_renter_review_rating CHECK (rating BETWEEN 1 AND 5)
);

CREATE TABLE chat_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    sender_id INT NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_chat_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
    CONSTRAINT fk_chat_sender FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_chat_booking (booking_id, created_at)
);

INSERT INTO booking_status (booking_id, status, changed_by)
SELECT b.id, b.status, NULL FROM bookings b;

INSERT IGNORE INTO sustainability_tracker (booking_id, renter_id, owner_id, category, avoided_kg)
SELECT b.id, b.user_id, i.owner_id, i.category,
    CASE LOWER(i.category)
        WHEN 'electronics' THEN 5.00
        WHEN 'tools' THEN 3.00
        WHEN 'furniture' THEN 10.00
        WHEN 'outdoors' THEN 4.00
        WHEN 'events' THEN 2.50
        ELSE 2.00
    END
FROM bookings b
JOIN items i ON i.id = b.item_id
JOIN payments p ON p.booking_id = b.id AND p.status = 'successful'
WHERE b.status IN ('active', 'returned', 'damage_reported');
