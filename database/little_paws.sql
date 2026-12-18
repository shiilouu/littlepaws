-- Little Paws Veterinary Clinic: database (v3, with the API tables from SRS 7.4)
-- MySQL 8 or MariaDB (XAMPP). Import in phpMyAdmin or run in MySQL Workbench.
-- WARNING: this drops and recreates the little_paws database.

DROP DATABASE IF EXISTS little_paws;
CREATE DATABASE little_paws CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE little_paws;

-- Pet owners and the clinic admin/vet (FR-01, FR-02)
CREATE TABLE users (
  user_id    INT AUTO_INCREMENT PRIMARY KEY,
  full_name  VARCHAR(100) NOT NULL,
  email      VARCHAR(150) NOT NULL UNIQUE,
  password   VARCHAR(255) NOT NULL,              -- hashed with password_hash()
  google_id  VARCHAR(100) NULL UNIQUE,           -- Google account ID, set when the user signs in with Google
  role       ENUM('owner', 'admin') NOT NULL DEFAULT 'owner',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Pets of each owner (FR-03, FR-04)
CREATE TABLE pets (
  pet_id     INT AUTO_INCREMENT PRIMARY KEY,
  owner_id   INT NOT NULL,
  name       VARCHAR(50) NOT NULL,
  species    ENUM('dog', 'cat', 'other') NOT NULL,
  breed      VARCHAR(100) NULL,
  age        INT NULL,
  weight_kg  DECIMAL(5,2) NULL,
  photo      VARCHAR(255) NULL,                  -- file path, not the image itself
  FOREIGN KEY (owner_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- Vets; inactive vets stay for history but cannot be booked (FR-20)
CREATE TABLE vets (
  vet_id          INT AUTO_INCREMENT PRIMARY KEY,
  full_name       VARCHAR(100) NOT NULL,
  specialization  VARCHAR(100) NULL,
  email           VARCHAR(150) NULL,             -- copied (cc) on appointment emails sent through EmailJS
  is_active       BOOLEAN NOT NULL DEFAULT TRUE
);

-- Dates when a vet is away (leave, seminar). No booking is allowed on these dates.
CREATE TABLE vet_unavailability (
  unavailability_id  INT AUTO_INCREMENT PRIMARY KEY,
  vet_id             INT NOT NULL,
  start_date         DATE NOT NULL,
  end_date           DATE NOT NULL,
  reason             VARCHAR(255) NULL,
  FOREIGN KEY (vet_id) REFERENCES vets(vet_id) ON DELETE CASCADE
);

-- Appointments (FR-05 to FR-08, FR-18, FR-19)
CREATE TABLE appointments (
  appointment_id  INT AUTO_INCREMENT PRIMARY KEY,
  pet_id          INT NOT NULL,
  vet_id          INT NOT NULL,
  appt_type       ENUM('checkup', 'vaccination', 'consultation', 'surgery') NOT NULL,
  reason          VARCHAR(255) NOT NULL,
  appt_date       DATE NOT NULL,
  slot_time       TIME NOT NULL,
  status          ENUM('Pending', 'Confirmed', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Pending',
  cancel_reason   VARCHAR(255) NULL,             -- why it was cancelled
  cancelled_by    ENUM('owner', 'admin') NULL,   -- who cancelled it
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (pet_id) REFERENCES pets(pet_id) ON DELETE CASCADE,
  FOREIGN KEY (vet_id) REFERENCES vets(vet_id)
);

-- Visit record of an appointment (FR-09, FR-13)
CREATE TABLE visit_records (
  record_id        INT AUTO_INCREMENT PRIMARY KEY,
  appointment_id   INT NOT NULL UNIQUE,
  diagnosis        TEXT NOT NULL,
  treatment        TEXT NULL,
  prescription     TEXT NULL,
  medicines_given  VARCHAR(255) NULL,            -- e.g. "Amoxicillin 250 mg x 5"
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (appointment_id) REFERENCES appointments(appointment_id) ON DELETE CASCADE
);

-- Vaccination tracker (FR-10)
CREATE TABLE vaccinations (
  vaccination_id  INT AUTO_INCREMENT PRIMARY KEY,
  pet_id          INT NOT NULL,
  vaccine_name    VARCHAR(100) NOT NULL,
  date_given      DATE NOT NULL,
  next_due_date   DATE NULL,
  FOREIGN KEY (pet_id) REFERENCES pets(pet_id) ON DELETE CASCADE
);

-- Medicines, vaccines and supplies (FR-11, FR-12)
CREATE TABLE inventory_items (
  item_id          INT AUTO_INCREMENT PRIMARY KEY,
  name             VARCHAR(100) NOT NULL,
  category         ENUM('medicine', 'vaccine', 'supply') NOT NULL,
  stock            INT UNSIGNED NOT NULL DEFAULT 0,   -- cannot go below zero
  low_stock_level  INT UNSIGNED NOT NULL DEFAULT 10,
  expiry_date      DATE NULL
);

-- Every stock change: deliveries in, medicines given or sold out, expired items out (FR-11, FR-13)
CREATE TABLE stock_movements (
  movement_id     INT AUTO_INCREMENT PRIMARY KEY,
  item_id         INT NOT NULL,
  direction       ENUM('in', 'out') NOT NULL,
  quantity        INT UNSIGNED NOT NULL,
  reason          VARCHAR(255) NULL,             -- e.g. "New delivery", "Given during visit", "Expired"
  appointment_id  INT NULL,                      -- set when the medicine was given during a visit
  created_by      INT NULL,                      -- admin who made the change
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (item_id) REFERENCES inventory_items(item_id) ON DELETE CASCADE,
  FOREIGN KEY (appointment_id) REFERENCES appointments(appointment_id) ON DELETE SET NULL,
  FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE SET NULL
);

-- Breed lists from TheDogAPI and TheCatAPI, kept for 7 days and used when the API is down (FR-04)
CREATE TABLE breed_cache (
  breed_cache_id  INT AUTO_INCREMENT PRIMARY KEY,
  species         ENUM('dog', 'cat') NOT NULL,
  api_breed_id    VARCHAR(20) NULL,              -- breed ID in TheDogAPI or TheCatAPI
  name            VARCHAR(100) NOT NULL,
  temperament     VARCHAR(255) NULL,
  life_span       VARCHAR(50) NULL,
  image_url       VARCHAR(255) NULL,             -- sample photo URL
  fetched_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_breed (species, name)
);

-- Emails sent through EmailJS (FR-14 to FR-16). Failed ones stay "pending" and are retried up to 3 times.
CREATE TABLE email_logs (
  email_id        INT AUTO_INCREMENT PRIMARY KEY,
  kind            ENUM('booked', 'confirmed', 'cancelled', 'rescheduled', 'appointment_reminder', 'vaccine_reminder') NOT NULL,
  appointment_id  INT NULL,
  vaccination_id  INT NULL,
  to_email        VARCHAR(150) NOT NULL,
  to_name         VARCHAR(100) NOT NULL,
  cc_email        VARCHAR(150) NULL,             -- the vet's email
  subject         VARCHAR(200) NOT NULL,
  params          TEXT NOT NULL,                 -- template values sent to EmailJS (JSON)
  status          ENUM('sent', 'pending', 'failed') NOT NULL DEFAULT 'pending',
  attempts        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_error      VARCHAR(255) NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at         DATETIME NULL,
  FOREIGN KEY (appointment_id) REFERENCES appointments(appointment_id) ON DELETE SET NULL,
  FOREIGN KEY (vaccination_id) REFERENCES vaccinations(vaccination_id) ON DELETE SET NULL
);

-- Login tokens for the Little Paws REST API (Postman or other apps). Only a hash of the token is saved.
CREATE TABLE api_tokens (
  token_id    INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  token_hash  CHAR(64) NOT NULL UNIQUE,
  expires_at  DATETIME NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- =====================================================================
-- Sample data (dates are relative to the day you import)
-- Logins: admin@littlepaws.test / Admin123!   owners: <name>@littlepaws.test / Owner123!
-- =====================================================================

INSERT INTO users (user_id, full_name, email, password, role) VALUES
 (1, 'Clinic Admin',      'littlepawsclinicph@gmail.com', '$2y$10$RryluvsLfhDRPio6hc.RO.6km05Om0rBXq12epwDsSNCQiAVfgL/6', 'admin'),
 (2, 'Shelo Resaba',      'resabashelo@gmail.com', '$2y$10$ze/.4sL78EH5NCsyhHv6L./H087suGIs8KKe0sYfIMJEp/NpvxuxS', 'owner'),
 (3, 'Abbygael Almadin',  'almadinabby@gmail.com',  '$2y$10$ze/.4sL78EH5NCsyhHv6L./H087suGIs8KKe0sYfIMJEp/NpvxuxS', 'owner'),
 (4, 'Chico-Sai Bas',     'baschicosci@gmail.com', '$2y$10$ze/.4sL78EH5NCsyhHv6L./H087suGIs8KKe0sYfIMJEp/NpvxuxS', 'owner'),
 (5, 'Kaye Mallonga',     'krystalkayem@gmail.com',  '$2y$10$ze/.4sL78EH5NCsyhHv6L./H087suGIs8KKe0sYfIMJEp/NpvxuxS', 'owner');

INSERT INTO pets (pet_id, owner_id, name, species, breed, age, weight_kg, photo) VALUES
 (1, 2, 'Tofu',      'cat', 'Siamese',            2, 4.50,  'uploads/pets/tofu.png'),
 (2, 2, 'Maya',      'cat', 'Himalayan',         1, 4.60,  'uploads/pets/maya.png'),
 (3, 2, 'Lia',       'cat', 'Siamese',            2, 3.50,  'uploads/pets/lia.png'),
 (4, 2, 'Summer',    'cat', 'British Short Hair', 0.5, 1.50,  'uploads/pets/summer.png'),
 (5, 3, 'Toby',      'dog', 'Belgian Malinois',   1, 20.00, 'uploads/pets/toby.jpg'),
 (6, 3, 'Lyca',      'dog', 'Shih Tzu',           2, 6.00,  NULL),
 (7, 3, 'Kuku',      'dog', 'Beagle',             5, 11.00, NULL),
 (8, 4, 'Nigs',      'cat', 'Puspin',             2, 4.20,  NULL),
 (9, 5, 'Jefferson', 'dog', 'Labrador Retriever', 4, 28.00, NULL);

INSERT INTO vets (vet_id, full_name, specialization, email, is_active) VALUES
 (1, 'Dr. Liza Ramos',  'General practice',  'marierosales97@gmail.com',  TRUE),
 (2, 'Dr. Paolo Reyes', 'Internal medicine', 'marierosales97@gmail.com', TRUE),
 (3, 'Dr. Jen Tan',     'Surgery',           'marierosales97@gmail.com',   TRUE),
 (4, 'Dr. Mike Villa',  'General practice',  'marierosales97@gmail.com',  FALSE);

INSERT INTO appointments (appointment_id, pet_id, vet_id, appt_type, reason, appt_date, slot_time, status, cancel_reason, cancelled_by) VALUES
 -- Shelo's cats
 (1, 2, 1, 'vaccination',  'Anti-rabies shot',        DATE_ADD(CURDATE(), INTERVAL 1 DAY),  '10:00:00', 'Confirmed', NULL, NULL),
 (2, 1, 1, 'checkup',      'Deworming',               DATE_ADD(CURDATE(), INTERVAL 2 DAY),  '11:00:00', 'Confirmed', NULL, NULL),
 (3, 3, 3, 'checkup',      'Yearly checkup',          DATE_ADD(CURDATE(), INTERVAL 3 DAY),  '15:00:00', 'Pending', NULL, NULL),
 (4, 4, 2, 'consultation', 'Sneezing for three days', DATE_ADD(CURDATE(), INTERVAL 4 DAY),  '14:00:00', 'Pending', NULL, NULL),
 (5, 2, 1, 'checkup',      'Yearly checkup',          DATE_SUB(CURDATE(), INTERVAL 80 DAY), '09:00:00', 'Completed', NULL, NULL),
 -- Other owners
 (6, 5, 1, 'vaccination',  '5-in-1 booster',          CURDATE(),                            '09:00:00', 'Completed', NULL, NULL),
 (7, 8, 2, 'consultation', 'Not eating since yesterday', CURDATE(),                         '11:00:00', 'Confirmed', NULL, NULL),
 (8, 9, 3, 'surgery',      'Scheduled neutering',     CURDATE(),                            '13:00:00', 'Pending', NULL, NULL),
 (9, 6, 1, 'checkup',      'Itchy skin',              DATE_ADD(CURDATE(), INTERVAL 1 DAY),  '09:00:00', 'Pending', NULL, NULL),
 (10, 7, 2, 'consultation','Limping on left leg',     DATE_SUB(CURDATE(), INTERVAL 5 DAY),  '14:00:00', 'Cancelled', 'Owner had a schedule conflict', 'owner'),
 (11, 3, 2, 'vaccination', '4-in-1 booster',          DATE_ADD(CURDATE(), INTERVAL 6 DAY),  '10:00:00', 'Cancelled', 'Dr. Paolo Reyes is not available on this date (Seminar)', 'admin');

-- Dr. Paolo Reyes is away for a seminar, so no booking is allowed on these dates
INSERT INTO vet_unavailability (vet_id, start_date, end_date, reason) VALUES
 (2, DATE_ADD(CURDATE(), INTERVAL 6 DAY), DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'Seminar');

INSERT INTO visit_records (appointment_id, diagnosis, treatment, prescription, medicines_given) VALUES
 (5, 'Healthy, due for booster', '4-in-1 booster given', 'None', '4-in-1 vaccine (cat) x 1'),
 (6, 'Healthy',                  '5-in-1 booster given', 'None', '5-in-1 vaccine (dog) x 1');

INSERT INTO vaccinations (pet_id, vaccine_name, date_given, next_due_date) VALUES
 (2, 'Anti-rabies',  DATE_SUB(CURDATE(), INTERVAL 360 DAY), DATE_ADD(CURDATE(), INTERVAL 5 DAY)),
 (2, '4-in-1 (cat)', DATE_SUB(CURDATE(), INTERVAL 80 DAY),  DATE_ADD(CURDATE(), INTERVAL 285 DAY)),
 (3, '4-in-1 (cat)', DATE_SUB(CURDATE(), INTERVAL 340 DAY), DATE_ADD(CURDATE(), INTERVAL 25 DAY)),
 (5, '5-in-1 (dog)', CURDATE(),                             DATE_ADD(CURDATE(), INTERVAL 365 DAY)),
 (9, 'Anti-rabies',  DATE_SUB(CURDATE(), INTERVAL 200 DAY), DATE_ADD(CURDATE(), INTERVAL 165 DAY));

INSERT INTO inventory_items (name, category, stock, low_stock_level, expiry_date) VALUES
 ('Amoxicillin 250 mg',   'medicine', 40, 20, DATE_ADD(CURDATE(), INTERVAL 19 DAY)),
 ('Anti-rabies vaccine',  'vaccine',  3,  10, DATE_ADD(CURDATE(), INTERVAL 210 DAY)),
 ('4-in-1 vaccine (cat)', 'vaccine',  18, 10, DATE_ADD(CURDATE(), INTERVAL 150 DAY)),
 ('5-in-1 vaccine (dog)', 'vaccine',  23, 10, DATE_ADD(CURDATE(), INTERVAL 120 DAY)),
 ('Deworming tablets',    'medicine', 60, 20, DATE_ADD(CURDATE(), INTERVAL 27 DAY)),
 ('Antihistamine syrup',  'medicine', 25, 10, DATE_ADD(CURDATE(), INTERVAL 300 DAY)),
 ('Syringes 3 mL',        'supply',   8,  20, NULL),
 ('Cotton balls (pack)',  'supply',   35, 10, NULL);

-- Opening stock, so every item has a history in stock_movements
INSERT INTO stock_movements (item_id, direction, quantity, reason, created_by)
SELECT item_id, 'in', stock, 'Opening stock', 1 FROM inventory_items WHERE stock > 0;

-- Starter breed lists. They are replaced by TheDogAPI / TheCatAPI the first time an owner adds a pet.
INSERT INTO breed_cache (species, name, fetched_at) VALUES
 ('dog', 'Aspin', '2000-01-01'), ('dog', 'Beagle', '2000-01-01'), ('dog', 'Chihuahua', '2000-01-01'),
 ('dog', 'Dachshund', '2000-01-01'), ('dog', 'French Bulldog', '2000-01-01'), ('dog', 'German Shepherd Dog', '2000-01-01'),
 ('dog', 'Golden Retriever', '2000-01-01'), ('dog', 'Labrador Retriever', '2000-01-01'), ('dog', 'Pomeranian', '2000-01-01'),
 ('dog', 'Pug', '2000-01-01'), ('dog', 'Shih Tzu', '2000-01-01'), ('dog', 'Siberian Husky', '2000-01-01'),
 ('cat', 'Puspin', '2000-01-01'), ('cat', 'Bengal', '2000-01-01'), ('cat', 'British Shorthair', '2000-01-01'),
 ('cat', 'Maine Coon', '2000-01-01'), ('cat', 'Persian', '2000-01-01'), ('cat', 'Ragdoll', '2000-01-01'),
 ('cat', 'Russian Blue', '2000-01-01'), ('cat', 'Scottish Fold', '2000-01-01'), ('cat', 'Siamese', '2000-01-01');
