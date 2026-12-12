-- Minimal, data-free MariaDB fixture matching the legacy booking columns
-- altered by the Laravel contact-field migration. This is CI-only and is
-- never loaded into the connected Laravel Cloud database.

CREATE TABLE hotels_bookings (
    booking_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    phone_country_code TINYINT(4) NOT NULL,
    phone SMALLINT(6) NOT NULL,
    email VARCHAR(50) NOT NULL,
    address VARCHAR(250) NOT NULL,
    country VARCHAR(50) NOT NULL,
    hotel_id SMALLINT(6) NOT NULL,
    hotel_phone INT(11) NOT NULL,
    hotel_email VARCHAR(50) NOT NULL,
    hotel_website VARCHAR(50) NOT NULL,
    hotel_name VARCHAR(100) NOT NULL,
    room_data VARCHAR(500) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE tours_bookings (
    booking_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    phone_country_code TINYINT(4) NOT NULL,
    phone SMALLINT(6) NOT NULL,
    email VARCHAR(50) NOT NULL,
    address VARCHAR(250) NOT NULL,
    country VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE cars_bookings (
    booking_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    phone_country_code TINYINT(4) NOT NULL,
    phone SMALLINT(6) NOT NULL,
    email VARCHAR(225) NOT NULL,
    address TEXT NOT NULL,
    country VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
