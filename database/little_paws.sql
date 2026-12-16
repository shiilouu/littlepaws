DROP DATABASE IF EXISTS little_paws;
CREATE DATABASE little_paws CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE little_paws;

-- Pet owners and the clinic admin/vet (FR-01, FR-02)
CREATE TABLE users (
  user_id    INT AUTO_INCREMENT PRIMARY KEY,
  full_name  VARCHAR(100) NOT NULL,
  email      VARCHAR(150) NOT NULL UNIQUE,
  password   VARCHAR(255) NOT NULL,              -- hashed with password_hash()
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
  weight_kg  DECIMAL(5,2) NOT NULL,
  photo      VARCHAR(255) NULL,                  -- file path, not the image itself
  FOREIGN KEY (owner_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- Vets; inactive vets stay for history but cannot be booked (FR-20)
CREATE TABLE vets (
  vet_id          INT AUTO_INCREMENT PRIMARY KEY,
  full_name       VARCHAR(100) NOT NULL,
  specialization  VARCHAR(100) NULL,
  is_active       BOOLEAN NOT NULL DEFAULT TRUE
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
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (pet_id) REFERENCES pets(pet_id) ON DELETE CASCADE,
  FOREIGN KEY (vet_id) REFERENCES vets(vet_id)
);

-- Visit record of an appointment (FR-09, FR-13)
CREATE TABLE visit_records (
  record_id        INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  appointment_id   INT NOT NULL UNIQUE,
  diagnosis        TEXT,
  treatment        TEXT NULL,
  prescription     TEXT NULL,
  medicines_given  VARCHAR(255) NULL,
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
  stock            INT UNSIGNED   DEFAULT 0 NOT NULL,   -- cannot go below zero
  low_stock_level  INT UNSIGNED   DEFAULT 10 NOT NULL,
  expiry_date      DATE NULL
);

INSERT INTO users (user_id, full_name, email, password, role) VALUES
 (1, 'Clinic Admin',      'admin@littlepaws.test', '$2y$10$RryluvsLfhDRPio6hc.RO.6km05Om0rBXq12epwDsSNCQiAVfgL/6', 'admin'),
 (2, 'Shelo Resaba',      'shelo@littlepaws.test', '$2y$10$ze/.4sL78EH5NCsyhHv6L./H087suGIs8KKe0sYfIMJEp/NpvxuxS', 'owner'),
 (3, 'Abbygael Almadin',  'abby@littlepaws.test',  '$2y$10$ze/.4sL78EH5NCsyhHv6L./H087suGIs8KKe0sYfIMJEp/NpvxuxS', 'owner'),
 (4, 'Chico-Sai Bas',     'chico@littlepaws.test', '$2y$10$ze/.4sL78EH5NCsyhHv6L./H087suGIs8KKe0sYfIMJEp/NpvxuxS', 'owner'),
 (5, 'Kaye Mallonga',     'kaye@littlepaws.test',  '$2y$10$ze/.4sL78EH5NCsyhHv6L./H087suGIs8KKe0sYfIMJEp/NpvxuxS', 'owner');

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

INSERT INTO vets (vet_id, full_name, specialization, is_active) VALUES
 (1, 'Dr. Liza Ramos',  'General practice',  TRUE),
 (2, 'Dr. Paolo Reyes', 'Internal medicine', TRUE),
 (3, 'Dr. Jen Tan',     'Surgery',           TRUE),
 (4, 'Dr. Mike Villa',  'General practice',  FALSE);

INSERT INTO appointments (appointment_id, pet_id, vet_id, appt_type, reason, appt_date, slot_time, status) VALUES
 -- Shelo's cats
 (1, 2, 1, 'vaccination',  'Anti-rabies shot',        DATE_ADD(CURDATE(), INTERVAL 1 DAY),  '10:00:00', 'Confirmed'),
 (2, 1, 1, 'checkup',      'Deworming',               DATE_ADD(CURDATE(), INTERVAL 2 DAY),  '11:00:00', 'Confirmed'),
 (3, 3, 3, 'checkup',      'Yearly checkup',          DATE_ADD(CURDATE(), INTERVAL 3 DAY),  '15:00:00', 'Pending'),
 (4, 4, 2, 'consultation', 'Sneezing for three days', DATE_ADD(CURDATE(), INTERVAL 4 DAY),  '14:00:00', 'Pending'),
 (5, 2, 1, 'checkup',      'Yearly checkup',          DATE_SUB(CURDATE(), INTERVAL 80 DAY), '09:00:00', 'Completed'),
 -- Other owners
 (6, 5, 1, 'vaccination',  '5-in-1 booster',          CURDATE(),                            '09:00:00', 'Completed'),
 (7, 8, 2, 'consultation', 'Not eating since yesterday', CURDATE(),                         '11:00:00', 'Confirmed'),
 (8, 9, 3, 'surgery',      'Scheduled neutering',     CURDATE(),                            '13:00:00', 'Pending'),
 (9, 6, 1, 'checkup',      'Itchy skin',              DATE_ADD(CURDATE(), INTERVAL 1 DAY),  '09:00:00', 'Pending'),
 (10, 7, 2, 'consultation','Limping on left leg',     DATE_SUB(CURDATE(), INTERVAL 5 DAY),  '14:00:00', 'Cancelled');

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
