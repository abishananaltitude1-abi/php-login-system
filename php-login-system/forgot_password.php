<?php
session_start();

// If the user is already logged in, send them to the welcome page
if (isset($_SESSION["loggedin"]) && $_SESSION["loggedin"] === true) {
    header("location: welcome.php");
    exit;
}

require_once "config.php";
require_once "send_mail.php";

// Make sure the users table has an email column
$col_check = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'email'");
if ($col_check && mysqli_num_rows($col_check) === 0) {
    mysqli_query($conn, "ALTER TABLE users ADD COLUMN email VARCHAR(100) NULL AFTER username");
}
if ($col_check) {
    mysqli_free_result($col_check);
}

// Create the password_resets table to store hashed 6-digit OTPs safely
$create_reset_sql = "CREATE TABLE IF NOT EXISTS password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    email VARCHAR(100) NOT NULL,
    otp_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)";
mysqli_query($conn, $create_reset_sql);

// Allow user to go back to Step 1
if (isset($_GET["restart"]) && $_GET["restart"] == "1") {
    unset($_SESSION["reset_email"]);
    header("location: forgot_password.php");
    exit;
}

// Track which step we are on: "request" (Step 1) or "verify" (Step 2)
$step = isset($_SESSION["reset_email"]) ? "verify" : "request";

$email = $_SESSION["reset_email"] ?? "";
$email_err = $otp_err = $password_err = $confirm_password_err = "";
$general_err = $info_msg = "";

if ($step === "verify") {
    $info_msg = "We sent a 6-digit OTP code to " . $email . ". Enter it below within 10 minutes.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    // ==========================================
    // STEP 1: Send 6-Digit OTP to User's Email
    // ==========================================
    if ($action === "send_otp") {
        $input_email = trim($_POST["email"] ?? "");

        if (empty($input_email)) {
            $email_err = "Please enter your registered email address.";
        } elseif (!filter_var($input_email, FILTER_VALIDATE_EMAIL)) {
            $email_err = "Please enter a valid email address.";
        } else {
            // Find the user with this email (block admin from public reset)
            $sql = "SELECT username, email FROM users WHERE email = ? AND username != 'admin' LIMIT 1";
            if ($stmt = mysqli_prepare($conn, $sql)) {
                mysqli_stmt_bind_param($stmt, "s", $input_email);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_store_result($stmt);
                    if (mysqli_stmt_num_rows($stmt) === 1) {
                        mysqli_stmt_bind_result($stmt, $found_username, $found_email);
                        mysqli_stmt_fetch($stmt);
                        mysqli_stmt_close($stmt);

                        // Generate a random 6-digit OTP code
                        $otp_code = str_pad((string)random_int(0, 999999), 6, "0", STR_PAD_LEFT);
                        $otp_hash = password_hash($otp_code, PASSWORD_DEFAULT);
                        $expires_at = date("Y-m-d H:i:s", strtotime("+10 minutes"));

                        // Remove any previous OTP for this email
                        if ($del_stmt = mysqli_prepare($conn, "DELETE FROM password_resets WHERE email = ?")) {
                            mysqli_stmt_bind_param($del_stmt, "s", $found_email);
                            mysqli_stmt_execute($del_stmt);
                            mysqli_stmt_close($del_stmt);
                        }

                        // Save the new hashed OTP in the database
                        $ins_sql = "INSERT INTO password_resets (username, email, otp_hash, expires_at) VALUES (?, ?, ?, ?)";
                        if ($ins_stmt = mysqli_prepare($conn, $ins_sql)) {
                            mysqli_stmt_bind_param($ins_stmt, "ssss", $found_username, $found_email, $otp_hash, $expires_at);
                            mysqli_stmt_execute($ins_stmt);
                            mysqli_stmt_close($ins_stmt);
                        }

                        // Send the OTP email using Gmail SMTP
                        $mail_result = send_otp_email($found_email, $found_username, $otp_code);
                        if ($mail_result["success"]) {
                            $_SESSION["reset_email"] = $found_email;
                            mysqli_close($conn);
                            header("location: forgot_password.php");
                            exit;
                        } else {
                            $general_err = $mail_result["error"];
                        }
                    } else {
                        mysqli_stmt_close($stmt);
                        $email_err = "No student account found with that email address.";
                    }
                } else {
                    mysqli_stmt_close($stmt);
                }
            }
        }
    }

    // ==========================================
    // STEP 2: Verify OTP and Update Password
    // ==========================================
    if ($action === "verify_otp" && isset($_SESSION["reset_email"])) {
        $step = "verify";
        $reset_email = $_SESSION["reset_email"];

        $input_otp = trim($_POST["otp_code"] ?? "");
        $input_password = trim($_POST["new_password"] ?? "");
        $input_confirm = trim($_POST["confirm_password"] ?? "");

        if (empty($input_otp) || !preg_match('/^[0-9]{6}$/', $input_otp)) {
            $otp_err = "Please enter the 6-digit OTP code from your email.";
        }

        if (empty($input_password)) {
            $password_err = "Please enter a new password.";
        } elseif (strlen($input_password) < 6) {
            $password_err = "Password must have at least 6 characters.";
        }

        if (empty($input_confirm)) {
            $confirm_password_err = "Please confirm your new password.";
        } elseif (empty($password_err) && $input_password !== $input_confirm) {
            $confirm_password_err = "Passwords did not match.";
        }

        if (empty($otp_err) && empty($password_err) && empty($confirm_password_err)) {
            // Check the stored OTP and make sure it has not expired
            $check_sql = "SELECT id, username, otp_hash, expires_at FROM password_resets WHERE email = ? ORDER BY id DESC LIMIT 1";
            if ($stmt = mysqli_prepare($conn, $check_sql)) {
                mysqli_stmt_bind_param($stmt, "s", $reset_email);
                if (mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_store_result($stmt);
                    if (mysqli_stmt_num_rows($stmt) === 1) {
                        mysqli_stmt_bind_result($stmt, $reset_id, $reset_username, $stored_otp_hash, $expires_at);
                        mysqli_stmt_fetch($stmt);
                        mysqli_stmt_close($stmt);

                        if (strtotime($expires_at) < time()) {
                            $otp_err = "This OTP code has expired. Please request a new one.";
                        } elseif (!password_verify($input_otp, $stored_otp_hash)) {
                            $otp_err = "Incorrect OTP code. Please check your email and try again.";
                        } else {
                            // OTP is valid! Hash and save the new password
                            $new_hash = password_hash($input_password, PASSWORD_DEFAULT);
                            $upd_sql = "UPDATE users SET password = ? WHERE username = ? AND email = ?";
                            if ($upd_stmt = mysqli_prepare($conn, $upd_sql)) {
                                mysqli_stmt_bind_param($upd_stmt, "sss", $new_hash, $reset_username, $reset_email);
                                mysqli_stmt_execute($upd_stmt);
                                mysqli_stmt_close($upd_stmt);
                            }

                            // Delete the used OTP record so it cannot be reused
                            if ($del_stmt = mysqli_prepare($conn, "DELETE FROM password_resets WHERE email = ?")) {
                                mysqli_stmt_bind_param($del_stmt, "s", $reset_email);
                                mysqli_stmt_execute($del_stmt);
                                mysqli_stmt_close($del_stmt);
                            }

                            unset($_SESSION["reset_email"]);
                            mysqli_close($conn);
                            header("location: login.php?reset=1");
                            exit;
                        }
                    } else {
                        mysqli_stmt_close($stmt);
                        $otp_err = "No active OTP found. Please request a new code.";
                    }
                } else {
                    mysqli_stmt_close($stmt);
                }
            }
        }
    }
}

mysqli_close($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - PHP Login System</title>
    <!-- Link to CSS file -->
    <link rel="stylesheet" href="style.css?v=<?php echo filemtime('style.css'); ?>">
</head>
<body>
    <!-- Main box centered on the page with blue corner circles -->
    <div class="auth-page">
        <!-- Two-side card -->
        <div class="split-card">

            <!-- LEFT SIDE: Email OTP Password Reset Form -->
            <div class="form-panel">
                <p class="welcome-small">Secure Password Reset</p>
                <h1 class="brand-title">
                    <svg class="brand-icon" viewBox="0 0 36 20">
                        <path d="M10 15c-3.3 0-6-2.2-6-5s2.7-5 6-5c4.5 0 7.5 10 12 10 3.3 0 6-2.2 6-5s-2.7-5-6-5c-4.5 0-7.5 10-12 10z"/>
                    </svg>
                    INFINITY
                </h1>

                <?php if (!empty($general_err)): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($general_err); ?></div>
                <?php endif; ?>

                <?php if ($step === "request"): ?>
                    <!-- STEP 1 FORM: Ask for registered email -->
                    <p class="subtitle">Enter your registered email address and we will send you a 6-digit OTP code.</p>

                    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" novalidate>
                        <input type="hidden" name="action" value="send_otp">

                        <!-- Email input -->
                        <div class="form-group">
                            <div class="input-box">
                                <svg class="input-icon" viewBox="0 0 24 24">
                                    <rect x="3" y="5" width="18" height="14" rx="2"/>
                                    <path d="M3 7l9 6 9-6"/>
                                </svg>
                                <input type="email" id="email" name="email" placeholder="Registered Email Address" class="<?php echo !empty($email_err) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($_POST['email'] ?? $email); ?>">
                            </div>
                            <?php if (!empty($email_err)): ?>
                                <span class="error"><?php echo htmlspecialchars($email_err); ?></span>
                            <?php endif; ?>
                        </div>

                        <!-- Blue send OTP button -->
                        <button type="submit" class="btn-primary">Send OTP Code</button>
                    </form>

                <?php else: ?>
                    <!-- STEP 2 FORM: Verify 6-digit OTP and set new password -->
                    <div class="alert alert-success"><?php echo htmlspecialchars($info_msg); ?></div>

                    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" novalidate>
                        <input type="hidden" name="action" value="verify_otp">

                        <!-- 6-digit OTP input -->
                        <div class="form-group">
                            <div class="input-box">
                                <svg class="input-icon" viewBox="0 0 24 24">
                                    <path d="M12 2l7 4v6c0 5-3.5 9-7 10-3.5-1-7-5-7-10V6l7-4z"/>
                                </svg>
                                <input type="text" id="otp_code" name="otp_code" maxlength="6" placeholder="6-Digit OTP Code" class="<?php echo !empty($otp_err) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($_POST['otp_code'] ?? ''); ?>">
                            </div>
                            <?php if (!empty($otp_err)): ?>
                                <span class="error"><?php echo htmlspecialchars($otp_err); ?></span>
                            <?php endif; ?>
                        </div>

                        <!-- New Password input -->
                        <div class="form-group">
                            <div class="input-box">
                                <svg class="input-icon" viewBox="0 0 24 24">
                                    <rect x="5" y="11" width="14" height="9" rx="2"/>
                                    <path d="M8 11V7a4 4 0 0 1 8 0v4"/>
                                </svg>
                                <input type="password" id="new_password" name="new_password" placeholder="New Password" class="<?php echo !empty($password_err) ? 'is-invalid' : ''; ?>">
                            </div>
                            <span class="helper-text">Use at least 6 characters.</span>
                            <?php if (!empty($password_err)): ?>
                                <span class="error"><?php echo htmlspecialchars($password_err); ?></span>
                            <?php endif; ?>

                            <!-- Checkbox to show or hide password -->
                            <div class="checkbox-group">
                                <input type="checkbox" id="show_password" onclick="togglePassword()">
                                <label for="show_password">Show Password</label>
                            </div>
                        </div>

                        <!-- Confirm New Password input -->
                        <div class="form-group">
                            <div class="input-box">
                                <svg class="input-icon" viewBox="0 0 24 24">
                                    <rect x="5" y="11" width="14" height="9" rx="2"/>
                                    <path d="M8 11V7a4 4 0 0 1 8 0v4"/>
                                </svg>
                                <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm New Password" class="<?php echo !empty($confirm_password_err) ? 'is-invalid' : ''; ?>">
                            </div>
                            <?php if (!empty($confirm_password_err)): ?>
                                <span class="error"><?php echo htmlspecialchars($confirm_password_err); ?></span>
                            <?php endif; ?>
                        </div>

                        <!-- Blue verify and reset button -->
                        <button type="submit" class="btn-primary">Verify &amp; Reset Password</button>
                    </form>

                    <p class="footer-link"><a href="forgot_password.php?restart=1">Use a different email</a></p>
                <?php endif; ?>

                <!-- Link back to login page -->
                <p class="footer-link">Remember your password? <a href="login.php">Sign In</a></p>
            </div>

            <!-- Right side blue banner -->
            <div class="brand-panel">
                <div class="brand-panel-content">
                    <svg class="brand-panel-icon" viewBox="0 0 36 20">
                        <path d="M10 15c-3.3 0-6-2.2-6-5s2.7-5 6-5c4.5 0 7.5 10 12 10 3.3 0 6-2.2 6-5s-2.7-5-6-5c-4.5 0-7.5 10-12 10z"/>
                    </svg>
                    <h2>INFINITY</h2>
                    <p>Your account is protected with Email OTP verification. Only the owner of the registered email can reset the password.</p>
                </div>
            </div>

        </div>
    </div>

    <!-- Simple JavaScript function to show or hide the password fields -->
    <script>
        function togglePassword() {
            var newPass = document.getElementById("new_password");
            var confirmPass = document.getElementById("confirm_password");

            if (newPass && confirmPass) {
                if (newPass.type === "password") {
                    newPass.type = "text";
                    confirmPass.type = "text";
                } else {
                    newPass.type = "password";
                    confirmPass.type = "password";
                }
            }
        }
    </script>
</body>
</html>
