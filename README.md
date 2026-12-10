# NoteNest – Online Notes Sharing System

A PHP + MySQL project for XAMPP, combining the ten BCSL504 Web Technology Lab topics into one student notes-sharing application.

## Requirements
- Windows 10/11
- XAMPP with Apache, PHP 8.0+ and MySQL/MariaDB
- Modern browser
- Internet connection for the jQuery CDN (the core PHP application works locally)

## Installation (XAMPP)
1. Extract the ZIP.
2. Copy the `online-notes-sharing-system` folder into `C:\xampp\htdocs\`.
3. Open XAMPP Control Panel and start **Apache** and **MySQL**.
4. Open `http://localhost/phpmyadmin`.
5. Do not select your older project database (for example `online_notes_sharing` or `database`). Click the **Import** tab from the phpMyAdmin server/home page, select this project's `database.sql`, and click **Go**. The SQL creates and selects a separate database named `online_notes_db`. If you see `Table 'users' already exists`, you likely imported a different/older SQL file into an existing database; stop and use the `database.sql` included in this ZIP. Do not drop existing databases.
6. Configure the database with environment variables `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` and `DB_PASS`. Defaults are `localhost`, `3307`, `online_notes_db`, `root` and a blank password. Set these variables in the environment used to start Apache if your MySQL settings differ.
7. Ensure the `uploads` folder is writable by Apache/PHP.
8. Open `http://localhost/online-notes-sharing-system/`.

The optional AI features require a `GEMINI_API_KEY` environment variable. Without it, AI responses are unavailable. Never commit API keys, passwords, or uploaded user files.

## First use
1. Register a student account.
2. Log in.
3. Open **Upload** and share a PDF/DOC/DOCX/PPT/PPTX/TXT file (maximum 10 MB).
4. Browse notes and test search filters.
5. Open **Lab Programs** to access all ten integrated experiments.

## Ten lab experiments mapped into the project
1. HTML basics – `lab-html.php`
2. HTML tables and timetable – `lab-timetable.php`
3. CSS selectors – `lab-css.php`
4. HTML forms – `register.php`
5. Semantic HTML – `lab-newspaper.php`
6. JavaScript calculator – `lab-calculator.php`
7. JSON/date/CSV/SHA-256 – `lab-json.php`
8. PHP visitor counter and MySQL student records sorted with Selection Sort – `index.php`, `lab-php.php`
9. jQuery append/animate/colour change – `lab-jquery.php`
10. AJAX text request, jQuery AJAX, getJSON and JSON parsing – `lab-ajax.php`, `ajax/`

## Main features
- Student registration/login with PHP password hashing
- Upload and download study notes
- Search by title, subject, semester and department
- Personal note list and delete
- Visitor counter stored in `visitor_count.txt`
- Selection Sort demonstration using database student rows

## Important notes
- This is a local academic/demo project, not a production-ready public hosting deployment.
- For production, add email verification, rate limiting, admin moderation, malware scanning, stricter upload validation, backups, HTTPS and privacy controls.
- The project uses PHP sessions and CSRF tokens for forms. Keep PHP and XAMPP updated.
- Do not put real personal or confidential documents on a public server without appropriate access controls.
"# Notenest" 
