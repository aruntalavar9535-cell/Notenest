CREATE DATABASE IF NOT EXISTS online_notes_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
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

CREATE TABLE IF NOT EXISTS users (
 id INT AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password VARCHAR(255) NOT NULL,
 college_id INT DEFAULT NULL,
 department VARCHAR(120) NOT NULL,
 semester TINYINT UNSIGNED NOT NULL,
 preferred_lang ENUM('en','kn') NOT NULL DEFAULT 'en',
 profile_photo VARCHAR(255) DEFAULT NULL,
 role ENUM('student','admin') NOT NULL DEFAULT 'student',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS notes (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 uploader_name VARCHAR(120) DEFAULT NULL,
 college_id INT DEFAULT NULL,
 title VARCHAR(200) NOT NULL,
 subject VARCHAR(150) NOT NULL,
 topic VARCHAR(150) NOT NULL DEFAULT '',
 resource_type ENUM('notes','pyq','important_questions','video') NOT NULL DEFAULT 'notes',
 video_url VARCHAR(500) DEFAULT NULL,
 semester TINYINT UNSIGNED NOT NULL,
 department VARCHAR(120) NOT NULL,
 description TEXT,
 original_name VARCHAR(255) NOT NULL,
 stored_name VARCHAR(255) NOT NULL UNIQUE,
 file_type VARCHAR(10) NOT NULL,
 file_size BIGINT UNSIGNED NOT NULL,
 file_hash VARCHAR(64) DEFAULT NULL,
 download_count INT UNSIGNED NOT NULL DEFAULT 0,
 view_count INT UNSIGNED NOT NULL DEFAULT 0,
 status ENUM('approved','pending','rejected') NOT NULL DEFAULT 'approved',
 verification_status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'verified',
 verified_by INT DEFAULT NULL,
 verified_at TIMESTAMP NULL DEFAULT NULL,
 rejection_reason VARCHAR(255) DEFAULT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_notes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX idx_notes_search (subject, semester, department),
 INDEX idx_notes_hash (file_hash)
);

CREATE TABLE IF NOT EXISTS bookmarks (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 note_id INT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uniq_bookmark (user_id, note_id),
 CONSTRAINT fk_bookmarks_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_bookmarks_note FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS note_likes (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 note_id INT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uniq_note_like (user_id, note_id),
 CONSTRAINT fk_likes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_likes_note FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS note_ratings (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 note_id INT NOT NULL,
 rating TINYINT UNSIGNED NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uniq_note_rating (user_id, note_id),
 CONSTRAINT fk_ratings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_ratings_note FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS note_comments (
 id INT AUTO_INCREMENT PRIMARY KEY,
 note_id INT NOT NULL,
 user_id INT NOT NULL,
 author_name VARCHAR(120) DEFAULT NULL,
 comment TEXT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_comments_note FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE,
 CONSTRAINT fk_comments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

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

CREATE TABLE IF NOT EXISTS lab_programs (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 uploader_name VARCHAR(120) DEFAULT NULL,
 title VARCHAR(200) NOT NULL,
 subject VARCHAR(150) NOT NULL,
 language VARCHAR(40) NOT NULL,
 semester TINYINT UNSIGNED NOT NULL,
 department VARCHAR(120) NOT NULL,
 aim TEXT,
 code MEDIUMTEXT NOT NULL,
 sample_output TEXT,
 original_name VARCHAR(255) DEFAULT NULL,
 stored_name VARCHAR(255) DEFAULT NULL,
 download_count INT UNSIGNED NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_lab_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX idx_lab_search (subject, language, semester)
);

CREATE TABLE IF NOT EXISTS lab_program_likes (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 program_id INT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uniq_lab_like (user_id, program_id),
 CONSTRAINT fk_lab_likes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_lab_likes_program FOREIGN KEY (program_id) REFERENCES lab_programs(id) ON DELETE CASCADE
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
