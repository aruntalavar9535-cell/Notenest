-- Smart Study Hub Migration (20 Advanced Study Features)
-- Safe and idempotent: preserves all existing tables and records.

USE online_notes_db;

CREATE TABLE IF NOT EXISTS study_plans (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 title VARCHAR(200) NOT NULL,
 exam_date DATE NOT NULL,
 subjects_text VARCHAR(500) NOT NULL,
 department VARCHAR(120) NOT NULL DEFAULT '',
 semester TINYINT UNSIGNED NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_sp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS study_plan_tasks (
 id INT AUTO_INCREMENT PRIMARY KEY,
 plan_id INT NOT NULL,
 user_id INT NOT NULL,
 study_date DATE NOT NULL,
 subject VARCHAR(150) NOT NULL,
 task_title VARCHAR(255) NOT NULL,
 task_type ENUM('study','revision') NOT NULL DEFAULT 'study',
 is_completed TINYINT(1) NOT NULL DEFAULT 0,
 completed_at TIMESTAMP NULL DEFAULT NULL,
 CONSTRAINT fk_spt_plan FOREIGN KEY (plan_id) REFERENCES study_plans(id) ON DELETE CASCADE,
 CONSTRAINT fk_spt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS syllabus_units (
 id INT AUTO_INCREMENT PRIMARY KEY,
 subject VARCHAR(150) NOT NULL,
 department VARCHAR(120) NOT NULL,
 semester TINYINT UNSIGNED NOT NULL,
 unit_number TINYINT UNSIGNED NOT NULL,
 unit_title VARCHAR(200) NOT NULL,
 topics TEXT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uniq_syl_unit (subject, department, semester, unit_number)
);

INSERT IGNORE INTO syllabus_units (subject, department, semester, unit_number, unit_title, topics) VALUES
('Web Technology Lab (BCSL504)', 'CSE', 5, 1, 'HTML5 & Semantic Structure', 'HTML tags, Tables, Forms, Semantic elements'),
('Web Technology Lab (BCSL504)', 'CSE', 5, 2, 'CSS3 & Responsive Design', 'Selectors, Flexbox, Grid, Media queries'),
('Web Technology Lab (BCSL504)', 'CSE', 5, 3, 'JavaScript, DOM & JSON', 'Functions, Events, DOM manipulation, JSON, SHA-256'),
('Web Technology Lab (BCSL504)', 'CSE', 5, 4, 'PHP & MySQL Integration', 'PDO, Sessions, CRUD, Selection Sort, Security'),
('Web Technology Lab (BCSL504)', 'CSE', 5, 5, 'jQuery & AJAX', 'jQuery selectors, Animations, Fetch API, getJSON'),
('Database Management Systems', 'CSE', 5, 1, 'ER Model & Relational Algebra', 'Entities, Relationships, Keys, Relational operators'),
('Database Management Systems', 'CSE', 5, 2, 'SQL & Constraints', 'DDL, DML, Joins, Views, Triggers, Stored procedures'),
('Database Management Systems', 'CSE', 5, 3, 'Normalization', 'Functional dependencies, 1NF, 2NF, 3NF, BCNF'),
('Database Management Systems', 'CSE', 5, 4, 'Transactions & Concurrency', 'ACID, Serializability, Two-phase locking, Deadlocks'),
('Theory of Computation', 'CSE', 5, 1, 'Finite Automata', 'DFA, NFA, Epsilon-NFA, Minimization'),
('Theory of Computation', 'CSE', 5, 2, 'Regular Expressions & Grammars', 'Regular languages, Pumping lemma, Closure properties'),
('Theory of Computation', 'CSE', 5, 3, 'Context-Free Grammars & PDA', 'CFG derivations, CNF, Pushdown Automata'),
('Theory of Computation', 'CSE', 5, 4, 'Turing Machines & Decidability', 'TM design, Halting problem, Decidable languages');

CREATE TABLE IF NOT EXISTS student_syllabus_progress (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 unit_id INT NOT NULL,
 is_completed TINYINT(1) NOT NULL DEFAULT 0,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uniq_user_unit (user_id, unit_id),
 CONSTRAINT fk_ssp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_ssp_unit FOREIGN KEY (unit_id) REFERENCES syllabus_units(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mock_questions (
 id INT AUTO_INCREMENT PRIMARY KEY,
 subject VARCHAR(150) NOT NULL,
 department VARCHAR(120) NOT NULL DEFAULT 'CSE',
 semester TINYINT UNSIGNED NOT NULL DEFAULT 5,
 q_type ENUM('mcq','descriptive') NOT NULL DEFAULT 'mcq',
 marks TINYINT UNSIGNED NOT NULL DEFAULT 1,
 question TEXT NOT NULL,
 options_json TEXT DEFAULT NULL,
 correct_index TINYINT NOT NULL DEFAULT 0,
 keywords TEXT DEFAULT NULL,
 explanation TEXT DEFAULT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO mock_questions (subject, department, semester, q_type, marks, question, options_json, correct_index, keywords, explanation)
SELECT * FROM (
 SELECT 'Database Management Systems' AS subject, 'CSE' AS department, 5 AS semester, 'mcq' AS q_type, 2 AS marks,
  'Which normal form eliminates partial functional dependencies on a composite primary key?' AS question,
  '["First Normal Form (1NF)","Second Normal Form (2NF)","Third Normal Form (3NF)","BCNF"]' AS options_json,
  1 AS correct_index, '2NF,partial dependency' AS keywords,
  '2NF requires the table to be in 1NF and have no partial dependency of any non-prime attribute on a proper subset of a candidate key.' AS explanation
 UNION ALL
 SELECT 'Database Management Systems', 'CSE', 5, 'mcq', 2,
  'Which ACID property guarantees that once a transaction commits, its changes survive system crashes?',
  '["Atomicity","Consistency","Isolation","Durability"]',
  3, 'ACID,Durability',
  'Durability ensures committed transaction updates persist even after power or disk failures.'
 UNION ALL
 SELECT 'Database Management Systems', 'CSE', 5, 'descriptive', 5,
  'Explain ACID properties of a database transaction with brief examples.',
  NULL, 0, 'atomicity,consistency,isolation,durability,rollback,commit',
  'Key points: Atomicity (all-or-nothing), Consistency (valid state transitions), Isolation (concurrent independence), Durability (permanent after commit).'
 UNION ALL
 SELECT 'Web Technology Lab (BCSL504)', 'CSE', 5, 'mcq', 2,
  'Which PHP PDO setting prepares SQL statements natively on the database server to harden against SQL injection?',
  '["PDO::ATTR_EMULATE_PREPARES => false","PDO::ATTR_PERSISTENT => true","PDO::FETCH_NUM","PDO::ERRMODE_SILENT"]',
  0, 'PDO,prepared statements',
  'Setting ATTR_EMULATE_PREPARES to false instructs PDO to use real server-side prepared statements.'
 UNION ALL
 SELECT 'Web Technology Lab (BCSL504)', 'CSE', 5, 'descriptive', 5,
  'Explain how AJAX works with Fetch API or jQuery to update a web page without reloading.',
  NULL, 0, 'asynchronous,fetch,json,xmlhttprequest,dom,reload',
  'Key points: Asynchronous HTTP request in background, server returns JSON/text, JavaScript updates DOM dynamically without full page refresh.'
 UNION ALL
 SELECT 'Theory of Computation', 'CSE', 5, 'mcq', 2,
  'How many transitions leave each state for every input symbol in a Deterministic Finite Automaton (DFA)?',
  '["Zero or more","Exactly one","At least two","Only on epsilon"]',
  1, 'DFA,transition',
  'In a DFA, the transition function maps every (state, input symbol) pair to exactly one next state.'
 UNION ALL
 SELECT 'Theory of Computation', 'CSE', 5, 'descriptive', 5,
  'Compare DFA and NFA with respect to transitions, epsilon moves, and language recognition power.',
  NULL, 0, 'deterministic,non-deterministic,epsilon,subset,regular,equivalent',
  'Key points: DFA has single deterministic transition per symbol and no epsilon moves, while NFA allows multiple paths/epsilon moves, and both recognize the exact same class of regular languages.'
) AS seed_mq
WHERE NOT EXISTS (SELECT 1 FROM mock_questions LIMIT 1);

CREATE TABLE IF NOT EXISTS mock_exam_attempts (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 subject VARCHAR(150) NOT NULL,
 score DECIMAL(6,2) NOT NULL,
 max_score DECIMAL(6,2) NOT NULL,
 duration_seconds INT UNSIGNED NOT NULL DEFAULT 0,
 details_json MEDIUMTEXT,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_mea_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS study_mindmaps (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 note_id INT DEFAULT NULL,
 title VARCHAR(200) NOT NULL,
 subject VARCHAR(150) NOT NULL,
 tree_json MEDIUMTEXT,
 mermaid_code MEDIUMTEXT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_sm_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS digitized_notes (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 title VARCHAR(200) NOT NULL,
 subject VARCHAR(150) NOT NULL,
 language VARCHAR(16) NOT NULL DEFAULT 'eng',
 extracted_text MEDIUMTEXT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_dn_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS study_flashcards (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 note_id INT DEFAULT NULL,
 subject VARCHAR(150) NOT NULL,
 front TEXT NOT NULL,
 back TEXT NOT NULL,
 ease_factor DECIMAL(4,2) NOT NULL DEFAULT 2.50,
 interval_days INT NOT NULL DEFAULT 1,
 repetitions INT NOT NULL DEFAULT 0,
 status ENUM('new','learning','known','difficult') NOT NULL DEFAULT 'new',
 next_review_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_sf_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS study_concepts (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 subject VARCHAR(150) NOT NULL,
 concept_name VARCHAR(200) NOT NULL,
 explanation MEDIUMTEXT NOT NULL,
 diagram_code MEDIUMTEXT,
 example_text TEXT,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_sc_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS study_preferences (
 user_id INT PRIMARY KEY,
 department VARCHAR(120) NOT NULL DEFAULT '',
 semester TINYINT UNSIGNED NOT NULL DEFAULT 0,
 preferred_subjects VARCHAR(255) NOT NULL DEFAULT '',
 verified_only TINYINT(1) NOT NULL DEFAULT 0,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_spref_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS study_activity_logs (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 activity_type VARCHAR(50) NOT NULL,
 subject VARCHAR(150) NOT NULL DEFAULT '',
 activity_date DATE NOT NULL,
 minutes_spent INT UNSIGNED NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_sal_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX idx_sal_user_date (user_id, activity_date)
);

CREATE TABLE IF NOT EXISTS focus_sessions (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 subject VARCHAR(150) NOT NULL DEFAULT 'General Study',
 study_minutes SMALLINT UNSIGNED NOT NULL,
 break_minutes SMALLINT UNSIGNED NOT NULL,
 completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_fs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS model_answers (
 id INT AUTO_INCREMENT PRIMARY KEY,
 subject VARCHAR(150) NOT NULL,
 marks TINYINT UNSIGNED NOT NULL DEFAULT 5,
 question TEXT NOT NULL,
 model_answer TEXT NOT NULL,
 key_concepts TEXT NOT NULL,
 created_by INT DEFAULT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO model_answers (subject, marks, question, model_answer, key_concepts)
SELECT * FROM (
 SELECT 'Database Management Systems' AS subject, 5 AS marks,
  'Define Normalization and explain 1NF, 2NF, and 3NF.' AS question,
  'Normalization is the systematic process of organizing relational tables to minimize redundancy and eliminate insertion, update, and deletion anomalies. 1NF ensures atomic column values with no repeating groups. 2NF builds on 1NF by removing partial dependencies on composite primary keys. 3NF builds on 2NF by eliminating transitive dependencies among non-prime attributes.' AS model_answer,
  'normalization,redundancy,anomalies,1nf,atomic,2nf,partial dependency,3nf,transitive dependency' AS key_concepts
 UNION ALL
 SELECT 'Theory of Computation', 2,
  'Define Deterministic Finite Automaton (DFA).',
  'A DFA is a 5-tuple M = (Q, Sigma, delta, q0, F) where Q is a finite set of states, Sigma is the input alphabet, delta: Q x Sigma -> Q is the transition function mapping each state and symbol to a unique next state, q0 is the start state, and F is the set of accepting states.' ,
  '5-tuple,states,alphabet,transition,unique,start state,accepting'
 UNION ALL
 SELECT 'Web Technology Lab (BCSL504)', 10,
  'Explain how PHP PDO and CSRF tokens secure web forms.',
  'PHP Data Objects (PDO) uses prepared statements to separate SQL structure from user-supplied parameters, preventing SQL injection attacks. Output escaping with htmlspecialchars prevents Cross-Site Scripting (XSS). CSRF tokens bind a cryptographically random per-session token via random_bytes and verify it with hash_equals on every POST request to prevent forged cross-site submissions.' ,
  'pdo,prepared statements,sql injection,htmlspecialchars,xss,csrf,random_bytes,hash_equals'
) AS seed_ma
WHERE NOT EXISTS (SELECT 1 FROM model_answers LIMIT 1);

CREATE TABLE IF NOT EXISTS answer_evaluations (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 model_answer_id INT DEFAULT NULL,
 subject VARCHAR(150) NOT NULL,
 marks TINYINT UNSIGNED NOT NULL DEFAULT 5,
 question TEXT NOT NULL,
 student_answer TEXT NOT NULL,
 estimated_score DECIMAL(5,2) NOT NULL,
 matched_concepts TEXT,
 missing_concepts TEXT,
 feedback TEXT,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_ae_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS coding_problems (
 id INT AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(200) NOT NULL,
 language ENUM('C','C++','Java','Python') NOT NULL DEFAULT 'Python',
 difficulty ENUM('Easy','Medium','Hard') NOT NULL DEFAULT 'Easy',
 description TEXT NOT NULL,
 starter_code TEXT NOT NULL,
 test_cases_json TEXT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS coding_submissions (
 id INT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 problem_id INT NOT NULL,
 language VARCHAR(20) NOT NULL,
 code MEDIUMTEXT NOT NULL,
 passed_count INT NOT NULL DEFAULT 0,
 total_count INT NOT NULL DEFAULT 0,
 status VARCHAR(40) NOT NULL DEFAULT 'Recorded',
 output_text TEXT,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_cs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_cs_prob FOREIGN KEY (problem_id) REFERENCES coding_problems(id) ON DELETE CASCADE
);
