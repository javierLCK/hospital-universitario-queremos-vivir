CREATE DATABASE IF NOT EXISTS hospital_queremos_vivir CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hospital_queremos_vivir;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    role ENUM('admission','doctor','admin','nurse','pharmacy','diet','kitchen','billing') NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS beds (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room VARCHAR(15) NOT NULL,
    code VARCHAR(15) NOT NULL UNIQUE,
    unit_name VARCHAR(80) NOT NULL,
    building VARCHAR(50) NOT NULL,
    status ENUM('Disponible','Reservada','Ocupada','En mantención') NOT NULL DEFAULT 'Disponible'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS patients (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    record_number VARCHAR(20) NOT NULL UNIQUE,
    first_name VARCHAR(80) NOT NULL,
    last_name VARCHAR(120) NOT NULL,
    age TINYINT UNSIGNED NOT NULL,
    sex ENUM('Femenino','Masculino','Otro') NOT NULL,
    address VARCHAR(255) NOT NULL,
    contraindications TEXT NULL,
    bed_id INT UNSIGNED NULL UNIQUE,
    admitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    discharged_at DATETIME NULL,
    CONSTRAINT fk_patient_bed FOREIGN KEY (bed_id) REFERENCES beds(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS prescriptions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    patient_id INT UNSIGNED NOT NULL,
    medicine VARCHAR(120) NOT NULL,
    dose VARCHAR(120) NOT NULL,
    notes TEXT NULL,
    prescribed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_prescription_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- Conserva los datos de una instalación anterior. Los ejemplos se insertan solo en una instalación vacía.
ALTER TABLE users MODIFY role ENUM('admission','doctor','admin','nurse','pharmacy','diet','kitchen','billing') NOT NULL;
INSERT IGNORE INTO users (name,role,username,password_hash) VALUES
('Camila Soto','admission','admision',SHA2('Hospital2026!',256)),
('Dra. Elena Morales','doctor','medico',SHA2('Hospital2026!',256)),
('Administrador del sistema','admin','admin',SHA2('Hospital2026!',256));
SET @seed_beds = (SELECT COUNT(*) = 0 FROM beds);
INSERT INTO beds (room,code,unit_name,building,status)
SELECT demo.room,demo.code,demo.unit_name,demo.building,demo.status FROM (
SELECT '201' room,'201-A' code,'Medicina interna' unit_name,'Central' building,'Disponible' status
UNION ALL SELECT '204','204-B','Medicina interna','Central','Ocupada'
UNION ALL SELECT '218','218-A','Cardiología','Central','Disponible'
UNION ALL SELECT '218','218-B','Cardiología','Central','Ocupada'
UNION ALL SELECT '105','105-C','Traumatología','Norte','En mantención'
UNION ALL SELECT '312','312-A','Neurología','Norte','Disponible'
UNION ALL SELECT '310','310-A','Neurología','Norte','Ocupada'
UNION ALL SELECT '108','108-B','Medicina interna','Sur','Disponible'
) demo WHERE @seed_beds = 1;
SET @seed_patients = (@seed_beds = 1 AND (SELECT COUNT(*) = 0 FROM patients));
INSERT INTO patients (record_number,first_name,last_name,age,sex,address,contraindications,bed_id,admitted_at)
SELECT demo.record_number,demo.first_name,demo.last_name,demo.age,demo.sex,demo.address,demo.contraindications,b.id,NOW()
FROM (
SELECT 'HC-0048291' record_number,'María' first_name,'Pérez González' last_name,64 age,'Femenino' sex,'Av. del Parque 142' address,'Alergia a la penicilina. Intolerancia a la lactosa.' contraindications,'204-B' bed_code
UNION ALL SELECT 'HC-0048276','Carlos','Ramírez Soto',52,'Masculino','Calle Mayor 28','Sensibilidad al ibuprofeno.','218-B'
UNION ALL SELECT 'HC-0048263','Ana','Martínez López',38,'Femenino','Paseo Norte 51',NULL,'310-A'
) demo JOIN beds b ON b.code=demo.bed_code WHERE @seed_patients=1;
INSERT INTO prescriptions (patient_id,medicine,dose,notes)
SELECT p.id,'Enalapril','10 mg cada 24 h','Administrar por la mañana'
FROM patients p WHERE @seed_patients=1 AND p.record_number='HC-0048291';
INSERT INTO prescriptions (patient_id,medicine,dose,notes)
SELECT p.id,'Paracetamol','500 mg cada 8 h',''
FROM patients p WHERE @seed_patients=1 AND p.record_number='HC-0048263';

CREATE TABLE IF NOT EXISTS specialties (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS clinicians (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    specialty_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL UNIQUE,
    active BOOLEAN NOT NULL DEFAULT TRUE,
    FOREIGN KEY (specialty_id) REFERENCES specialties(id),
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS appointment_slots (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clinician_id INT UNSIGNED NOT NULL,
    starts_at DATETIME NOT NULL,
    status ENUM('Disponible','Reservada','Confirmada','Cancelada','Atendida') NOT NULL DEFAULT 'Disponible',
    UNIQUE KEY uq_clinician_time (clinician_id, starts_at),
    FOREIGN KEY (clinician_id) REFERENCES clinicians(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS appointments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slot_id INT UNSIGNED NOT NULL,
    patient_name VARCHAR(120) NOT NULL,
    patient_identifier VARCHAR(32) NOT NULL,
    contact_phone VARCHAR(32) NOT NULL,
    status ENUM('Reservada','Confirmada','Cancelada','Atendida') NOT NULL DEFAULT 'Confirmada',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_appointment_identifier (patient_identifier),
    INDEX idx_appointment_slot (slot_id),
    FOREIGN KEY (slot_id) REFERENCES appointment_slots(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    event_name VARCHAR(80) NOT NULL,
    record_type VARCHAR(60) NOT NULL,
    record_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

INSERT IGNORE INTO specialties (name) VALUES ('Cardiología'), ('Medicina interna'), ('Neurología'), ('Traumatología');
INSERT INTO clinicians (name, specialty_id, user_id)
SELECT 'Dra. Elena Morales', s.id, u.id FROM specialties s JOIN users u ON u.username='medico' WHERE s.name = 'Medicina interna'
AND NOT EXISTS (SELECT 1 FROM clinicians WHERE name = 'Dra. Elena Morales');

INSERT IGNORE INTO appointment_slots (clinician_id, starts_at)
SELECT c.id, DATE_ADD(CURDATE(), INTERVAL 1 DAY) + INTERVAL 10 HOUR
FROM clinicians c WHERE c.name='Dra. Elena Morales';
INSERT IGNORE INTO appointment_slots (clinician_id, starts_at)
SELECT c.id, DATE_ADD(CURDATE(), INTERVAL 1 DAY) + INTERVAL 11 HOUR
FROM clinicians c WHERE c.name='Dra. Elena Morales';
INSERT IGNORE INTO appointment_slots (clinician_id, starts_at)
SELECT c.id, DATE_ADD(CURDATE(), INTERVAL 2 DAY) + INTERVAL 10 HOUR
FROM clinicians c WHERE c.name='Dra. Elena Morales';

CREATE TABLE IF NOT EXISTS clinical_notes (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 patient_id INT UNSIGNED NOT NULL,
 author_id INT UNSIGNED NOT NULL,
 note TEXT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (patient_id) REFERENCES patients(id),
 FOREIGN KEY (author_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lab_orders (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 patient_id INT UNSIGNED NOT NULL,
 clinician_id INT UNSIGNED NOT NULL,
 test_name VARCHAR(120) NOT NULL,
 status ENUM('Solicitado','Muestra tomada','Completado') NOT NULL DEFAULT 'Solicitado',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (patient_id) REFERENCES patients(id),
 FOREIGN KEY (clinician_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pharmacy_stock (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 medicine VARCHAR(120) NOT NULL UNIQUE,
 quantity INT UNSIGNED NOT NULL DEFAULT 0,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pharmacy_reviews (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 prescription_id INT UNSIGNED NOT NULL,
 pharmacist_id INT UNSIGNED NOT NULL,
 decision ENUM('Aprobada','Rechazada') NOT NULL,
 reason TEXT NULL,
 reviewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (prescription_id) REFERENCES prescriptions(id),
 FOREIGN KEY (pharmacist_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS medicine_dispenses (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 prescription_id INT UNSIGNED NOT NULL,
 pharmacist_id INT UNSIGNED NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 dispensed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (prescription_id) REFERENCES prescriptions(id),
 FOREIGN KEY (pharmacist_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS diet_orders (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 patient_id INT UNSIGNED NOT NULL,
 diet_name VARCHAR(120) NOT NULL,
 instructions TEXT NULL,
 menu TEXT NULL,
 status ENUM('Solicitada','Menú emitido','Preparado','Entregado') NOT NULL DEFAULT 'Solicitada',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (patient_id) REFERENCES patients(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS invoices (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 patient_id INT UNSIGNED NOT NULL,
 payment_method ENUM('Aseguradora','Efectivo','Cheque','Tarjeta') NOT NULL DEFAULT 'Efectivo',
 confirmed_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (patient_id) REFERENCES patients(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS invoice_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 invoice_id INT UNSIGNED NOT NULL,
 description VARCHAR(160) NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 FOREIGN KEY (invoice_id) REFERENCES invoices(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 invoice_id INT UNSIGNED NOT NULL,
 amount DECIMAL(12,2) NOT NULL,
 paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (invoice_id) REFERENCES invoices(id)
) ENGINE=InnoDB;

INSERT IGNORE INTO users (name, role, username, password_hash) VALUES
('Enfermería de demostración','nurse','enfermeria',SHA2('Hospital2026!',256)),
('Farmacia de demostración','pharmacy','farmacia',SHA2('Hospital2026!',256)),
('Dietética de demostración','diet','dietetica',SHA2('Hospital2026!',256)),
('Cocina de demostración','kitchen','cocina',SHA2('Hospital2026!',256)),
('Cobro de demostración','billing','cobro',SHA2('Hospital2026!',256));

-- Extensión de casos de uso. Todas las tablas pertenecen a la misma base de datos.
CREATE TABLE IF NOT EXISTS user_access (
 user_id INT UNSIGNED PRIMARY KEY, active TINYINT(1) NOT NULL DEFAULT 1,
 failed_attempts INT UNSIGNED NOT NULL DEFAULT 0, locked_until DATETIME NULL,
 unit_name VARCHAR(80) NULL,
 FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;
INSERT IGNORE INTO user_access (user_id) SELECT id FROM users;

CREATE TABLE IF NOT EXISTS triage_exams (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, patient_identifier VARCHAR(50) NOT NULL,
 patient_name VARCHAR(180) NOT NULL, findings TEXT NOT NULL, unit_name VARCHAR(80) NOT NULL,
 doctor_id INT UNSIGNED NOT NULL, admitted_patient_id INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (doctor_id) REFERENCES users(id),
 FOREIGN KEY (admitted_patient_id) REFERENCES patients(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS care_episodes (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, patient_id INT UNSIGNED NOT NULL,
 nurse_id INT UNSIGNED NOT NULL, arrived_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 status ENUM('En planta','Cerrado') NOT NULL DEFAULT 'En planta',
 FOREIGN KEY (patient_id) REFERENCES patients(id), FOREIGN KEY (nurse_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS care_assignments (
 patient_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL,
 PRIMARY KEY(patient_id,user_id), FOREIGN KEY(patient_id) REFERENCES patients(id),
 FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB;
INSERT IGNORE INTO care_assignments(patient_id,user_id)
 SELECT p.id,c.user_id FROM patients p JOIN beds b ON b.id=p.bed_id
 JOIN specialties s ON s.name=b.unit_name JOIN clinicians c ON c.specialty_id=s.id
 WHERE c.user_id IS NOT NULL AND p.discharged_at IS NULL;
CREATE TABLE IF NOT EXISTS lab_samples (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL UNIQUE,
 nurse_id INT UNSIGNED NOT NULL, sample_type VARCHAR(100) NOT NULL,
 taken_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(order_id) REFERENCES lab_orders(id), FOREIGN KEY(nurse_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS medication_catalog (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, medicine VARCHAR(120) NOT NULL UNIQUE,
 active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;
INSERT IGNORE INTO medication_catalog(medicine)
 SELECT medicine FROM pharmacy_stock;
CREATE TABLE IF NOT EXISTS stock_entries (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, medicine VARCHAR(120) NOT NULL,
 quantity INT UNSIGNED NOT NULL, pharmacist_id INT UNSIGNED NOT NULL,
 entered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(pharmacist_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS menu_details (
 diet_id INT UNSIGNED PRIMARY KEY, meal_shift ENUM('Desayuno','Almuerzo','Cena') NOT NULL,
 dishes TEXT NOT NULL, issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(diet_id) REFERENCES diet_orders(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS menu_deliveries (
 diet_id INT UNSIGNED PRIMARY KEY, kitchen_user_id INT UNSIGNED NOT NULL,
 delivered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 incident VARCHAR(255) NULL, invoice_item_id INT UNSIGNED NULL,
 FOREIGN KEY(diet_id) REFERENCES diet_orders(id),
 FOREIGN KEY(kitchen_user_id) REFERENCES users(id),
 FOREIGN KEY(invoice_item_id) REFERENCES invoice_items(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS tariffs (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, concept VARCHAR(120) NOT NULL UNIQUE,
 price DECIMAL(12,2) NOT NULL, tax_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
 active TINYINT(1) NOT NULL DEFAULT 1, updated_by INT UNSIGNED NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(updated_by) REFERENCES users(id)
) ENGINE=InnoDB;
INSERT IGNORE INTO tariffs(concept,price,tax_percent) VALUES ('Servicio de comida',5000,0);
CREATE TABLE IF NOT EXISTS invoice_adjustments (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, invoice_id INT UNSIGNED NOT NULL,
 item_id INT UNSIGNED NOT NULL, old_amount DECIMAL(12,2) NOT NULL,
 new_amount DECIMAL(12,2) NOT NULL, reason VARCHAR(255) NOT NULL,
 admin_id INT UNSIGNED NOT NULL, adjusted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(invoice_id) REFERENCES invoices(id),
 FOREIGN KEY(item_id) REFERENCES invoice_items(id),
 FOREIGN KEY(admin_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS invoice_tax_details (
 item_id INT UNSIGNED PRIMARY KEY, tariff_id INT UNSIGNED NOT NULL,
 net_amount DECIMAL(12,2) NOT NULL, tax_percent DECIMAL(5,2) NOT NULL,
 tax_amount DECIMAL(12,2) NOT NULL,
 FOREIGN KEY(item_id) REFERENCES invoice_items(id), FOREIGN KEY(tariff_id) REFERENCES tariffs(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS expenses (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, concept VARCHAR(160) NOT NULL,
 amount DECIMAL(12,2) NOT NULL, spent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 admin_id INT UNSIGNED NOT NULL, FOREIGN KEY(admin_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS payment_method_changes (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, invoice_id INT UNSIGNED NOT NULL,
 old_method VARCHAR(30) NOT NULL, new_method VARCHAR(30) NOT NULL,
 changed_by INT UNSIGNED NOT NULL, changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(invoice_id) REFERENCES invoices(id), FOREIGN KEY(changed_by) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS occupancy_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, bed_id INT UNSIGNED NOT NULL,
 patient_id INT UNSIGNED NULL, event_name ENUM('Ingreso','Alta','Estado') NOT NULL,
 old_status VARCHAR(30) NOT NULL, new_status VARCHAR(30) NOT NULL,
 actor_id INT UNSIGNED NOT NULL, happened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(bed_id) REFERENCES beds(id), FOREIGN KEY(actor_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS notifications (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, recipient_role VARCHAR(30) NOT NULL,
 patient_id INT UNSIGNED NULL, message VARCHAR(255) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, seen_at DATETIME NULL
) ENGINE=InnoDB;
