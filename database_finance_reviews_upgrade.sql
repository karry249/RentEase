USE rentease_db;

ALTER TABLE bookings ADD COLUMN return_condition
    ENUM('returned_safely', 'minor_damage', 'major_damage', 'lost_item') NULL AFTER late_penalty;

UPDATE bookings b
LEFT JOIN damage_reports d ON d.booking_id = b.id
SET b.return_condition = CASE WHEN d.id IS NULL THEN 'returned_safely' ELSE 'minor_damage' END
WHERE b.status = 'returned' AND b.return_condition IS NULL;

UPDATE bookings SET total_price = rental_cost;
UPDATE payments p
JOIN bookings b ON b.id = p.booking_id
SET p.amount = b.rental_cost
WHERE p.status = 'successful';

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
