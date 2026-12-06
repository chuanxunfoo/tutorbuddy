<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include("../config/db.php");
require_once __DIR__ . '/../includes/sheets_sync.php';
require_once __DIR__ . '/../includes/booking_helpers.php';

$message = "";

if (isset($_POST['submit'])) {
    $role     = isset($_POST['role']) ? $_POST['role'] : '';
    $name     = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';
    $gender   = isset($_POST['gender']) ? $_POST['gender'] : '';
    $email    = isset($_POST['email']) ? trim($_POST['email']) : '';
    $phone    = isset($_POST['phone']) ? trim($_POST['phone']) : '';
    $program  = isset($_POST['program']) ? trim($_POST['program']) : '';
    $semester = isset($_POST['semester']) ? trim($_POST['semester']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $confirm  = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

    if ($password !== $confirm) {
        $message = "❌ Passwords do not match.";
    } else {
        $check = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $message = "❌ Email already registered.";
            $check->close();
        } else {
            $check->close();
            $hashed = md5($password);

            $stmt = $conn->prepare("INSERT INTO users (full_name, gender, email, phone, program, semester, role, password, is_approved) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)");
            $stmt->bind_param("ssssssss", $name, $gender, $email, $phone, $program, $semester, $role, $hashed);

            if ($stmt->execute()) {
                $user_id = $conn->insert_id;
                $stmt->close();

                if ($role === "tutor") {
                    $subjects = isset($_POST['subjects']) ? trim($_POST['subjects']) : '';
                    $results  = isset($_POST['results']) ? trim($_POST['results']) : '-';
                    $lecturer = isset($_POST['referee']) ? trim($_POST['referee']) : '';
                    $preferred_tutee = isset($_POST['preferred_tutee']) ? trim($_POST['preferred_tutee']) : '';

                    $td = $conn->prepare("INSERT INTO tutor_details (user_id, subjects, results, referee, preferred_tutee) VALUES (?, ?, ?, ?, ?)");
                    $td->bind_param("issss", $user_id, $subjects, $results, $lecturer, $preferred_tutee);
                    $td->execute();
                    $td->close();

                    // Keep tutor_subjects in sync so Find Tutor matching stays reliable
                    tb_sync_tutor_subjects($conn, $user_id, $subjects);
                } else if ($role === "tutee") {
                    $subjects = isset($_POST['subjects']) ? trim($_POST['subjects']) : '';
                    $results  = isset($_POST['results']) ? trim($_POST['results']) : '';
                    $teacher  = isset($_POST['subject_teacher']) ? trim($_POST['subject_teacher']) : '';
                    $preferred_tutor = isset($_POST['preferred_tutor']) ? trim($_POST['preferred_tutor']) : '';

                    $te = $conn->prepare("INSERT INTO tutee_details (user_id, subjects, results, subject_teacher, preferred_tutor) VALUES (?, ?, ?, ?, ?)");
                    $te->bind_param("issss", $user_id, $subjects, $results, $teacher, $preferred_tutor);
                    $te->execute();
                    $te->close();
                }

                tb_sheets_log_user('registered', array(
                    'user_id' => $user_id,
                    'full_name' => $name,
                    'email' => $email,
                    'role' => $role,
                    'program' => $program,
                    'semester' => $semester,
                    'is_approved' => 0
                ));

                header("Location: login.php?registered=success");
                exit();
            } else {
                $message = "❌ Registration failed. Please try again.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="stylesheet" href="../assets/css/app.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Join TutorBuddy</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --primary: #10b981; /* Emerald */
            --primary-hover: #059669;
            --dark: #1e293b;
            --bg: #f8fafc;
            --text-main: #334155;
            --text-muted: #64748b;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg);
            background-image: 
                radial-gradient(at 0% 0%, hsla(161, 64%, 90%, 1) 0, transparent 50%), 
                radial-gradient(at 100% 100%, hsla(217, 32%, 90%, 1) 0, transparent 50%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 40px 20px;
        }

        .container {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(12px);
            width: 100%;
            max-width: 600px;
            padding: 40px;
            border-radius: 28px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.5);
        }

        .brand { text-align: center; font-size: 1.8rem; font-weight: 800; color: var(--dark); margin-bottom: 5px; }
        .brand span { color: var(--primary); }
        .subtitle { text-align: center; color: var(--text-muted); font-size: 0.95rem; margin-bottom: 30px; }

        .section-label { 
            display: block; font-size: 0.75rem; font-weight: 800; text-transform: uppercase; 
            letter-spacing: 0.05em; color: var(--text-muted); margin-bottom: 12px;
        }

        /* Form Controls */
        input, select, textarea {
            width: 100%; padding: 12px 16px; border-radius: 12px; border: 1.5px solid #e2e8f0;
            background: white; font-size: 0.95rem; transition: all 0.2s; outline: none; margin-bottom: 18px;
        }
        input:focus, select:focus, textarea:focus { border-color: var(--primary); box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.1); }

        /* Custom Radio Design */
        .radio-group { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 25px; }
        .radio-item { position: relative; }
        .radio-item input { position: absolute; opacity: 0; }
        .radio-item label {
            display: flex; align-items: center; justify-content: center; gap: 8px;
            padding: 12px; border: 1.5px solid #e2e8f0; border-radius: 12px;
            cursor: pointer; font-weight: 600; color: var(--text-muted); transition: 0.2s;
        }
        .radio-item input:checked + label { border-color: var(--primary); background: rgba(16, 185, 129, 0.05); color: var(--primary); }

        .password-wrapper { position: relative; }
        .eye-btn { position: absolute; right: 12px; top: 12px; background: none; border: none; color: var(--text-muted); cursor: pointer; }

        h3 { font-size: 1.1rem; color: var(--dark); margin: 10px 0 20px 0; display: flex; align-items: center; gap: 10px; }
        h3::after { content: ''; flex: 1; height: 1px; background: #e2e8f0; }

        button[name="submit"] {
            width: 100%; padding: 14px; background: var(--dark); color: white;
            font-size: 1rem; font-weight: 700; border: none; border-radius: 12px;
            cursor: pointer; transition: 0.2s; margin-top: 10px;
        }
        button[name="submit"]:hover { background: #000; transform: translateY(-1px); }

        .alert { padding: 12px; border-radius: 12px; font-size: 0.85rem; font-weight: 600; margin-bottom: 20px; color: #be123c; background: #fff1f2; border: 1px solid #fecdd3; }

        .login-link { text-align: center; margin-top: 25px; font-size: 0.9rem; color: var(--text-muted); }
        .login-link a { color: var(--primary); font-weight: 700; text-decoration: none; }

        #commonFields, #tutorFields, #tuteeFields, #submitButton { display: none; }
    </style>

    <script>
        function showForm(role) {
            document.getElementById('commonFields').style.display = 'block';
            document.getElementById('submitButton').style.display = 'block';
            const tutor = document.getElementById('tutorFields');
            const tutee = document.getElementById('tuteeFields');
            tutor.style.display = role === 'tutor' ? 'block' : 'none';
            tutee.style.display = role === 'tutee' ? 'block' : 'none';
            tutor.querySelectorAll('[required]').forEach(el => el.disabled = role !== 'tutor');
            tutee.querySelectorAll('[required]').forEach(el => el.disabled = role !== 'tutee');
        }
        function togglePassword(id) {
            const f = document.getElementById(id);
            f.type = f.type === 'password' ? 'text' : 'password';
        }
    </script>
</head>
<body>

<div class="container">
    <div class="brand">Tutor<span>Buddy</span></div>
    <p class="subtitle">Join our peer learning community</p>

    <?php if ($message) echo "<div class='alert'>$message</div>"; ?>

    <form method="POST">
        <span class="section-label">Account Role</span>
        <div class="radio-group">
            <div class="radio-item">
                <input type="radio" name="role" id="role-tutor" value="tutor" onclick="showForm('tutor')" required>
                <label for="role-tutor"><i class="fa-solid fa-chalkboard-user"></i> Tutor</label>
            </div>
            <div class="radio-item">
                <input type="radio" name="role" id="role-tutee" value="tutee" onclick="showForm('tutee')" required>
                <label for="role-tutee"><i class="fa-solid fa-graduation-cap"></i> Tutee</label>
            </div>
        </div>

        <div id="commonFields">
            <h3>Personal Information</h3>
            <span class="section-label">Full Name</span>
            <input type="text" name="full_name" placeholder="John Doe" required>

            <span class="section-label">Gender</span>
            <div class="radio-group">
                <div class="radio-item">
                    <input type="radio" name="gender" id="gen-m" value="Male" required>
                    <label for="gen-m">Male</label>
                </div>
                <div class="radio-item">
                    <input type="radio" name="gender" id="gen-f" value="Female" required>
                    <label for="gen-f">Female</label>
                </div>
            </div>

            <span class="section-label">Email & Phone</span>
            <input type="email" name="email" placeholder="name@imail.sunway.edu.my" required>
            <input type="text" name="phone" placeholder="012-3456789" required>

            <div style="display:grid; grid-template-columns: 2fr 1fr; gap:15px;">
                <div>
                    <span class="section-label">Program</span>
                    <input type="text" name="program" placeholder="e.g. BSCS" required>
                </div>
                <div>
                    <span class="section-label">Semester</span>
                    <select name="semester" required>
                        <option value="">Select</option>
                        <?php for($i=1;$i<=6;$i++) echo "<option>$i</option>"; ?>
                    </select>
                </div>
            </div>

            <h3>Security</h3>
            <div class="password-wrapper">
                <span class="section-label">Password</span>
                <input type="password" id="password" name="password" placeholder="Min 8 characters" required>
                <button type="button" class="eye-btn" onclick="togglePassword('password')"><i class="fa-solid fa-eye"></i></button>
            </div>
            <div class="password-wrapper">
                <span class="section-label">Confirm Password</span>
                <input type="password" id="confirm" name="confirm_password" placeholder="Repeat password" required>
                <button type="button" class="eye-btn" onclick="togglePassword('confirm')"><i class="fa-solid fa-eye"></i></button>
            </div>
        </div>

        <div id="tutorFields">
            <h3>Tutor Credentials</h3>
            <span class="section-label">Subjects to Mentor</span>
            <input type="text" name="subjects" placeholder="e.g. Java, Python">
            <span class="section-label">Previous Results</span>
            <textarea name="results" rows="2" placeholder="List your grades for mentioned subjects"></textarea>
            <span class="section-label">Lecturer Name</span>
            <input type="text" name="referee" placeholder="Name of subject lecturer">
        </div>

        <div id="tuteeFields">
            <h3>Learning Goals</h3>
            <span class="section-label">Subjects Needing Help</span>
            <input type="text" name="subjects" placeholder="e.g. Data Structures">
            <span class="section-label">Current Results</span>
            <textarea name="results" rows="2" placeholder="Current standing in these subjects"></textarea>
            <span class="section-label">Current Teacher</span>
            <input type="text" name="subject_teacher" placeholder="Name of current teacher">
        </div>

        <div id="submitButton">
            <button type="submit" name="submit">Create Account</button>
        </div>
    </form>

    <div class="login-link">
        Already have an account? <a href="login.php">Sign in</a>
    </div>
</div>

</body>
</html>