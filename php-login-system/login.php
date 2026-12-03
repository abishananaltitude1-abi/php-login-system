<?php
session_start();

// Redirect already logged-in users to the welcome page
if (isset($_SESSION["loggedin"]) && $_SESSION["loggedin"] === true) {
    header("location: welcome.php");
    exit;
}

require_once "config.php";

// Make sure the users table has an email column so users can log in with email too
$col_check = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'email'");
if ($col_check && mysqli_num_rows($col_check) === 0) {
    mysqli_query($conn, "ALTER TABLE users ADD COLUMN email VARCHAR(100) NULL AFTER username");
}
if ($col_check) {
    mysqli_free_result($col_check);
}

// Ensure the default admin account (admin / admin@123) exists in the users table
$check_admin_sql = "SELECT id FROM users WHERE username = 'admin' LIMIT 1";
$admin_result = mysqli_query($conn, $check_admin_sql);
if ($admin_result && mysqli_num_rows($admin_result) === 0) {
    $admin_pass_hash = password_hash("admin@123", PASSWORD_DEFAULT);
    $insert_admin_sql = "INSERT INTO users (username, password) VALUES ('admin', ?)";
    if ($admin_stmt = mysqli_prepare($conn, $insert_admin_sql)) {
        mysqli_stmt_bind_param($admin_stmt, "s", $admin_pass_hash);
        mysqli_stmt_execute($admin_stmt);
        mysqli_stmt_close($admin_stmt);
    }
}
if ($admin_result) {
    mysqli_free_result($admin_result);
}

$username = $password = "";
$username_err = $password_err = $login_err = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Check if username or email is empty
    if (empty(trim($_POST["username"] ?? ""))) {
        $username_err = "Please enter your username or email.";
    } else {
        $username = trim($_POST["username"]);
    }

    // Check if password is empty
    if (empty(trim($_POST["password"] ?? ""))) {
        $password_err = "Please enter your password.";
    } else {
        $password = trim($_POST["password"]);
    }

    // Validate credentials (match either username or email)
    if (empty($username_err) && empty($password_err)) {
        $sql = "SELECT id, username, password FROM users WHERE username = ? OR email = ? LIMIT 1";
        if ($stmt = mysqli_prepare($conn, $sql)) {
            mysqli_stmt_bind_param($stmt, "ss", $param_login, $param_login);
            $param_login = $username;

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_store_result($stmt);

                if (mysqli_stmt_num_rows($stmt) === 1) {
                    mysqli_stmt_bind_result($stmt, $id, $db_username, $hashed_password);
                    if (mysqli_stmt_fetch($stmt)) {
                        if (password_verify($password, $hashed_password)) {
                            session_regenerate_id(true);
                            $_SESSION["loggedin"] = true;
                            $_SESSION["id"] = $id;
                            $_SESSION["username"] = $db_username;
                            $_SESSION["role"] = ($db_username === "admin") ? "admin" : "student";

                            mysqli_stmt_close($stmt);
                            mysqli_close($conn);
                            header("location: welcome.php");
                            exit;
                        } else {
                            $login_err = "Invalid username/email or password.";
                        }
                    }
                } else {
                    $login_err = "Invalid username/email or password.";
                }
            } else {
                $login_err = "Something went wrong. Please try again later.";
            }

            mysqli_stmt_close($stmt);
        }
    }

    mysqli_close($conn);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - PHP Login System</title>
    <!-- Link to CSS file -->
    <link rel="stylesheet" href="style.css?v=<?php echo filemtime('style.css'); ?>">
</head>
<body>
    <!-- Main box centered on the page with blue corner circles -->
    <div class="auth-page">
        <!-- Two-side card -->
        <div class="split-card">

            <!-- LEFT SIDE: Login Form -->
            <div class="form-panel">
                <p class="welcome-small">Welcome To</p>
                <h1 class="brand-title">
                    <!-- Simple inline infinity SVG icon -->
                    <svg class="brand-icon" viewBox="0 0 36 20">
                        <path d="M10 15c-3.3 0-6-2.2-6-5s2.7-5 6-5c4.5 0 7.5 10 12 10 3.3 0 6-2.2 6-5s-2.7-5-6-5c-4.5 0-7.5 10-12 10z"/>
                    </svg>
                    INFINITY
                </h1>
                <p class="subtitle">Log in to access your account and manage your session securely.</p>

                <!-- Green alert banner shown after a successful registration or password reset -->
                <?php if (isset($_GET["registered"]) && $_GET["registered"] == "1"): ?>
                    <div class="alert alert-success">Account created successfully. Please log in.</div>
                <?php endif; ?>

                <?php if (isset($_GET["reset"]) && $_GET["reset"] == "1"): ?>
                    <div class="alert alert-success">Password reset successfully. Please log in with your new password.</div>
                <?php endif; ?>

                <!-- Red alert banner shown when login credentials are invalid -->
                <?php if (!empty($login_err)): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($login_err); ?></div>
                <?php endif; ?>

                <!-- Login form submits back to this same PHP file -->
                <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" novalidate>

                    <!-- Username or Email pill input with user icon -->
                    <div class="form-group">
                        <div class="input-box">
                            <svg class="input-icon" viewBox="0 0 24 24">
                                <circle cx="12" cy="8" r="4"/>
                                <path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/>
                            </svg>
                            <input type="text" id="username" name="username" placeholder="Username or Email" class="<?php echo !empty($username_err) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($username); ?>">
                        </div>
                        <?php if (!empty($username_err)): ?>
                            <span class="error"><?php echo htmlspecialchars($username_err); ?></span>
                        <?php endif; ?>
                    </div>

                    <!-- Password pill input with lock icon and Show Password checkbox -->
                    <div class="form-group">
                        <div class="input-box">
                            <svg class="input-icon" viewBox="0 0 24 24">
                                <rect x="5" y="11" width="14" height="9" rx="2"/>
                                <path d="M8 11V7a4 4 0 0 1 8 0v4"/>
                            </svg>
                            <input type="password" id="password" name="password" placeholder="Password" class="<?php echo !empty($password_err) ? 'is-invalid' : ''; ?>">
                        </div>
                        <?php if (!empty($password_err)): ?>
                            <span class="error"><?php echo htmlspecialchars($password_err); ?></span>
                        <?php endif; ?>

                        <!-- Show Password checkbox and Forgot Password link -->
                        <div class="form-options-row">
                            <div class="checkbox-group">
                                <input type="checkbox" id="show_password" onclick="togglePassword()">
                                <label for="show_password">Show Password</label>
                            </div>
                            <a href="forgot_password.php" class="forgot-link">Forgot Password?</a>
                        </div>
                    </div>

                    <!-- Blue login button -->
                    <button type="submit" class="btn-primary">Sign In</button>
                </form>

                <!-- Centered link to the registration page -->
                <p class="footer-link">Don't have an account? <a href="register.php">Sign Up Now</a></p>
            </div>

            <!-- Right side blue banner -->
            <div class="brand-panel">
                <div class="brand-panel-content">
                    <svg class="brand-panel-icon" viewBox="0 0 36 20">
                        <path d="M10 15c-3.3 0-6-2.2-6-5s2.7-5 6-5c4.5 0 7.5 10 12 10 3.3 0 6-2.2 6-5s-2.7-5-6-5c-4.5 0-7.5 10-12 10z"/>
                    </svg>
                    <h2>INFINITY</h2>
                    <p>Welcome back! Sign in with your username or email to enter your secure PHP dashboard.</p>
                </div>
            </div>

        </div>
    </div>

    <!-- Simple JavaScript function to show or hide the password -->
    <script>
        function togglePassword() {
            var passwordInput = document.getElementById("password");

            if (passwordInput.type === "password") {
                passwordInput.type = "text";
            } else {
                passwordInput.type = "password";
            }
        }
    </script>
</body>
</html>
