# Online Quiz & E-Learning System

Final System Project for **IT 307 – Event-Driven Programming** (First Semester, A.Y. 2026–2027)  
**Author:** Erika D. Rimando (`BSIT-3D`)  
**Instructor:** Jefferson S. Itaok

---

## Overview

The **Online Quiz & E-Learning System** is a role-based web application built with PHP, MySQL, Vanilla JavaScript, and Bootstrap 5 that streamlines class management, subject-aligned quiz creation, timed online assessments, automated scoring, and gradebook computation across **Administrator**, **Teacher**, and **Student** portals.

### Key Highlights
- **Event-Driven Architecture (`QuizEventManager`):** Implements custom publisher/subscriber event dispatching (`assets/js/quiz_take.js`) where a single `quizSubmitted` event triggers multiple decoupled named handlers (`handleShowResultModal`, `handleUpdateDashboardStats`, `handleShowToastNotification`) plus a lambda audit logger.
- **External REST API Integration (Google Gemini API):** Teachers can generate subject-specific quiz ideas (`action=suggest_quiz`) and structured multiple-choice questions (`action=generate_ai`) via server-side PHP cURL (`ajax/quiz.php`) using structured JSON schema output and automatic model fallback.
- **Role-Based Access & Security:** Prepared SQL statements (`includes/db.php`), hardened session cookies (`HttpOnly`, `SameSite=Lax`), automatic CSRF token verification across all mutating `fetch()` requests, transactional attempt-limit locking (`FOR UPDATE`), and in-place quiz question upserts that preserve historical student answer reviews.

---

## Project Structure

```text
quiz_final/
├── admin/                  # Administrator portal (Dashboard, Teachers, Sections, Classes, Students, Enrollments)
├── teacher/                # Teacher portal (Dashboard, My Classes, Students, Quizzes, Results, Gradebook, Reports)
├── student/                # Student portal (Dashboard, My Classes, Quizzes, My Results, My Grades)
├── ajax/                   # JSON REST/AJAX endpoints (auth, quiz + Gemini AI, student_quiz, subject, section, grades)
├── includes/               # Core config, DB wrapper, grading engine, CSRF/session helpers, shared modals
│   └── secrets.example.php # Template for local API & remote DB credentials
├── assets/
│   ├── css/style.css       # Custom responsive UI stylesheet
│   └── js/                 # Vanilla JS modules (main, quiz_builder, quiz_take, enrollment, teacher_subjects)
├── migrations/             # Incremental SQL schema migrations
├── database.sql            # Base MySQL database schema
└── index.php               # Authentication entry point
```

---

## Local Setup (XAMPP)

1. Place this repository inside `C:\xampp\htdocs\quiz_final` and start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Create a MySQL database named `quiz_platform` in phpMyAdmin and import `database.sql`. *(Any incremental columns/tables are verified automatically on first load via `ensure_schema_columns()`.)*
3. Copy `includes/secrets.example.php` to `includes/secrets.local.php` and set your **Google Gemini API key** (`GEMINI_API_KEY`) from [Google AI Studio](https://aistudio.google.com/apikey).
4. Open `http://localhost/quiz_final` in your browser and sign in.
