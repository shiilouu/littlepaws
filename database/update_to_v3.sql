-- Little Paws: adds everything from update v2 and v3 to your existing database, without deleting data.
-- Safe to run on the basic database or on one that already has v2: parts that already exist are skipped.
-- phpMyAdmin > little_paws > SQL tab > paste > Go.

USE little_paws;

-- v2: cancellation reason, vet email, vet days off
ALTER TABLE appointments
  ADD COLUMN IF NOT EXISTS cancel_reason VARCHAR(255) NULL AFTER status,
  ADD COLUMN IF NOT EXISTS cancelled_by ENUM('owner', 'admin') NULL AFTER cancel_reason;

ALTER TABLE vets
  ADD COLUMN IF NOT EXISTS email VARCHAR(150) NULL AFTER specialization;

CREATE TABLE IF NOT EXISTS vet_unavailability (
  unavailability_id  INT AUTO_INCREMENT PRIMARY KEY,
  vet_id             INT NOT NULL,
  start_date         DATE NOT NULL,
  end_date           DATE NOT NULL,
  reason             VARCHAR(255) NULL,
  FOREIGN KEY (vet_id) REFERENCES vets(vet_id) ON DELETE CASCADE
);

UPDATE vets SET email = 'liza@littlepaws.test'  WHERE full_name = 'Dr. Liza Ramos'  AND email IS NULL;
UPDATE vets SET email = 'paolo@littlepaws.test' WHERE full_name = 'Dr. Paolo Reyes' AND email IS NULL;
UPDATE vets SET email = 'jen@littlepaws.test'   WHERE full_name = 'Dr. Jen Tan'     AND email IS NULL;
UPDATE vets SET email = 'mike@littlepaws.test'  WHERE full_name = 'Dr. Mike Villa'  AND email IS NULL;

-- v3: Google Sign-In, stock history, breed cache, email logs, REST API tokens
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS google_id VARCHAR(100) NULL UNIQUE AFTER password;

-- Every stock change: deliveries in, medicines given or sold out, expired items out (FR-11, FR-13)
CREATE TABLE IF NOT EXISTS stock_movements (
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
CREATE TABLE IF NOT EXISTS breed_cache (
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
CREATE TABLE IF NOT EXISTS email_logs (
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
CREATE TABLE IF NOT EXISTS api_tokens (
  token_id    INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  token_hash  CHAR(64) NOT NULL UNIQUE,
  expires_at  DATETIME NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- Opening stock for items that have no history yet
INSERT INTO stock_movements (item_id, direction, quantity, reason, created_by)
SELECT i.item_id, 'in', i.stock, 'Opening stock', (SELECT MIN(user_id) FROM users WHERE role = 'admin')
  FROM inventory_items i
 WHERE i.stock > 0 AND NOT EXISTS (SELECT 1 FROM stock_movements m WHERE m.item_id = i.item_id);

-- Starter breed lists (replaced by TheDogAPI / TheCatAPI the first time an owner adds a pet)
INSERT IGNORE INTO breed_cache (species, name, fetched_at) VALUES
('dog', 'Aspin', '2000-01-01'), ('dog', 'Beagle', '2000-01-01'), ('dog', 'Chihuahua', '2000-01-01'),
 ('dog', 'Dachshund', '2000-01-01'), ('dog', 'French Bulldog', '2000-01-01'), ('dog', 'German Shepherd Dog', '2000-01-01'),
 ('dog', 'Golden Retriever', '2000-01-01'), ('dog', 'Labrador Retriever', '2000-01-01'), ('dog', 'Pomeranian', '2000-01-01'),
 ('dog', 'Pug', '2000-01-01'), ('dog', 'Shih Tzu', '2000-01-01'), ('dog', 'Siberian Husky', '2000-01-01'),
 ('cat', 'Puspin', '2000-01-01'), ('cat', 'Bengal', '2000-01-01'), ('cat', 'British Shorthair', '2000-01-01'),
 ('cat', 'Maine Coon', '2000-01-01'), ('cat', 'Persian', '2000-01-01'), ('cat', 'Ragdoll', '2000-01-01'),
 ('cat', 'Russian Blue', '2000-01-01'), ('cat', 'Scottish Fold', '2000-01-01'), ('cat', 'Siamese', '2000-01-01');

-- Weight is optional on the Add Pet form, so it must allow NULL (an empty weight would stop the save otherwise)
ALTER TABLE pets MODIFY weight_kg DECIMAL(5,2) NULL;
