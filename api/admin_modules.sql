ALTER TABLE clients
  ADD COLUMN IF NOT EXISTS is_active TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS profile_picture VARCHAR(500) NOT NULL DEFAULT '';

UPDATE access_requests SET account_type='admin' WHERE account_type='head';
UPDATE access_requests SET status='pending' WHERE status='forwarded';
UPDATE admin_users SET role='admin' WHERE role='head';

ALTER TABLE access_requests
  MODIFY account_type ENUM('client','admin','staff','veterinarian') NOT NULL,
  MODIFY status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  ADD COLUMN IF NOT EXISTS review_note VARCHAR(500) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS forwarded_by BIGINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS forwarded_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS email_verification_token_hash CHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS email_verification_expires_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS email_verified_at DATETIME NULL,
  ADD INDEX IF NOT EXISTS idx_access_request_verification_token (email_verification_token_hash);

UPDATE access_requests
SET email_verified_at = COALESCE(reviewed_at, created_at)
WHERE email_verified_at IS NULL AND email_verification_token_hash IS NULL;

ALTER TABLE admin_users
  MODIFY role ENUM('super_admin','admin','staff','veterinarian') NOT NULL;

CREATE TABLE IF NOT EXISTS pets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  species VARCHAR(80) NOT NULL,
  breed VARCHAR(120) NOT NULL DEFAULT '',
  age_years DECIMAL(4,1) NULL,
  sex ENUM('male','female','unknown') NOT NULL DEFAULT 'unknown',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pets_owner (owner_id),
  CONSTRAINT fk_pets_owner FOREIGN KEY (owner_id) REFERENCES clients(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE pets
  ADD COLUMN IF NOT EXISTS birthday DATE NULL,
  ADD COLUMN IF NOT EXISTS weight_kg DECIMAL(6,2) NULL,
  ADD COLUMN IF NOT EXISTS color VARCHAR(80) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS pet_picture_url VARCHAR(500) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS qr_token CHAR(64) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS description TEXT NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS allergies VARCHAR(1000) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS existing_conditions VARCHAR(1000) NOT NULL DEFAULT '';

CREATE TABLE IF NOT EXISTS veterinarian_profiles (
  admin_user_id BIGINT UNSIGNED NOT NULL,
  specialization VARCHAR(160) NOT NULL DEFAULT '',
  contact_number VARCHAR(40) NOT NULL DEFAULT '',
  availability_schedule VARCHAR(500) NOT NULL DEFAULT '',
  license_number VARCHAR(80) NOT NULL DEFAULT '',
  clinic_position VARCHAR(120) NOT NULL DEFAULT 'Veterinarian',
  profile_picture VARCHAR(500) NOT NULL DEFAULT '',
  employment_status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (admin_user_id),
  CONSTRAINT fk_vet_profile_user FOREIGN KEY (admin_user_id) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE veterinarian_profiles
  ADD COLUMN IF NOT EXISTS license_number VARCHAR(80) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS clinic_position VARCHAR(120) NOT NULL DEFAULT 'Veterinarian',
  ADD COLUMN IF NOT EXISTS profile_picture VARCHAR(500) NOT NULL DEFAULT '';

CREATE TABLE IF NOT EXISTS veterinarian_unavailability (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  veterinarian_id BIGINT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  reason VARCHAR(500) NOT NULL DEFAULT '',
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_vet_unavailability_window (veterinarian_id,starts_at,ends_at),
  CONSTRAINT fk_vet_unavailability_user FOREIGN KEY (veterinarian_id) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_vet_unavailability_creator FOREIGN KEY (created_by) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_profiles (
  admin_user_id BIGINT UNSIGNED NOT NULL,
  employee_code VARCHAR(40) NOT NULL DEFAULT '',
  position VARCHAR(120) NOT NULL DEFAULT '',
  department VARCHAR(120) NOT NULL DEFAULT '',
  contact_number VARCHAR(40) NOT NULL DEFAULT '',
  address VARCHAR(250) NOT NULL DEFAULT '',
  profile_picture VARCHAR(500) NOT NULL DEFAULT '',
  responsibilities VARCHAR(1000) NOT NULL DEFAULT '',
  work_schedule VARCHAR(500) NOT NULL DEFAULT '',
  attendance_summary VARCHAR(500) NOT NULL DEFAULT '',
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (admin_user_id),
  UNIQUE KEY uq_staff_employee_code (employee_code),
  CONSTRAINT fk_staff_profile_user FOREIGN KEY (admin_user_id) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE staff_profiles
  ADD COLUMN IF NOT EXISTS address VARCHAR(250) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS profile_picture VARCHAR(500) NOT NULL DEFAULT '';

CREATE TABLE IF NOT EXISTS services (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  service_name VARCHAR(160) NOT NULL,
  category VARCHAR(100) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0,
  duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  is_available TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_services_name (service_name),
  KEY idx_services_available (is_available)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_proposals (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proposal_type ENUM('new_service','price_change') NOT NULL,
  service_id BIGINT UNSIGNED NULL,
  service_name VARCHAR(160) NOT NULL DEFAULT '',
  category VARCHAR(100) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  proposed_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  proposed_by BIGINT UNSIGNED NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  review_note VARCHAR(500) NOT NULL DEFAULT '',
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_service_proposals_status (status,created_at),
  CONSTRAINT fk_service_proposal_service FOREIGN KEY (service_id) REFERENCES services(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_service_proposal_author FOREIGN KEY (proposed_by) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_service_proposal_reviewer FOREIGN KEY (reviewed_by) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS appointments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  client_id BIGINT UNSIGNED NOT NULL,
  pet_id BIGINT UNSIGNED NOT NULL,
  veterinarian_id BIGINT UNSIGNED NULL,
  service_id BIGINT UNSIGNED NULL,
  appointment_at DATETIME NOT NULL,
  status ENUM('pending','approved','rejected','completed','cancelled') NOT NULL DEFAULT 'pending',
  notes VARCHAR(1000) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_appointments_client (client_id),
  KEY idx_appointments_pet (pet_id),
  KEY idx_appointments_vet_date (veterinarian_id, appointment_at),
  KEY idx_appointments_status_date (status, appointment_at),
  CONSTRAINT fk_appointments_client FOREIGN KEY (client_id) REFERENCES clients(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_appointments_pet FOREIGN KEY (pet_id) REFERENCES pets(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_appointments_vet FOREIGN KEY (veterinarian_id) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_appointments_service FOREIGN KEY (service_id) REFERENCES services(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE appointments
  ADD COLUMN IF NOT EXISTS reason_for_visit VARCHAR(300) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS pet_condition TEXT NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS triage_level ENUM('red','yellow','green') NOT NULL DEFAULT 'green',
  ADD KEY IF NOT EXISTS idx_appointments_priority (triage_level,status,appointment_at);

UPDATE pets SET qr_token=SHA2(CONCAT(id,UUID(),RAND()),256) WHERE qr_token='';
ALTER TABLE pets ADD UNIQUE KEY IF NOT EXISTS uq_pets_qr_token (qr_token);

CREATE TABLE IF NOT EXISTS appointment_scheduler_lock (
  lock_id TINYINT UNSIGNED NOT NULL,
  PRIMARY KEY (lock_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO appointment_scheduler_lock (lock_id) VALUES (1);

CREATE TABLE IF NOT EXISTS pet_triage_assessments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  client_id BIGINT UNSIGNED NOT NULL,
  pet_id BIGINT UNSIGNED NOT NULL,
  appointment_id BIGINT UNSIGNED NULL,
  classification ENUM('red','yellow','green') NOT NULL,
  symptoms TEXT NOT NULL,
  selected_flags TEXT NOT NULL,
  recommendation VARCHAR(1000) NOT NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_triage_priority (classification,reviewed_at,created_at),
  KEY idx_triage_client_pet (client_id,pet_id,created_at),
  CONSTRAINT fk_triage_client FOREIGN KEY (client_id) REFERENCES clients(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_triage_pet FOREIGN KEY (pet_id) REFERENCES pets(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_triage_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_triage_reviewer FOREIGN KEY (reviewed_by) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS patient_queue_counters (
  queue_date DATE NOT NULL,
  last_number INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (queue_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS patient_checkins (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  appointment_id BIGINT UNSIGNED NOT NULL,
  queue_date DATE NOT NULL,
  queue_number INT UNSIGNED NOT NULL,
  checked_in_by BIGINT UNSIGNED NOT NULL,
  checked_in_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  consultation_status ENUM('waiting','in_consultation','completed') NOT NULL DEFAULT 'waiting',
  checked_out_by BIGINT UNSIGNED NULL,
  checked_out_at DATETIME NULL,
  notes VARCHAR(500) NOT NULL DEFAULT '',
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_patient_checkin_appointment (appointment_id),
  UNIQUE KEY uq_patient_queue_number (queue_date,queue_number),
  KEY idx_patient_checkin_queue (queue_date,consultation_status,queue_number),
  CONSTRAINT fk_patient_checkin_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_patient_checkin_creator FOREIGN KEY (checked_in_by) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_patient_checkout_creator FOREIGN KEY (checked_out_by) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reservations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  client_id BIGINT UNSIGNED NOT NULL,
  pet_id BIGINT UNSIGNED NOT NULL,
  service_id BIGINT UNSIGNED NOT NULL,
  reservation_at DATETIME NOT NULL,
  status ENUM('pending','approved','rejected','completed','cancelled') NOT NULL DEFAULT 'pending',
  notes VARCHAR(1000) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reservations_client (client_id),
  KEY idx_reservations_service_date (service_id, reservation_at),
  KEY idx_reservations_status_date (status, reservation_at),
  CONSTRAINT fk_reservations_client FOREIGN KEY (client_id) REFERENCES clients(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_reservations_pet FOREIGN KEY (pet_id) REFERENCES pets(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_reservations_service FOREIGN KEY (service_id) REFERENCES services(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE reservations
  ADD COLUMN IF NOT EXISTS service_price DECIMAL(10,2) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS client_reschedule_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  appointment_id BIGINT UNSIGNED NOT NULL,
  client_id BIGINT UNSIGNED NOT NULL,
  requested_at DATETIME NOT NULL,
  reason VARCHAR(1000) NOT NULL DEFAULT '',
  review_note VARCHAR(500) NOT NULL DEFAULT '',
  status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reschedule_client_status (client_id,status,created_at),
  KEY idx_reschedule_appointment_status (appointment_id,status),
  CONSTRAINT fk_reschedule_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_reschedule_client FOREIGN KEY (client_id) REFERENCES clients(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_reschedule_reviewer FOREIGN KEY (reviewed_by) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE client_reschedule_requests
  ADD COLUMN IF NOT EXISTS review_note VARCHAR(500) NOT NULL DEFAULT '';

CREATE TABLE IF NOT EXISTS payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  client_id BIGINT UNSIGNED NOT NULL,
  appointment_id BIGINT UNSIGNED NULL,
  reservation_id BIGINT UNSIGNED NULL,
  pet_id BIGINT UNSIGNED NULL,
  service_id BIGINT UNSIGNED NULL,
  service_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  additional_charges DECIMAL(10,2) NOT NULL DEFAULT 0,
  amount DECIMAL(10,2) NOT NULL,
  payment_method ENUM('cash','gcash','bank_transfer','card','other') NOT NULL DEFAULT 'cash',
  status ENUM('paid','unpaid') NOT NULL DEFAULT 'unpaid',
  paid_at DATETIME NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_payments_client (client_id),
  KEY idx_payments_status_date (status,paid_at),
  KEY idx_payments_method (payment_method),
  CONSTRAINT fk_payments_client FOREIGN KEY (client_id) REFERENCES clients(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_payments_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_payments_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_payments_admin FOREIGN KEY (created_by) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE payments
  ADD COLUMN IF NOT EXISTS pet_id BIGINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS service_id BIGINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS service_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS additional_charges DECIMAL(10,2) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS reference_number VARCHAR(120) NOT NULL DEFAULT '';

CREATE TABLE IF NOT EXISTS medical_records (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pet_id BIGINT UNSIGNED NOT NULL,
  veterinarian_id BIGINT UNSIGNED NOT NULL,
  consultation_at DATETIME NOT NULL,
  diagnosis TEXT NOT NULL,
  treatment TEXT NOT NULL,
  prescribed_medication TEXT NOT NULL,
  vaccination_history TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_medical_records_pet_date (pet_id, consultation_at),
  KEY idx_medical_records_vet (veterinarian_id),
  CONSTRAINT fk_medical_records_pet FOREIGN KEY (pet_id) REFERENCES pets(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_medical_records_vet FOREIGN KEY (veterinarian_id) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clinical_consultations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  appointment_id BIGINT UNSIGNED NULL,
  checkin_id BIGINT UNSIGNED NULL,
  pet_id BIGINT UNSIGNED NOT NULL,
  veterinarian_id BIGINT UNSIGNED NOT NULL,
  consultation_at DATETIME NOT NULL,
  chief_complaint VARCHAR(500) NOT NULL DEFAULT '',
  presenting_symptoms TEXT NOT NULL,
  physical_examination TEXT NOT NULL,
  body_temperature DECIMAL(4,1) NULL,
  weight_kg DECIMAL(6,2) NULL,
  heart_rate SMALLINT UNSIGNED NULL,
  respiratory_rate SMALLINT UNSIGNED NULL,
  examination_findings TEXT NOT NULL,
  consultation_notes TEXT NOT NULL,
  status ENUM('pending','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_clinical_consultation_checkin (checkin_id),
  KEY idx_clinical_consultation_vet_date (veterinarian_id,consultation_at),
  KEY idx_clinical_consultation_pet_date (pet_id,consultation_at),
  KEY idx_clinical_consultation_status (veterinarian_id,status),
  CONSTRAINT fk_clinical_consultation_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_clinical_consultation_checkin FOREIGN KEY (checkin_id) REFERENCES patient_checkins(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_clinical_consultation_pet FOREIGN KEY (pet_id) REFERENCES pets(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_clinical_consultation_vet FOREIGN KEY (veterinarian_id) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clinical_diagnoses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  consultation_id BIGINT UNSIGNED NOT NULL,
  veterinarian_id BIGINT UNSIGNED NOT NULL,
  diagnosis_date DATETIME NOT NULL,
  chief_complaint VARCHAR(500) NOT NULL DEFAULT '',
  clinical_findings TEXT NOT NULL,
  diagnosis_name VARCHAR(180) NOT NULL,
  diagnosis_description TEXT NOT NULL,
  disease_category VARCHAR(120) NOT NULL DEFAULT '',
  severity ENUM('unspecified','mild','moderate','severe','critical') NOT NULL DEFAULT 'unspecified',
  diagnostic_notes TEXT NOT NULL,
  laboratory_results TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_clinical_diagnosis_consultation (consultation_id),
  KEY idx_clinical_diagnosis_vet_date (veterinarian_id,diagnosis_date),
  CONSTRAINT fk_clinical_diagnosis_consultation FOREIGN KEY (consultation_id) REFERENCES clinical_consultations(id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_clinical_diagnosis_vet FOREIGN KEY (veterinarian_id) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clinical_treatments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  consultation_id BIGINT UNSIGNED NOT NULL,
  diagnosis_id BIGINT UNSIGNED NULL,
  veterinarian_id BIGINT UNSIGNED NOT NULL,
  treatment_date DATETIME NOT NULL,
  treatment_type VARCHAR(120) NOT NULL,
  treatment_description TEXT NOT NULL,
  medical_procedures TEXT NOT NULL,
  medication_administered VARCHAR(500) NOT NULL DEFAULT '',
  dosage VARCHAR(120) NOT NULL DEFAULT '',
  treatment_instructions TEXT NOT NULL,
  treatment_progress TEXT NOT NULL,
  treatment_status ENUM('planned','in_progress','completed','cancelled') NOT NULL DEFAULT 'planned',
  next_treatment_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_clinical_treatment_consultation (consultation_id),
  KEY idx_clinical_treatment_vet_status (veterinarian_id,treatment_status,next_treatment_at),
  CONSTRAINT fk_clinical_treatment_consultation FOREIGN KEY (consultation_id) REFERENCES clinical_consultations(id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_clinical_treatment_diagnosis FOREIGN KEY (diagnosis_id) REFERENCES clinical_diagnoses(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_clinical_treatment_vet FOREIGN KEY (veterinarian_id) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vaccination_records (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pet_id BIGINT UNSIGNED NOT NULL,
  consultation_id BIGINT UNSIGNED NULL,
  veterinarian_id BIGINT UNSIGNED NOT NULL,
  vaccine_name VARCHAR(180) NOT NULL,
  vaccine_type VARCHAR(120) NOT NULL DEFAULT '',
  vaccination_date DATE NOT NULL,
  dosage VARCHAR(120) NOT NULL DEFAULT '',
  lot_number VARCHAR(120) NOT NULL DEFAULT '',
  administered_by VARCHAR(120) NOT NULL DEFAULT '',
  next_vaccination_date DATE NULL,
  vaccination_status ENUM('scheduled','administered','cancelled') NOT NULL DEFAULT 'administered',
  notes TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_vaccination_pet_date (pet_id,vaccination_date),
  KEY idx_vaccination_vet_next (veterinarian_id,next_vaccination_date,vaccination_status),
  CONSTRAINT fk_vaccination_pet FOREIGN KEY (pet_id) REFERENCES pets(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_vaccination_consultation FOREIGN KEY (consultation_id) REFERENCES clinical_consultations(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_vaccination_vet FOREIGN KEY (veterinarian_id) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prescriptions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pet_id BIGINT UNSIGNED NOT NULL,
  consultation_id BIGINT UNSIGNED NULL,
  veterinarian_id BIGINT UNSIGNED NOT NULL,
  medication_name VARCHAR(180) NOT NULL,
  medication_type VARCHAR(120) NOT NULL DEFAULT '',
  dosage VARCHAR(120) NOT NULL,
  frequency VARCHAR(120) NOT NULL,
  duration VARCHAR(120) NOT NULL,
  quantity VARCHAR(80) NOT NULL DEFAULT '',
  administration_instructions TEXT NOT NULL,
  prescription_date DATE NOT NULL,
  prescription_status ENUM('issued','completed','cancelled') NOT NULL DEFAULT 'issued',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_prescription_pet_date (pet_id,prescription_date),
  KEY idx_prescription_vet_status (veterinarian_id,prescription_status),
  CONSTRAINT fk_prescription_pet FOREIGN KEY (pet_id) REFERENCES pets(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_prescription_consultation FOREIGN KEY (consultation_id) REFERENCES clinical_consultations(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_prescription_vet FOREIGN KEY (veterinarian_id) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS medical_certificates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pet_id BIGINT UNSIGNED NOT NULL,
  consultation_id BIGINT UNSIGNED NULL,
  veterinarian_id BIGINT UNSIGNED NOT NULL,
  certificate_type VARCHAR(120) NOT NULL,
  examination_date DATE NOT NULL,
  medical_findings TEXT NOT NULL,
  diagnosis TEXT NOT NULL,
  vaccination_status VARCHAR(180) NOT NULL DEFAULT '',
  certificate_date DATE NOT NULL,
  certificate_remarks TEXT NOT NULL,
  certificate_status ENUM('issued','revoked') NOT NULL DEFAULT 'issued',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_certificate_pet_date (pet_id,certificate_date),
  KEY idx_certificate_vet_date (veterinarian_id,certificate_date),
  CONSTRAINT fk_certificate_pet FOREIGN KEY (pet_id) REFERENCES pets(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_certificate_consultation FOREIGN KEY (consultation_id) REFERENCES clinical_consultations(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_certificate_vet FOREIGN KEY (veterinarian_id) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS follow_up_records (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pet_id BIGINT UNSIGNED NOT NULL,
  consultation_id BIGINT UNSIGNED NULL,
  veterinarian_id BIGINT UNSIGNED NOT NULL,
  previous_diagnosis TEXT NOT NULL,
  previous_treatment TEXT NOT NULL,
  follow_up_date DATETIME NOT NULL,
  follow_up_instructions TEXT NOT NULL,
  follow_up_status ENUM('pending','completed','cancelled') NOT NULL DEFAULT 'pending',
  patient_progress TEXT NOT NULL,
  completed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_follow_up_vet_date (veterinarian_id,follow_up_status,follow_up_date),
  KEY idx_follow_up_pet_date (pet_id,follow_up_date),
  CONSTRAINT fk_follow_up_pet FOREIGN KEY (pet_id) REFERENCES pets(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_follow_up_consultation FOREIGN KEY (consultation_id) REFERENCES clinical_consultations(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_follow_up_vet FOREIGN KEY (veterinarian_id) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clinic_notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  audience_role ENUM('all','client','admin','staff','veterinarian') NOT NULL DEFAULT 'all',
  recipient_client_id BIGINT UNSIGNED NULL,
  title VARCHAR(180) NOT NULL,
  message TEXT NOT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notifications_created (created_at),
  KEY idx_notifications_client (recipient_client_id),
  CONSTRAINT fk_notifications_admin FOREIGN KEY (created_by) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_notifications_client FOREIGN KEY (recipient_client_id) REFERENCES clients(id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE clinic_notifications
  ADD COLUMN IF NOT EXISTS recipient_client_id BIGINT UNSIGNED NULL;

UPDATE clinic_notifications SET audience_role='admin' WHERE audience_role='head';
ALTER TABLE clinic_notifications
  MODIFY audience_role ENUM('all','client','admin','staff','veterinarian') NOT NULL DEFAULT 'all';

CREATE TABLE IF NOT EXISTS client_notification_reads (
  client_id BIGINT UNSIGNED NOT NULL,
  notification_id BIGINT UNSIGNED NOT NULL,
  read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (client_id,notification_id),
  CONSTRAINT fk_client_notification_read_client FOREIGN KEY (client_id) REFERENCES clients(id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_client_notification_read_notification FOREIGN KEY (notification_id) REFERENCES clinic_notifications(id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS client_activity_notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  client_id BIGINT UNSIGNED NOT NULL,
  category VARCHAR(60) NOT NULL DEFAULT 'general',
  title VARCHAR(180) NOT NULL,
  message TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_client_activity_notification (client_id,read_at,created_at),
  CONSTRAINT fk_client_activity_notification_client FOREIGN KEY (client_id) REFERENCES clients(id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clinic_settings (
  setting_key VARCHAR(100) NOT NULL,
  setting_value TEXT NOT NULL,
  updated_by BIGINT UNSIGNED NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key),
  CONSTRAINT fk_settings_admin FOREIGN KEY (updated_by) REFERENCES admin_users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
  role_name ENUM('admin','staff','veterinarian','client') NOT NULL,
  module_key VARCHAR(80) NOT NULL,
  can_view TINYINT(1) NOT NULL DEFAULT 0,
  can_manage TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (role_name, module_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DELETE FROM role_permissions WHERE role_name='head';
ALTER TABLE role_permissions
  MODIFY role_name ENUM('admin','staff','veterinarian','client') NOT NULL;

INSERT IGNORE INTO role_permissions (role_name,module_key,can_view,can_manage)
SELECT roles.role_name, modules.module_key,
       CASE
         WHEN roles.role_name='admin' THEN 1
         WHEN roles.role_name='staff' AND modules.module_key IN
           ('dashboard','pet-records','appointment-management','reservation-management',
            'veterinarian-management','service-management','medical-records','notifications',
            'reports-analytics','financial-reports','pet-owner-management','patient-check-in',
            'veterinarian-schedule','my-profile') THEN 1
         WHEN roles.role_name='veterinarian' AND modules.module_key IN
           ('dashboard','appointment-management','pet-records','medical-records','notifications',
            'patient-check-in','veterinarian-schedule','my-profile') THEN 1
         ELSE 0
       END,
       CASE
         WHEN roles.role_name='admin' THEN 1
         WHEN roles.role_name='staff' AND modules.module_key IN
           ('pet-records','appointment-management','reservation-management','financial-reports',
            'pet-owner-management','patient-check-in','my-profile') THEN 1
         WHEN roles.role_name='veterinarian' AND modules.module_key='medical-records' THEN 1
         WHEN roles.role_name='veterinarian' AND modules.module_key='my-profile' THEN 1
         ELSE 0
       END
FROM (
  SELECT 'admin' AS role_name UNION ALL
  SELECT 'staff' UNION ALL SELECT 'veterinarian' UNION ALL SELECT 'client'
) roles
CROSS JOIN (
  SELECT 'dashboard' AS module_key UNION ALL SELECT 'user-approval' UNION ALL
  SELECT 'user-management' UNION ALL SELECT 'role-management' UNION ALL
  SELECT 'staff-management' UNION ALL SELECT 'appointment-monitoring' UNION ALL
  SELECT 'reservation-monitoring' UNION ALL SELECT 'pet-records-monitoring' UNION ALL
  SELECT 'pet-records' UNION ALL SELECT 'appointment-management' UNION ALL
  SELECT 'reservation-management' UNION ALL SELECT 'veterinarian-management' UNION ALL
  SELECT 'service-management' UNION ALL SELECT 'medical-records' UNION ALL
  SELECT 'notifications' UNION ALL SELECT 'reports-analytics' UNION ALL
  SELECT 'audit-logs' UNION ALL SELECT 'system-settings' UNION ALL SELECT 'financial-reports' UNION ALL
  SELECT 'pet-owner-management' UNION ALL SELECT 'patient-check-in' UNION ALL
  SELECT 'veterinarian-schedule' UNION ALL SELECT 'my-profile'
) modules;

UPDATE role_permissions SET can_view=1,can_manage=1
WHERE role_name='admin' AND module_key IN
  ('user-approval','staff-management','service-management','financial-reports','audit-logs','system-settings');
UPDATE role_permissions SET can_view=1,can_manage=1
WHERE role_name='staff' AND module_key='financial-reports';
UPDATE role_permissions SET can_view=1,can_manage=1
WHERE role_name='staff' AND module_key IN ('pet-owner-management','patient-check-in','my-profile');
UPDATE role_permissions SET can_view=1,can_manage=1
WHERE role_name='staff' AND module_key='notifications';
UPDATE role_permissions SET can_view=1,can_manage=0
WHERE role_name='staff' AND module_key='veterinarian-schedule';
UPDATE role_permissions SET can_view=1,can_manage=1
WHERE role_name='veterinarian' AND module_key IN ('my-profile','patient-check-in');
UPDATE role_permissions SET can_view=1,can_manage=0
WHERE role_name='veterinarian' AND module_key='veterinarian-schedule';

INSERT IGNORE INTO services (service_name, category, description, price, duration_minutes) VALUES
  ('General Consultation', 'Consultation', 'General veterinary consultation.', 0, 30),
  ('Vaccination', 'Preventive Care', 'Routine pet vaccination service.', 0, 30),
  ('Deworming', 'Preventive Care', 'Routine deworming service.', 0, 20),
  ('Grooming', 'Grooming', 'Basic pet grooming service.', 0, 60),
  ('Laboratory Examination', 'Diagnostics', 'Laboratory examination service.', 0, 45),
  ('Anti-Rabies Vaccination', 'Preventive Care', 'Anti-rabies vaccination service.', 0, 30);

INSERT IGNORE INTO clinic_settings (setting_key, setting_value) VALUES
  ('clinic_name', 'NVP ANIMAL CLINIC'),
  ('clinic_address', '0377 Quezon St, Pinamalayan, Oriental Mindoro'),
  ('clinic_contact', ''),
  ('operating_hours', 'Monday-Saturday: 8:00 AM-5:00 PM'),
  ('appointment_advance_days', '30'),
  ('reservation_settings', 'Pending staff confirmation'),
  ('notification_settings', 'Email and in-app reminders enabled'),
  ('password_security_settings', 'Minimum password length: 8'),
  ('maintenance_mode', 'off');
