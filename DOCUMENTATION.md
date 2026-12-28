# ExamFlow — Online Examination and Result Management System

A dynamic PHP/MySQL application for managing academic subjects, scheduled examinations, student attempts, grading, published results, and CSV reports. The project is designed for local XAMPP use and uses PDO prepared statements throughout.

## 1. Project structure

```text
EXAM_RESULT_FOLDER/
├── assets/
│   ├── css/app.css
│   └── js/app.js
├── config/db.php
├── database.sql
├── includes/
│   ├── bootstrap.php
│   ├── footer.php
│   ├── functions.php
│   └── header.php
├── uploads/avatars/.htaccess
├── dashboard.php
├── exams.php
├── export.php
├── grade.php
├── index.php
├── login.php
├── logout.php
├── profile.php
├── questions.php
├── register.php
├── report.php
├── results.php
├── subjects.php
├── take_exam.php
├── users.php
├── .htaccess
└── DOCUMENTATION.md
```

## 2. XAMPP setup

1. Copy the project folder to `C:\xampp\htdocs\exam_result_system` (or rename `EXAM_RESULT_FOLDER` to `exam_result_system`).
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin`, select **Import**, choose `database.sql`, and run it. The script creates `online_exam_result_db`, normalized tables, foreign keys, indexes, constraints, and demo data. Import into a fresh database; the script intentionally avoids destructive `DROP TABLE` statements. To reset a disposable test database, export/backup first and remove it explicitly in phpMyAdmin before importing again.
4. The default local settings in `config/db.php` use host `localhost`, database `exam result system`, username `root`, and an empty password. This default targets the existing populated application database. The SQL script above creates `online_exam_result_db` for a fresh installation; to use that database instead, set `DB_NAME=online_exam_result_db` in the PHP/Apache environment. For other non-default settings, configure `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` in the PHP/Apache environment rather than committing credentials. Configure `LOGIN_RATE_LIMIT_HMAC_KEY` as described below. Database connection details are written to the PHP error log; they are not shown to visitors.
5. Open `http://localhost/exam_result_system/`.
6. Demo credentials (change them after sign-in):
   - Admin: `hanashibeshi86@gmail.com` / `hanna21@SG`
   - Instructor: `abelshibeshi86@gmail.com` / `abell21@SG`
   - Student: `student@example.com` / `password`
   - Student: `abebe33@gmail.com ` / `abebe33@SG`
7. To add assessment content: sign in as instructor/admin → create a **draft** exam → add questions whose points sum exactly to the exam total → edit the exam and publish it. The seed exam is already published and available for demonstration.

The database seed uses one-way PHP-compatible bcrypt hashes; the cleartext test password is only included here for local demonstration. Never reuse these accounts or credentials outside a disposable local environment.

### Login rate-limit deployment setup

- Generate a cryptographically random secret containing at least 32 bytes and configure it as the `LOGIN_RATE_LIMIT_HMAC_KEY` environment variable for the Apache/PHP process. Keep it outside the repository and database (for example, in the Windows system environment or a protected deployment secret store), then restart Apache so PHP receives it. Do not put the value in project files, source control, or application logs. Login fails closed with a generic temporary-unavailability response if the secret is missing or too short.
- For an existing database, back it up and review `migrations/20261218_create_login_attempts.sql`, then select the intended application database and execute that file once using an authorized database deployment process. The migration performs only one `CREATE TABLE login_attempts` operation; it does not modify existing users, exams, questions, attempts, answers, or results. Do not import the full fresh-install `database.sql` into a populated database.
- New installs get the same `login_attempts` table from `database.sql`.
- The limiter stores only 64-character keyed HMAC identifiers for canonical email and `REMOTE_ADDR` IP buckets. It never trusts forwarded IP headers. Account failures are limited to 5 in a 15-minute window with progressive delays starting at 30 seconds and capped at 15 minutes. IP failures are limited to 20 in a 15-minute window with progressive delays starting at 15 seconds and capped at 5 minutes. A successful login resets only that account bucket; it does not clear the IP bucket. Expired bucket rows are opportunistically purged, at most 500 per cleanup run, on approximately 1% of login POSTs once older than 24 hours.
- Database errors do not fall back to session-only limiting or permit authentication: the login request returns a generic temporary-unavailability response. Invalid CSRF requests are rejected before limiter queries or counter changes.

## 3. Architecture and data model

- **PHP:** modern PHP (8.1+ recommended), session-based authentication, centralized bootstrap/utilities, role checks and CSRF tokens on state-changing forms.
- **Database:** MySQL/MariaDB, InnoDB, `utf8mb4`. `users` has unique email and nullable unique student number. `subjects` own exams; exams own questions and attempts; attempts own answers. Dependent records cascade where deletion is safe; referenced subject deletion is restricted; nullable creator/reviewer references become `NULL`.
- **Question types:** multiple choice, true/false, and short answer. Objective questions are graded automatically; short-answer matches are provisional and sent to the instructor for review before publication. Instructors can adjust awarded marks and publish a result.
- **Attempt rules:** one attempt per student/exam, enforced both in application logic and by a database unique key. The server records `started_at`, checks the server-side deadline, ignores answers arriving after the timer, prevents re-submission, and locks exam settings and questions once an attempt has started. Exams with attempt history cannot be deleted; closing an exam prevents new attempts while allowing active attempts to finish.
- **Result visibility:** students see only their own published results. Instructors/admins can see the reporting dashboard and grade queue.
- **Upload:** profile image types are checked using detected MIME and image decoding; only JPEG/PNG/WebP are accepted, max 2 MB, randomized filenames, and PHP execution is denied inside avatar storage.
- **Exports:** result CSV is generated from authorized database records and mitigates common spreadsheet-formula injection prefixes.

### Entity relationship outline

```mermaid
erDiagram
    USERS ||--o{ SUBJECTS : creates
    USERS ||--o{ EXAMS : creates
    SUBJECTS ||--o{ EXAMS : contains
    EXAMS ||--o{ QUESTIONS : defines
    USERS ||--o{ ATTEMPTS : takes
    EXAMS ||--o{ ATTEMPTS : receives
    ATTEMPTS ||--o{ ANSWERS : contains
    QUESTIONS ||--o{ ANSWERS : answered_by
    USERS ||--o{ ANSWERS : reviews
```

## 4. Functional test plan

Run tests with the three demo roles. Use a disposable database for destructive cases. Capture browser screenshots with the URL visible when appropriate; do not capture real passwords or sensitive data. Suggested evidence: `evidence/01-login.png`, `02-dashboard-admin.png`, `03-exam-setup.png`, `04-student-attempt.png`, `05-published-transcript.png`, `06-report-export.png`, and `07-access-denied.png`.

| ID  | Scenario / steps                                                                          | Expected result                                                                         |
| --- | ----------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------- |
| T01 | Sign in with each demo account and correct password                                       | Each role reaches the dashboard appropriate to their access                             |
| T02 | Sign in with a wrong password                                                             | Generic login error; no session is created                                              |
| T03 | Register student with valid name, unique email/student number, and 10+ character password | Student record is stored with a password hash; registration succeeds                    |
| T04 | Register using duplicate email or student number                                          | Helpful validation message; no duplicate row is created                                 |
| T05 | Submit missing/invalid email, short name, or short password                               | Validation feedback; no database write                                                  |
| T06 | Student opens admin URL `users.php` or instructor URL `grade.php`                         | Access is denied; no protected data is returned                                         |
| T07 | Admin creates subject and edits its name/code                                             | New row persists; edit form is prefilled; updated values display                        |
| T08 | Create subject using an existing code                                                     | Duplicate code rejected; existing row remains unchanged                                 |
| T09 | Create draft exam, add question types, publish after matching question-point sum          | Assessment becomes available only in the configured time window                         |
| T10 | Attempt to publish exam with zero questions or point sum different from total             | Publish blocked with a clear validation message                                         |
| T11 | Student starts an available exam and answers MCQ/true-false/short answer                  | Timer runs; server stores one attempt and answers; objective answer score is calculated |
| T12 | Student attempts a second start/submit for same exam                                      | Unique attempt constraint and application check prevent duplicate attempt               |
| T13 | Wait for timer expiration or alter the browser clock, then submit                         | Server-side deadline governs; expired answers are not accepted as on-time answers       |
| T14 | Instructor adjusts marks and chooses Save privately                                       | Score is stored but student transcript does not expose it                               |
| T15 | Instructor saves and publishes marks                                                      | Result appears on student's transcript with percentage and pass/fail outcome            |
| T16 | Upload valid JPEG/PNG/WebP profile image under 2 MB                                       | Randomized avatar path is stored and shown in account data                              |
| T17 | Upload executable, renamed non-image, or image over 2 MB                                  | Upload rejected; file is not accepted into avatar storage                               |
| T18 | Search users/exams/reports; navigate to another page                                      | Search filters records; page controls preserve relevant filter values                   |
| T19 | Export report CSV and open in a spreadsheet                                               | Only authorized published rows are exported; CSV headings/data are correct              |
| T20 | Submit a delete form and cancel confirmation                                              | No record is deleted                                                                    |
| T21 | Confirm deletion of a disposable subject with no exams                                    | Subject is removed; referenced subject deletion is rejected by FK protection            |
| T22 | Change password with wrong current password or mismatched confirmation                    | Validation error; existing password remains valid                                       |
| T23 | Change password with correct current password                                             | New password is hashed and works; old password no longer authenticates                  |
| T24 | Open transcript/report and use Print                                                      | Print-friendly view omits navigation and controls                                       |

For technical evidence, optionally inspect database rows via phpMyAdmin to verify role values, hashed passwords, attempt uniqueness, timestamps, answer marks, and publication status. Use synthetic data only.

## 5. Academic documentation blueprint (Chapters 1–5)

### Front matter

- Title page: institution, department, project title, candidate name/ID, supervisor, submission date.
- Declaration and approval/certification pages (use institution-prescribed wording).
- Dedication and acknowledgements (optional).
- Abstract: problem, approach, implemented features, testing outcomes, and conclusion.
- Table of contents; list of figures; list of tables; list of abbreviations.

### Chapter One — Introduction

**1.1 Background:** Describe the assessment and result-management context, including the need for reliable assessment delivery and timely feedback.

**1.2 Problem statement:** Explain the verified shortcomings in the target institution's current workflow (for example manual scheduling, paper-based marking, delays, or fragmented records). Support claims with locally collected evidence rather than presenting assumptions as facts.

**1.3 Aim and objectives:** Aim to design and implement a secure web-based examination and result management system. Objectives can include: requirements analysis; role-based access; subject/exam/question management; timed student assessment; grading and result publication; reporting/export; and functional/security testing.

**1.4 Research questions (optional):** How can assessment delivery be digitized? How can results be stored and published with access controls? How effectively does the system satisfy stakeholder requirements?

**1.5 Scope:** State the implemented roles (admin, instructor, student), exam lifecycle, supported question types, report, CSV export, profile/avatar, and the local XAMPP deployment boundary. State exclusions such as payment, remote proctoring, LMS integration, and institution-wide SSO.

**1.6 Significance:** Discuss potential benefits to students, instructors, administrators, and the institution. Phrase benefits as intended outcomes unless measured in user evaluation.

**1.7 Definition of terms:** Define assessment, attempt, RBAC, PDO, CRUD, and transcript.

### Chapter Two — System Analysis and Design

**2.1 Existing system:** Document the actual current process, stakeholders, tools, bottlenecks, and evidence (interviews, observation, document review). Avoid claiming a particular existing process without evidence.

**2.2 Proposed system:** Describe a centralized role-aware web application, normalized relational data, server-side validation, prepared database operations, time-bounded one-attempt assessment, and controlled publication.

**2.3 Requirements:**

- Functional: authentication/registration; user/subject/exam/question CRUD; exam scheduling; timed taking and submission; automatic objective grading; instructor mark adjustment/publication; transcripts; search/pagination; profile/password; avatar upload; print/CSV reports.
- Non-functional: security (least privilege, password hashing, CSRF, XSS escaping, prepared statements); usability; responsive presentation; maintainability; availability within local XAMPP; data integrity; performance suitable for a classroom-scale deployment.
- Constraints: PHP/MySQL availability, administrator-managed local server, no built-in mail delivery or online payment, and browser connectivity during an attempt.

**2.4 Use-case diagram structure:** Actors: Student, Instructor, Administrator. Student: register/sign in, edit profile, browse eligible exams, start/take/submit exam, view published transcript. Instructor: sign in, manage academic subjects/exams/questions, review attempts, adjust marks, publish results, view/export reports. Administrator: manage accounts/roles and all administrative workflows. Draw actor-to-use-case links and use `<<include>>` for authentication/authorization where appropriate.

**2.5 Activity flow:** Student signs in → server checks account and role → student chooses an active exam → server verifies schedule and no existing attempt → create attempt/start timestamp → browser displays timer/questions → submit or timer expiry → server checks attempt/deadline and grades objective questions → instructor reviews/adjusts if needed → instructor publishes → student sees transcript.

**2.6 ER design:** Use the ER outline above. Explain primary/foreign keys, unique email/student number, unique exam-student attempt, answer uniqueness per attempt/question, and delete/update policies. Include a rendered ER diagram with the submission.

**2.7 Interface design:** Include navigation, dashboard, validation/feedback, responsive layout, exam timer, grading form, and printable report wireframes/screenshots.

### Chapter Three — System Implementation

**3.1 Tools and technologies:** PHP 8.1+, MySQL/MariaDB, PDO, HTML5, CSS3, vanilla JavaScript, Apache/XAMPP, and phpMyAdmin.

**3.2 Database implementation:** Explain the six core tables (`users`, `subjects`, `exams`, `questions`, `attempts`, `answers`), column types, keys, constraints, indexes, seed records, and transaction use in exam submission/grading.

**3.3 Module implementation:** Describe bootstrap/DB access, authentication and authorization, CRUD pages, exam lifecycle, grading/publication, reports/CSV, file upload, and responsive UI. Reference the actual source tree and include selected non-secret code excerpts in the submitted report if required.

**3.4 Security implementation:** Explain `password_hash()`/`password_verify()`, PDO prepared queries, escaped output, CSRF, session ID regeneration, role checks, validation, safe uploads, spreadsheet injection handling, generic user-facing errors, and server-side timer validation.

**3.5 Screenshot checklist:** Login; student registration; admin dashboard; user/subject CRUD; exam schedule and question editor; student exam/timer; instructor grading queue; published transcript; report and CSV; profile/password; validation/access denial examples.

### Chapter Four — Testing and Results

**4.1 Test strategy:** Functional black-box tests, validation/duplicate tests, role authorization, attempt uniqueness/timing, upload checks, CSV/report checks, and browser print checks. Record test environment, browser, PHP/MySQL versions, and test date.

**4.2 Test cases and results:** Adapt the table in Section 4. Record actual observed result and Pass/Fail for every case; do not mark tests passed without running them.

**4.3 Results and discussion:** Summarize measured outcomes, defects found/fixed, and requirement coverage. Include redacted screenshots and database evidence. Distinguish observed test results from expected behavior.

**4.4 Limitations:** Local XAMPP is not a hardened public production deployment; exact-match short-answer grading is limited; no proctoring, email recovery, concurrent exam monitoring, or LMS integration; app operation depends on client-server connectivity.

### Chapter Five — Conclusion and Recommendations

**5.1 Conclusion:** Summarize implemented and verified objectives without overstating deployment or evaluation evidence.

**5.2 Recommendations:** Before real institutional use add HTTPS, production secrets and least-privilege DB credentials, backups, audit logs, stronger administrator controls/MFA, rate limiting, accessibility review, load/security testing, and operational monitoring.

**5.3 Future improvements:** Rubric/manual long-answer grading, question banks/randomization, exam assignments, import/export integrations, notifications, institutional SSO, analytics, localization, and proctoring subject to privacy review.

### References and appendices

Use the required citation style. Cite PHP/PDO/MySQL documentation and any literature or standards actually consulted. Appendices may include requirements instruments, schema listing, test evidence, user guide, and selected code listings. Do not include production passwords, real student records, or session secrets.

## 6. Important operational notes

This is a full local-development reference implementation, not a claim of security certification. Before internet-facing use, conduct a security review, configure HTTPS and secure secrets, set least-privilege database permissions, enable backups, and test the deployment. Ensure Apache has write permission to `uploads/avatars` while keeping executable content disabled. Keep PHP display errors disabled in production and monitor server logs.
