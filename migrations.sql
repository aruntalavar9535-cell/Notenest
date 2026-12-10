-- Safe, idempotent SQL migration for Smart Online & Offline Notes Sharing System
-- Preserves all existing tables and records in online_notes_db.

USE online_notes_db;

CREATE TABLE IF NOT EXISTS colleges (
 id INT AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(180) NOT NULL UNIQUE,
 university VARCHAR(180) NOT NULL DEFAULT '',
 city VARCHAR(120) NOT NULL DEFAULT '',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT IGNORE INTO colleges (name, university, city) VALUES
('General / Open College', 'VTU Belagavi', 'Karnataka'),
('RV College of Engineering', 'VTU Belagavi', 'Bengaluru'),
('BMS College of Engineering', 'VTU Belagavi', 'Bengaluru'),
('MS Ramaiah Institute of Technology', 'VTU Belagavi', 'Bengaluru'),
('PES University', 'PES University', 'Bengaluru'),
('Government Engineering College, Ramanagara', 'VTU Belagavi', 'Ramanagara'),
('Government Engineering College, Hassan', 'VTU Belagavi', 'Hassan'),
('Government Engineering College, Kushalnagar', 'VTU Belagavi', 'Kodagu'),
('Government Engineering College, Chamarajanagara', 'VTU Belagavi', 'Chamarajanagara'),
('Government Engineering College, Krishnarajpet', 'VTU Belagavi', 'Mandya'),
('Government Engineering College, Haveri', 'VTU Belagavi', 'Haveri'),
('Government Engineering College, Karwar', 'VTU Belagavi', 'Karwar'),
('Government Engineering College, Raichur', 'VTU Belagavi', 'Raichur'),
('Government Engineering College, Hoovina Hadagali', 'VTU Belagavi', 'Vijayanagara'),
('Government Engineering College, Talakal', 'VTU Belagavi', 'Koppal'),
('Government Engineering College, Challakere', 'VTU Belagavi', 'Chitradurga'),
('University Visvesvaraya College of Engineering (UVCE)', 'UVCE Bengaluru', 'Bengaluru'),
('Dayananda Sagar College of Engineering', 'VTU Belagavi', 'Bengaluru'),
('BMS Institute of Technology and Management', 'VTU Belagavi', 'Bengaluru'),
('Nitte Meenakshi Institute of Technology', 'VTU Belagavi', 'Bengaluru'),
('Sir M. Visvesvaraya Institute of Technology', 'VTU Belagavi', 'Bengaluru'),
('Bangalore Institute of Technology', 'VTU Belagavi', 'Bengaluru'),
('RNS Institute of Technology', 'VTU Belagavi', 'Bengaluru'),
('JSS Science and Technology University (SJCE)', 'JSS STU', 'Mysuru'),
('National Institute of Engineering (NIE)', 'VTU Belagavi', 'Mysuru'),
('Vidyavardhaka College of Engineering', 'VTU Belagavi', 'Mysuru'),
('Siddaganga Institute of Technology', 'VTU Belagavi', 'Tumakuru'),
('P.E.S. College of Engineering', 'VTU Belagavi', 'Mandya'),
('Malnad College of Engineering', 'VTU Belagavi', 'Hassan'),
('KLE Technological University (BVBCET)', 'KLE Tech', 'Hubballi'),
('SDM College of Engineering and Technology', 'VTU Belagavi', 'Dharwad'),
('KLS Gogte Institute of Technology', 'VTU Belagavi', 'Belagavi'),
('Bapuji Institute of Engineering and Technology', 'VTU Belagavi', 'Davanagere'),
('NMAM Institute of Technology', 'Nitte University', 'Nitte'),
('Manipal Institute of Technology', 'MAHE', 'Manipal'),
('St. Joseph Engineering College', 'VTU Belagavi', 'Mangaluru');

CREATE TABLE IF NOT EXISTS subjects (
 id INT AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(150) NOT NULL,
 department VARCHAR(120) NOT NULL,
 semester TINYINT UNSIGNED NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uniq_subject (name, department, semester)
);

INSERT IGNORE INTO subjects (name, department, semester) VALUES
('Web Technology Lab (BCSL504)', 'CSE', 5),
('Database Management Systems', 'CSE', 5),
('Computer Networks', 'CSE', 5),
('Software Engineering', 'CSE', 5),
('Data Structures and Applications', 'CSE', 3);

CREATE TABLE IF NOT EXISTS note_reports (
 id INT AUTO_INCREMENT PRIMARY KEY,
 note_id INT NOT NULL,
 user_id INT NOT NULL,
 reason VARCHAR(120) NOT NULL,
 details TEXT,
 status ENUM('open','resolved','dismissed') NOT NULL DEFAULT 'open',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_reports_note FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE,
 CONSTRAINT fk_reports_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS note_audit_logs (
 id INT AUTO_INCREMENT PRIMARY KEY,
 note_id INT NOT NULL,
 actor_id INT DEFAULT NULL,
 action VARCHAR(50) NOT NULL,
 details VARCHAR(255) DEFAULT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_audit_note FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE,
 CONSTRAINT fk_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS note_views (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 note_id INT NOT NULL,
 viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uniq_user_note_view (user_id, note_id),
 CONSTRAINT fk_views_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_views_note FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS offline_notes (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 note_id INT NOT NULL,
 reading_progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
 saved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uniq_offline (user_id, note_id),
 CONSTRAINT fk_offline_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_offline_note FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS quiz_attempts (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 note_id INT DEFAULT NULL,
 subject VARCHAR(150) NOT NULL,
 score INT NOT NULL,
 total_questions INT NOT NULL,
 details_json MEDIUMTEXT,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_quiz_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_quiz_note FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS forum_questions (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 subject VARCHAR(150) NOT NULL,
 college_id INT DEFAULT NULL,
 semester TINYINT UNSIGNED NOT NULL DEFAULT 0,
 title VARCHAR(220) NOT NULL,
 body TEXT NOT NULL,
 is_resolved TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_fq_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS forum_answers (
 id INT AUTO_INCREMENT PRIMARY KEY,
 question_id INT NOT NULL,
 user_id INT NOT NULL,
 body TEXT NOT NULL,
 is_helpful TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_fa_question FOREIGN KEY (question_id) REFERENCES forum_questions(id) ON DELETE CASCADE,
 CONSTRAINT fk_fa_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS forum_replies (
 id INT AUTO_INCREMENT PRIMARY KEY,
 answer_id INT NOT NULL,
 user_id INT NOT NULL,
 body TEXT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_fr_answer FOREIGN KEY (answer_id) REFERENCES forum_answers(id) ON DELETE CASCADE,
 CONSTRAINT fk_fr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS notifications (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT DEFAULT NULL,
 title VARCHAR(200) NOT NULL,
 link VARCHAR(255) DEFAULT NULL,
 is_read TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS chat_messages (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 room VARCHAR(80) NOT NULL DEFAULT 'general',
 message TEXT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_chat_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX idx_chat_room_time (room, id)
);
