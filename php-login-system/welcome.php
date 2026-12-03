<?php
session_start();

// Redirect unauthenticated users back to login.php
if (!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true) {
    header("location: login.php");
    exit;
}

// Check if the logged-in user is the admin
$is_admin = (isset($_SESSION["role"]) && $_SESSION["role"] === "admin") || ($_SESSION["username"] === "admin");

// Admin-only variables and database logic
$edit_id = 0;
$student_name = $email = $course = "";
$name_err = $email_err = $course_err = "";
$students = [];

if ($is_admin) {
    // Connect to the MySQL database
    require_once "config.php";

    // Automatically create the students table if it does not exist yet
    $create_table_sql = "CREATE TABLE IF NOT EXISTS students (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_name VARCHAR(100) NOT NULL,
        email VARCHAR(100) NOT NULL,
        course VARCHAR(100) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    mysqli_query($conn, $create_table_sql);

    // Handle Add Student or Delete Student requests (Admin only)
    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        // Option 1: Delete a student when the Delete button is clicked
        if (isset($_POST["delete_id"])) {
            $delete_id = intval($_POST["delete_id"]);
            $delete_sql = "DELETE FROM students WHERE id = ?";
            if ($stmt = mysqli_prepare($conn, $delete_sql)) {
                mysqli_stmt_bind_param($stmt, "i", $delete_id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            mysqli_close($conn);
            header("location: welcome.php?deleted=1");
            exit;
        }

        // Option 2: Validate and add or update a student
        $edit_id = intval($_POST["edit_id"] ?? 0);

        $input_name = trim($_POST["student_name"] ?? "");
        if (empty($input_name)) {
            $name_err = "Please enter the student's name.";
        } else {
            $student_name = $input_name;
        }

        $input_email = trim($_POST["email"] ?? "");
        if (empty($input_email)) {
            $email_err = "Please enter an email address.";
        } elseif (!filter_var($input_email, FILTER_VALIDATE_EMAIL)) {
            $email_err = "Please enter a valid email address.";
        } else {
            $email = $input_email;
        }

        $input_course = trim($_POST["course"] ?? "");
        if (empty($input_course)) {
            $course_err = "Please enter a course or class.";
        } else {
            $course = $input_course;
        }

        // Save to the database if there are no errors
        if (empty($name_err) && empty($email_err) && empty($course_err)) {
            if ($edit_id > 0) {
                // Update existing student
                $update_sql = "UPDATE students SET student_name = ?, email = ?, course = ? WHERE id = ?";
                if ($stmt = mysqli_prepare($conn, $update_sql)) {
                    mysqli_stmt_bind_param($stmt, "sssi", $student_name, $email, $course, $edit_id);
                    if (mysqli_stmt_execute($stmt)) {
                        mysqli_stmt_close($stmt);
                        mysqli_close($conn);
                        header("location: welcome.php?updated=1");
                        exit;
                    }
                    mysqli_stmt_close($stmt);
                }
            } else {
                // Insert new student
                $insert_sql = "INSERT INTO students (student_name, email, course) VALUES (?, ?, ?)";
                if ($stmt = mysqli_prepare($conn, $insert_sql)) {
                    mysqli_stmt_bind_param($stmt, "sss", $student_name, $email, $course);
                    if (mysqli_stmt_execute($stmt)) {
                        mysqli_stmt_close($stmt);
                        mysqli_close($conn);
                        header("location: welcome.php?added=1");
                        exit;
                    }
                    mysqli_stmt_close($stmt);
                }
            }
        }
    }

    // Load student details into the form when the Edit link is clicked
    if ($_SERVER["REQUEST_METHOD"] === "GET" && isset($_GET["edit_id"])) {
        $requested_id = intval($_GET["edit_id"]);
        $get_sql = "SELECT id, student_name, email, course FROM students WHERE id = ? LIMIT 1";
        if ($stmt = mysqli_prepare($conn, $get_sql)) {
            mysqli_stmt_bind_param($stmt, "i", $requested_id);
            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_bind_result($stmt, $found_id, $found_name, $found_email, $found_course);
                if (mysqli_stmt_fetch($stmt)) {
                    $edit_id = $found_id;
                    $student_name = $found_name;
                    $email = $found_email;
                    $course = $found_course;
                }
            }
            mysqli_stmt_close($stmt);
        }
    }

    // Fetch all students from the database to display in the Admin table
    $select_sql = "SELECT id, student_name, email, course, created_at FROM students ORDER BY id DESC";
    if ($result = mysqli_query($conn, $select_sql)) {
        while ($row = mysqli_fetch_assoc($result)) {
            $students[] = $row;
        }
        mysqli_free_result($result);
    }

    // Count unique courses and total registered user accounts for the stat cards
    $unique_courses = [];
    foreach ($students as $st) {
        $c = strtolower(trim($st["course"]));
        if (!empty($c)) {
            $unique_courses[$c] = true;
        }
    }
    $total_courses = count($unique_courses);

    $total_users = 0;
    if ($user_res = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users")) {
        $user_row = mysqli_fetch_assoc($user_res);
        $total_users = intval($user_row["total"] ?? 0);
        mysqli_free_result($user_res);
    }

    mysqli_close($conn);
} else {
    // Simple time-of-day greeting for the Student welcome portal
    $hour = intval(date("H"));
    if ($hour < 12) {
        $greeting = "Good Morning";
    } elseif ($hour < 18) {
        $greeting = "Good Afternoon";
    } else {
        $greeting = "Good Evening";
    }

    // Create 1-2 letter initials from the logged-in username
    $user_initial = strtoupper(substr($_SESSION["username"], 0, 2));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $is_admin ? "Admin Dashboard" : "Student Portal"; ?> - INFINITY</title>
    <!-- Link to CSS file -->
    <link rel="stylesheet" href="style.css?v=<?php echo filemtime('style.css'); ?>">
</head>
<body class="dashboard-page">

    <!-- Top navigation bar -->
    <nav class="navbar">
        <span class="navbar-brand">
            <svg class="navbar-icon" viewBox="0 0 36 20">
                <path d="M10 15c-3.3 0-6-2.2-6-5s2.7-5 6-5c4.5 0 7.5 10 12 10 3.3 0 6-2.2 6-5s-2.7-5-6-5c-4.5 0-7.5 10-12 10z"/>
            </svg>
            INFINITY
        </span>
        <div class="navbar-right">
            <span class="role-badge <?php echo $is_admin ? 'role-admin' : 'role-student'; ?>">
                <?php echo $is_admin ? "Admin" : "Student"; ?>
            </span>
            <span class="session-status">Session Active</span>
            <a href="logout.php" class="btn-danger">Sign Out</a>
        </div>
    </nav>

    <!-- Main page content -->
    <main class="dashboard-wrapper">

        <?php if ($is_admin): ?>
            <!-- ==========================================
                 ADMIN VIEW: Add Students + Students Table
                 ========================================== -->

            <!-- Blue gradient Admin welcome banner -->
            <section class="welcome-banner">
                <div class="banner-text">
                    <span class="banner-pill">Admin Control Center</span>
                    <h1>Welcome back, <?php echo htmlspecialchars($_SESSION["username"]); ?>!</h1>
                    <p>Manage student records, update course details, and monitor your INFINITY LMS from one place.</p>
                </div>
                <div class="stat-box">
                    <span class="stat-date"><?php echo date("D, M d"); ?></span>
                    <span class="stat-label"><?php echo date("Y"); ?></span>
                </div>
            </section>

            <!-- Three summary stat cards -->
            <section class="admin-stats-grid">
                <div class="admin-stat-card">
                    <div class="admin-stat-icon">
                        <svg viewBox="0 0 24 24">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                            <circle cx="9" cy="7" r="4"/>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                        </svg>
                    </div>
                    <div>
                        <span class="admin-stat-value"><?php echo count($students); ?></span>
                        <span class="admin-stat-title">Total Students</span>
                    </div>
                </div>

                <div class="admin-stat-card">
                    <div class="admin-stat-icon">
                        <svg viewBox="0 0 24 24">
                            <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
                            <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
                        </svg>
                    </div>
                    <div>
                        <span class="admin-stat-value"><?php echo $total_courses; ?></span>
                        <span class="admin-stat-title">Active Courses</span>
                    </div>
                </div>

                <div class="admin-stat-card">
                    <div class="admin-stat-icon">
                        <svg viewBox="0 0 24 24">
                            <path d="M12 2l7 4v6c0 5-3.5 9-7 10-3.5-1-7-5-7-10V6l7-4z"/>
                        </svg>
                    </div>
                    <div>
                        <span class="admin-stat-value"><?php echo $total_users; ?></span>
                        <span class="admin-stat-title">Registered Accounts</span>
                    </div>
                </div>
            </section>

            <!-- Auto-hiding status alerts (disappear after 5 seconds) -->
            <?php if (isset($_GET["added"]) && $_GET["added"] == "1"): ?>
                <div id="status-alert" class="alert alert-success">Student added successfully!</div>
            <?php endif; ?>

            <?php if (isset($_GET["updated"]) && $_GET["updated"] == "1"): ?>
                <div id="status-alert" class="alert alert-success">Student updated successfully!</div>
            <?php endif; ?>

            <?php if (isset($_GET["deleted"]) && $_GET["deleted"] == "1"): ?>
                <div id="status-alert" class="alert alert-danger">Student removed from the list.</div>
            <?php endif; ?>

            <!-- Two-column Admin layout -->
            <div class="dashboard-grid">

                <!-- LEFT CARD: Add or Edit Student Form -->
                <section class="dashboard-card student-form-card <?php echo $edit_id > 0 ? 'editing-card' : ''; ?>">
                    <div class="card-header-row">
                        <div>
                            <h2><?php echo $edit_id > 0 ? "Edit Student" : "Add New Student"; ?></h2>
                            <p class="card-subtitle">
                                <?php echo $edit_id > 0 ? "Update the student details below and save." : "Enter student details to save to MySQL."; ?>
                            </p>
                        </div>
                        <?php if ($edit_id > 0): ?>
                            <span class="editing-badge">Editing</span>
                        <?php endif; ?>
                    </div>

                    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" novalidate>
                        <?php if ($edit_id > 0): ?>
                            <input type="hidden" name="edit_id" value="<?php echo $edit_id; ?>">
                        <?php endif; ?>

                        <!-- Student Name field -->
                        <div class="form-group">
                            <label for="student_name">Student Name</label>
                            <input type="text" id="student_name" name="student_name" placeholder="e.g. John Doe" class="<?php echo !empty($name_err) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($student_name); ?>">
                            <?php if (!empty($name_err)): ?>
                                <span class="error"><?php echo htmlspecialchars($name_err); ?></span>
                            <?php endif; ?>
                        </div>

                        <!-- Student Email field -->
                        <div class="form-group">
                            <label for="email">Email Address</label>
                            <input type="email" id="email" name="email" placeholder="e.g. john@example.com" class="<?php echo !empty($email_err) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($email); ?>">
                            <?php if (!empty($email_err)): ?>
                                <span class="error"><?php echo htmlspecialchars($email_err); ?></span>
                            <?php endif; ?>
                        </div>

                        <!-- Student Course field -->
                        <div class="form-group">
                            <label for="course">Course / Class</label>
                            <input type="text" id="course" name="course" placeholder="e.g. Web Development" class="<?php echo !empty($course_err) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars($course); ?>">
                            <?php if (!empty($course_err)): ?>
                                <span class="error"><?php echo htmlspecialchars($course_err); ?></span>
                            <?php endif; ?>
                        </div>

                        <!-- Blue submit button -->
                        <button type="submit" class="btn-primary">
                            <?php echo $edit_id > 0 ? "Update Student" : "Add Student"; ?>
                        </button>

                        <?php if ($edit_id > 0): ?>
                            <p class="footer-link"><a href="welcome.php">Cancel Edit</a></p>
                        <?php endif; ?>
                    </form>
                </section>

                <!-- RIGHT CARD: Students List Table with Live Search -->
                <section class="dashboard-card student-list-card">
                    <div class="table-header-bar">
                        <div>
                            <h2>Students List</h2>
                            <p class="card-subtitle">All registered students stored in your database.</p>
                        </div>
                        <?php if (!empty($students)): ?>
                            <!-- Simple search box to filter students by name, email, or course -->
                            <div class="search-box">
                                <svg class="search-icon" viewBox="0 0 24 24">
                                    <circle cx="11" cy="11" r="7"/>
                                    <path d="M20 20l-3.5-3.5"/>
                                </svg>
                                <input type="text" id="studentSearch" placeholder="Search students..." onkeyup="filterStudents()">
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if (empty($students)): ?>
                        <div class="empty-state">
                            No students added yet. Use the form on the left to add your first student.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="students-table" id="studentsTable">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Student</th>
                                        <th>Email</th>
                                        <th>Course</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($students as $index => $student): ?>
                                        <?php
                                            // Get 1-2 letter initials for the student avatar circle
                                            $parts = explode(" ", trim($student["student_name"]));
                                            $initials = strtoupper(substr($parts[0], 0, 1));
                                            if (count($parts) > 1) {
                                                $initials .= strtoupper(substr(end($parts), 0, 1));
                                            }
                                        ?>
                                        <tr>
                                            <td class="row-num"><?php echo $index + 1; ?></td>
                                            <td>
                                                <div class="table-student-cell">
                                                    <span class="table-avatar"><?php echo htmlspecialchars($initials); ?></span>
                                                    <span class="table-student-name"><?php echo htmlspecialchars($student["student_name"]); ?></span>
                                                </div>
                                            </td>
                                            <td class="table-email"><?php echo htmlspecialchars($student["email"]); ?></td>
                                            <td>
                                                <span class="course-pill"><?php echo htmlspecialchars($student["course"]); ?></span>
                                            </td>
                                            <td>
                                                <!-- Edit and Delete action buttons -->
                                                <div class="action-buttons">
                                                    <a href="welcome.php?edit_id=<?php echo $student["id"]; ?>" class="btn-edit-sm">Edit</a>
                                                    <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post" onsubmit="return confirm('Are you sure you want to delete this student?');">
                                                        <input type="hidden" name="delete_id" value="<?php echo $student["id"]; ?>">
                                                        <button type="submit" class="btn-delete-sm">Delete</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

            </div>

        <?php else: ?>
            <!-- ==========================================
                 STUDENT VIEW: Premium LMS Welcome Page
                 ========================================== -->

            <!-- Blue header box for students -->
            <div class="lms-portal">
                <!-- Top blue banner -->
                <section class="lms-hero-header">
                    <span class="lms-hero-pill"><?php echo $greeting; ?> &bull; INFINITY Learning Management System</span>
                    <h1>Welcome, <?php echo htmlspecialchars($_SESSION["username"]); ?>!</h1>
                    <p class="lms-hero-subtitle">
                        Your modern learning space to explore lessons, stay focused on your goals, and build knowledge every single day.
                    </p>
                </section>

                <!-- Education image box -->
                <div class="lms-banner-frame">
                    <img src="images/education-banner.jpg" alt="Education Learning Management System" class="lms-banner-img">
                </div>

                <!-- Three info cards -->
                <div class="lms-features-grid">
                    <div class="lms-feature-card">
                        <div class="lms-feature-icon">
                            <svg viewBox="0 0 24 24">
                                <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
                                <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
                            </svg>
                        </div>
                        <h3>Smart Learning</h3>
                        <p>Structured lessons and resources designed to help you learn step by step.</p>
                    </div>

                    <div class="lms-feature-card">
                        <div class="lms-feature-icon">
                            <svg viewBox="0 0 24 24">
                                <circle cx="12" cy="12" r="9"/>
                                <circle cx="12" cy="12" r="5"/>
                                <circle cx="12" cy="12" r="1.5"/>
                            </svg>
                        </div>
                        <h3>Track Your Goals</h3>
                        <p>Stay consistent, measure your milestones, and celebrate every achievement.</p>
                    </div>

                    <div class="lms-feature-card">
                        <div class="lms-feature-icon">
                            <svg viewBox="0 0 24 24">
                                <path d="M12 2L2 7l10 5 10-5-10-5z"/>
                                <path d="M2 17l10 5 10-5"/>
                                <path d="M2 12l10 5 10-5"/>
                            </svg>
                        </div>
                        <h3>Knowledge Hub</h3>
                        <p>Grow your practical skills in a secure, distraction-free student portal.</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    </main>

    <!-- Simple JavaScript to hide the Admin status message after 5 seconds -->
    <script>
        var alertBox = document.getElementById("status-alert");
        if (alertBox) {
            setTimeout(function () {
                alertBox.style.display = "none";
            }, 5000); // 5000 milliseconds = 5 seconds

            // Clean ?added=1, ?updated=1, or ?deleted=1 from the URL
            if (window.history.replaceState) {
                window.history.replaceState(null, "", "welcome.php");
            }
        }

        // Simple JavaScript search filter for the Admin students table
        function filterStudents() {
            var input = document.getElementById("studentSearch");
            var filter = input.value.toLowerCase();
            var rows = document.querySelectorAll("#studentsTable tbody tr");

            for (var i = 0; i < rows.length; i++) {
                var rowText = rows[i].textContent.toLowerCase();
                rows[i].style.display = rowText.indexOf(filter) > -1 ? "" : "none";
            }
        }
    </script>

</body>
</html>
