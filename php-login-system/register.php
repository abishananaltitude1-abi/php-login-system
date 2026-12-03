<?php
require_once "config.php";

// Make sure the users table has an email column for password reset OTPs
$col_check = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'email'");
if ($col_check && mysqli_num_rows($col_check) === 0) {
    mysqli_query($conn, "ALTER TABLE users ADD COLUMN email VARCHAR(100) NULL AFTER username");
}
if ($col_check) {
    mysqli_free_result($col_check);
}

$username = $email = $password = $confirm_password = "";
$username_err = $email_err = $password_err = $confirm_password_err = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Validate username
    $input_username = trim($_POST["username"] ?? "");
    if (empty($input_username)) {
        $username_err = "Please enter a username.";
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $input_username)) {
        $username_err = "Username can only contain letters, numbers, and underscores.";
    } else {
        $sql = "SELECT id FROM users WHERE username = ?";
        if ($stmt = mysqli_prepare($conn, $sql)) {
            mysqli_stmt_bind_param($stmt, "s", $param_username);
            $param_username = $input_username;

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_store_result($stmt);
                if (mysqli_stmt_num_rows($stmt) > 0) {
                    $username_err = "This username is already taken.";
                } else {
                    $username = $input_username;
                }
            } else {
                echo "Something went wrong. Please try again later.";
            }
            mysqli_stmt_close($stmt);
        }
    }

    // Validate email
    $input_email = trim($_POST["email"] ?? "");
    if (empty($input_email)) {
        $email_err = "Please enter your email address.";
    } elseif (!filter_var($input_email, FILTER_VALIDATE_EMAIL)) {
        $email_err = "Please enter a valid email address.";
    } else {
        $sql = "SELECT id FROM users WHERE email = ?";
        if ($stmt = mysqli_prepare($conn, $sql)) {
            mysqli_stmt_bind_param($stmt, "s", $input_email);
            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_store_result($stmt);
                if (mysqli_stmt_num_rows($stmt) > 0) {
                    $email_err = "This email is already registered.";
                } else {
                    $email = $input_email;
                }
            }
            mysqli_stmt_close($stmt);
        }
    }

    // Validate password
    $input_password = trim($_POST["password"] ?? "");
    if (empty($input_password)) {
        $password_err = "Please enter a password.";
    } elseif (strlen($input_password) < 6) {
        $password_err = "Password must have at least 6 characters.";
    } else {
        $password = $input_password;
    }

    // Validate confirm password
    $input_confirm_password = trim($_POST["confirm_password"] ?? "");
    if (empty($input_confirm_password)) {
        $confirm_password_err = "Please confirm your password.";
    } else {
        $confirm_password = $input_confirm_password;
        if (empty($password_err) && ($password !== $confirm_password)) {
            $confirm_password_err = "Passwords did not match.";
        }
    }

    // Insert into database if no validation errors
    if (empty($username_err) && empty($email_err) && empty($password_err) && empty($confirm_password_err)) {
        $sql = "INSERT INTO users (username, email, password) VALUES (?, ?, ?)";
        if ($stmt = mysqli_prepare($conn, $sql)) {
            mysqli_stmt_bind_param($stmt, "sss", $param_username, $param_email, $param_password);

            $param_username = $username;
            $param_email = $email;
            $param_password = password_hash($password, PASSWORD_DEFAULT);

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                mysqli_close($conn);
                header("location: login.php?registered=1");
                exit;
            } else {
                echo "Something went wrong. Please try again later.";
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
    <title>Register - PHP Login System</title>
    <!-- Link to CSS file -->
    <link rel="stylesheet" href="style.css?v=<?php echo filemtime('style.css'); ?>">
</head>
<body>
    <!-- Main box centered on the page with blue corner circles -->
    <div class="auth-page">
        <!-- Two-side card -->
        <div class="split-card">

            <!-- LEFT SIDE: Registration Form -->
            <div class="form-panel">
                <p class="welcome-small">Create Account</p>
                <h1 class="brand-title">
                    <!-- Simple inline infinity SVG icon -->
                    <svg class="brand-icon" viewBox="0 0 36 20">
                        <path d="M10 15c-3.3 0-6-2.2-6-5s2.7-5 6-5c4.5 0 7.5 10 12 10 3.3 0 6-2.2 6-5s-2.7-5-6-5c-4.5 0-7.5 10-12 10z"/>
                    </svg>
                    INFINITY
                </h1>
                <p class="subtitle">Sign up to create a new account and get started right away.</p>

                <!-- Registration form submits back to this same PHP file -->
                <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" novalidate>

                    <!-- Username pill input with user icon -->
                    <div class="form-group">
                        <div class="input-box">
                            <svg class="input-icon" viewBox="0 0 24 24">
                                <circle cx="12" cy="8" r="4"/>
                                <path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/>
                            </svg>
                            <input type="text" id="username" name="username" placeholder="Username" class="<?php echo !empty($username_err) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($username ?: ($_POST['username'] ?? '')); ?>">
                        </div>
                        <?php if (!empty($username_err)): ?>
                            <span class="error"><?php echo htmlspecialchars($username_err); ?></span>
                        <?php endif; ?>
                    </div>

                    <!-- Email pill input with envelope icon -->
                    <div class="form-group">
                        <div class="input-box">
                            <svg class="input-icon" viewBox="0 0 24 24">
                                <rect x="3" y="5" width="18" height="14" rx="2"/>
                                <path d="M3 7l9 6 9-6"/>
                            </svg>
                            <input type="email" id="email" name="email" placeholder="Email Address" class="<?php echo !empty($email_err) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($email ?: ($_POST['email'] ?? '')); ?>">
                        </div>
                        <?php if (!empty($email_err)): ?>
                            <span class="error"><?php echo htmlspecialchars($email_err); ?></span>
                        <?php endif; ?>
                    </div>

                    <!-- Password pill input with lock icon, helper note, and Show Password toggle -->
                    <div class="form-group">
                        <div class="input-box">
                            <svg class="input-icon" viewBox="0 0 24 24">
                                <rect x="5" y="11" width="14" height="9" rx="2"/>
                                <path d="M8 11V7a4 4 0 0 1 8 0v4"/>
                            </svg>
                            <input type="password" id="password" name="password" placeholder="Password" class="<?php echo !empty($password_err) ? 'is-invalid' : ''; ?>">
                        </div>
                        <span class="helper-text">Use at least 6 characters.</span>
                        <?php if (!empty($password_err)): ?>
                            <span class="error"><?php echo htmlspecialchars($password_err); ?></span>
                        <?php endif; ?>

                        <!-- Checkbox to toggle password visibility -->
                        <div class="checkbox-group">
                            <input type="checkbox" id="show_password" onclick="togglePassword()">
                            <label for="show_password">Show Password</label>
                        </div>
                    </div>

                    <!-- Confirm Password pill input with lock icon -->
                    <div class="form-group">
                        <div class="input-box">
                            <svg class="input-icon" viewBox="0 0 24 24">
                                <rect x="5" y="11" width="14" height="9" rx="2"/>
                                <path d="M8 11V7a4 4 0 0 1 8 0v4"/>
                            </svg>
                            <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm Password" class="<?php echo !empty($confirm_password_err) ? 'is-invalid' : ''; ?>">
                        </div>
                        <?php if (!empty($confirm_password_err)): ?>
                            <span class="error"><?php echo htmlspecialchars($confirm_password_err); ?></span>
                        <?php endif; ?>
                    </div>

                    <!-- Blue register button -->
                    <button type="submit" class="btn-primary">Sign Up</button>
                </form>

                <!-- Centered link to the login page -->
                <p class="footer-link">Already have an account? <a href="login.php">Sign In</a></p>
            </div>

            <!-- Right side blue banner -->
            <div class="brand-panel">
                <div class="brand-panel-content">
                    <svg class="brand-panel-icon" viewBox="0 0 36 20">
                        <path d="M10 15c-3.3 0-6-2.2-6-5s2.7-5 6-5c4.5 0 7.5 10 12 10 3.3 0 6-2.2 6-5s-2.7-5-6-5c-4.5 0-7.5 10-12 10z"/>
                    </svg>
                    <h2>INFINITY</h2>
                    <p>Join us today! Create your account with a secure hashed password to access the dashboard.</p>
                </div>
            </div>

        </div>
    </div>

    <!-- Simple JavaScript function to show or hide the password fields -->
    <script>
        function togglePassword() {
            var passwordInput = document.getElementById("password");
            var confirmInput = document.getElementById("confirm_password");

            if (passwordInput.type === "password") {
                passwordInput.type = "text";
                confirmInput.type = "text";
            } else {
                passwordInput.type = "password";
                confirmInput.type = "password";
            }
        }
    </script>
</body>
</html>
