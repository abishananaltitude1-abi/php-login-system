# PHP & MySQL Login System

A simple and secure user authentication system built with PHP, MySQL, HTML, CSS, and JavaScript. In addition to core registration, login, and session protection, this project includes an email-based OTP password reset flow.

Developed as part of **Training Task 03** for the Junior Web Developer Internship at Prime One Global.

## Demo Video
* **Screencast Walkthrough:** [Watch Demo Video on Google Drive](https://drive.google.com/drive/folders/1_1KBCR1nZau-IvEA3fsZM4TLJZWPL2W7?usp=sharing)

## Tutorial Reference
* [PHP Login System Tutorial (YouTube)](https://www.youtube.com/watch?v=gCo6JqGMi30)

## Features
* **User Registration (`register.php`):** Validates user input, checks for duplicate usernames/emails, and hashes passwords using `password_hash()`.
* **User Login (`login.php`):** Verifies credentials using `password_verify()` and initializes a secure PHP session.
* **Protected Dashboard (`welcome.php`):** Restricts page access to logged-in users via `$_SESSION` and redirects unauthenticated visitors to `login.php`.
* **Forgot Password & OTP Reset (`forgot_password.php` & `send_mail.php`):** Sends a one-time verification code (OTP) via Gmail SMTP so users can securely reset forgotten passwords.
* **Secure Logout (`logout.php`):** Clears session variables, destroys the session (`session_destroy()`), and redirects back to the login page.
* **SQL Injection & XSS Protection:** Uses prepared SQL statements (`mysqli_prepare`) and `htmlspecialchars()` output escaping.
* **Clean Custom UI (`style.css`):** Responsive layout with custom styling and a simple **Show Password** toggle.

## Project Structure
```text
php-login-system/
├── images/                  # UI icons and visual assets
├── screenshots/             # Project screenshots for documentation
│   ├── 01-database-table.png
│   ├── 02-register.png
│   ├── 03-login.png
│   ├── 04-welcome-dashboard.png
│   └── 05-logout-redirect.png
├── .gitignore               # Excludes sensitive local credentials (mail_config.php)
├── config.php               # MySQL database connection settings
├── forgot_password.php      # Password reset request and OTP verification flow
├── login.php                # User authentication page
├── logout.php               # Session destruction and redirect script
├── mail_config.example.php  # Template for Gmail SMTP configuration
├── register.php             # New user registration page
├── send_mail.php            # Helper script to dispatch OTP emails
├── style.css                # Shared stylesheet for all pages
├── welcome.php              # Session-protected user dashboard
└── README.md                # Project documentation
```

## How to Set Up and Run Locally

1. **Clone the repository** into your XAMPP `htdocs` folder:
   ```bash
   cd C:\xampp\htdocs
   git clone https://github.com/abishananaltitude1-abi/php-login-system.git
   ```

2. **Start XAMPP services:** Open the **XAMPP Control Panel** and start **Apache** and **MySQL**.

3. **Create the MySQL database and table:**
   * Open `http://localhost/phpmyadmin` in your browser.
   * Create a database named `demo`.
   * Select the `demo` database, open the **SQL** tab, and run the table creation query:
     ```sql
     CREATE TABLE users (
         id INT NOT NULL PRIMARY KEY AUTO_INCREMENT,
         username VARCHAR(50) NOT NULL UNIQUE,
         email VARCHAR(100) NOT NULL UNIQUE,
         password VARCHAR(255) NOT NULL,
         created_at DATETIME DEFAULT CURRENT_TIMESTAMP
     );
     ```
     *(Note: Adjust the `email` or OTP columns to match your exact `demo.users` table structure.)*

4. **Configure Database & Email Settings:**
   * Confirm `config.php` matches your local MySQL settings (`DB_SERVER = 'localhost'`, `DB_USERNAME = 'root'`, `DB_PASSWORD = ''`, `DB_NAME = 'demo'`).
   * Copy `mail_config.example.php` to `mail_config.php` and add your Gmail address and 16-character Google App Password to enable OTP email delivery.

5. **Run the application:** Open your browser and navigate to:
   ```text
   http://localhost/php-login-system/register.php
   ```
## Author
* **Abishanan Pathmarajah** — Junior Web Developer Intern (Mentor: Gajananan)
