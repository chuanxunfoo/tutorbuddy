<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include("../config/db.php");
require_once __DIR__ . '/../includes/sheets_sync.php';
require_once __DIR__ . '/../includes/booking_helpers.php';

$message = "";
$old = array(
    'role' => '',
    'full_name' => '',
    'gender' => '',
    'email' => '',
    'phone' => '',
    'program' => '',
    'semester' => '',
);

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

    $old = compact('role', 'name', 'gender', 'email', 'phone', 'program', 'semester');
    $old['full_name'] = $name;

    if ($password !== $confirm) {
        $message = "Passwords do not match.";
    } elseif (strlen($password) < 8) {
        $message = "Password must be at least 8 characters.";
    } else {
        try {
            $check = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
            if (!$check) {
                throw new Exception($conn->error);
            }
            $check->bind_param("s", $email);
            $check->execute();
            $check->store_result();

            if ($check->num_rows > 0) {
                $message = "Email already registered.";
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
                    $message = "Registration failed. Please try again.";
                }
            }
        } catch (Throwable $e) {
            // Auto-heal empty Railway volumes, then ask user to retry once
            tb_bootstrap_schema_if_needed($conn);
            $message = "Database was resetting. Please click Create account again.";
        }
    }
}

function tb_old($key, $old) {
    return isset($old[$key]) ? htmlspecialchars($old[$key]) : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Join TutorBuddy</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/app.css">
    <style>
      body { min-height: 100vh; display: grid; place-items: center; padding: 2rem 1rem; }
      #tutorFields, #tuteeFields, #commonFields, #submitButton { display: none; }
      #commonFields.is-open, #tutorFields.is-open, #tuteeFields.is-open, #submitButton.is-open { display: contents; }
      #submitButton.is-open { display: block; grid-column: 1 / -1; margin-top: 0.35rem; }
      .tb-form-grid { margin-top: 0.25rem; }
      .tb-btn-primary { width: 100%; }
    </style>
</head>
<body>
  <div class="tb-form-card" style="animation: tbRise .45s ease both;">
    <a class="tb-brand" href="../index.php" style="color: var(--tb-ink); font-size: 1.35rem; text-decoration: none;">Tutor<span style="color: var(--tb-accent);">Buddy</span></a>
    <h1 style="margin-top: 1rem;">Create your account</h1>
    <p class="sub">Choose a role, then fill in campus details. An admin will approve new applications.</p>

    <?php if ($message): ?>
      <div class="tb-alert"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <form method="POST" novalidate>
      <div class="tb-field tb-span-2">
        <label>I want to join as</label>
        <div class="tb-role-pills">
          <div>
            <input type="radio" name="role" id="role-tutor" value="tutor" <?php echo ($old['role']==='tutor')?'checked':''; ?> onclick="showForm('tutor')" required>
            <label for="role-tutor"><i class="fa-solid fa-chalkboard-user"></i> Tutor</label>
          </div>
          <div>
            <input type="radio" name="role" id="role-tutee" value="tutee" <?php echo ($old['role']==='tutee')?'checked':''; ?> onclick="showForm('tutee')" required>
            <label for="role-tutee"><i class="fa-solid fa-graduation-cap"></i> Tutee</label>
          </div>
        </div>
      </div>

      <div id="commonFields" class="tb-form-grid">
        <p class="tb-section-title">Personal information</p>

        <div class="tb-field tb-span-2">
          <label for="full_name">Full name</label>
          <input id="full_name" type="text" name="full_name" value="<?php echo tb_old('full_name', $old); ?>" placeholder="e.g. Alex Tan Wei Ming" required>
          <span class="tb-hint">Use your official campus name.</span>
        </div>

        <div class="tb-field">
          <label>Gender</label>
          <div class="tb-role-pills">
            <div>
              <input type="radio" name="gender" id="gen-m" value="Male" <?php echo ($old['gender']==='Male')?'checked':''; ?> required>
              <label for="gen-m">Male</label>
            </div>
            <div>
              <input type="radio" name="gender" id="gen-f" value="Female" <?php echo ($old['gender']==='Female')?'checked':''; ?> required>
              <label for="gen-f">Female</label>
            </div>
          </div>
        </div>

        <div class="tb-field">
          <label for="phone">Phone</label>
          <input id="phone" type="tel" name="phone" value="<?php echo tb_old('phone', $old); ?>" placeholder="e.g. 012-3456789" required>
        </div>

        <div class="tb-field tb-span-2">
          <label for="email">Campus email</label>
          <input id="email" type="email" name="email" value="<?php echo tb_old('email', $old); ?>" placeholder="e.g. name@imail.sunway.edu.my" required>
          <span class="tb-hint">Prefer your college email so admins can verify you.</span>
        </div>

        <div class="tb-field">
          <label for="program">Program</label>
          <input id="program" type="text" name="program" value="<?php echo tb_old('program', $old); ?>" placeholder="e.g. BSc Computer Science" required>
        </div>

        <div class="tb-field">
          <label for="semester">Semester</label>
          <select id="semester" name="semester" required>
            <option value="">Select semester</option>
            <?php for ($i = 1; $i <= 8; $i++): ?>
              <option value="<?php echo $i; ?>" <?php echo ((string)$old['semester'] === (string)$i) ? 'selected' : ''; ?>><?php echo $i; ?></option>
            <?php endfor; ?>
          </select>
        </div>

        <p class="tb-section-title">Security</p>

        <div class="tb-field">
          <label for="password">Password</label>
          <div class="tb-pw" data-tb-password>
            <input id="password" type="password" name="password" placeholder="At least 8 characters" minlength="8" required>
            <button type="button" class="tb-pw-toggle" data-tb-toggle aria-label="Show password" aria-pressed="false">
              <i class="fa-solid fa-eye"></i>
            </button>
          </div>
        </div>

        <div class="tb-field">
          <label for="confirm">Confirm password</label>
          <div class="tb-pw" data-tb-password>
            <input id="confirm" type="password" name="confirm_password" placeholder="Re-enter the same password" minlength="8" required>
            <button type="button" class="tb-pw-toggle" data-tb-toggle aria-label="Show password" aria-pressed="false">
              <i class="fa-solid fa-eye"></i>
            </button>
          </div>
        </div>
      </div>

      <div id="tutorFields" class="tb-form-grid">
        <p class="tb-section-title">Tutor credentials</p>
        <div class="tb-field tb-span-2">
          <label for="tutor_subjects">Subjects you can teach</label>
          <input id="tutor_subjects" type="text" name="subjects" placeholder="e.g. Java, Data Structures, Calculus">
          <span class="tb-hint">Comma-separated. These power Find Tutor matching.</span>
        </div>
        <div class="tb-field tb-span-2">
          <label for="tutor_results">Results / grades</label>
          <textarea id="tutor_results" name="results" rows="2" placeholder="e.g. Java A, Data Structures A-"></textarea>
        </div>
        <div class="tb-field tb-span-2">
          <label for="referee">Lecturer / referee</label>
          <input id="referee" type="text" name="referee" placeholder="e.g. Dr. Lim Wei Hao">
        </div>
      </div>

      <div id="tuteeFields" class="tb-form-grid">
        <p class="tb-section-title">Learning goals</p>
        <div class="tb-field tb-span-2">
          <label for="tutee_subjects">Subjects you need help with</label>
          <input id="tutee_subjects" type="text" name="subjects" placeholder="e.g. Data Structures, Statistics">
          <span class="tb-hint">Comma-separated so tutors can match you accurately.</span>
        </div>
        <div class="tb-field tb-span-2">
          <label for="tutee_results">Current standing</label>
          <textarea id="tutee_results" name="results" rows="2" placeholder="e.g. Currently struggling with linked lists"></textarea>
        </div>
        <div class="tb-field tb-span-2">
          <label for="subject_teacher">Current subject teacher</label>
          <input id="subject_teacher" type="text" name="subject_teacher" placeholder="e.g. Ms. Priya Nair">
        </div>
      </div>

      <div id="submitButton">
        <button type="submit" name="submit" class="tb-btn tb-btn-primary">Create account</button>
      </div>
    </form>

    <div class="tb-auth-links">
      Already registered? <a href="login.php">Sign in</a>
    </div>
  </div>

  <script src="../assets/js/forms.js"></script>
  <script>
    function showForm(role) {
      var common = document.getElementById('commonFields');
      var tutor = document.getElementById('tutorFields');
      var tutee = document.getElementById('tuteeFields');
      var submit = document.getElementById('submitButton');
      common.classList.add('is-open');
      submit.classList.add('is-open');
      tutor.classList.toggle('is-open', role === 'tutor');
      tutee.classList.toggle('is-open', role === 'tutee');
      tutor.querySelectorAll('input, textarea').forEach(function (el) {
        el.disabled = role !== 'tutor';
        if (role === 'tutor') el.setAttribute('name', el.getAttribute('data-name') || el.name);
      });
      tutee.querySelectorAll('input, textarea').forEach(function (el) {
        el.disabled = role !== 'tutee';
      });
    }
    <?php if ($old['role']): ?>
    showForm(<?php echo json_encode($old['role']); ?>);
    <?php endif; ?>
  </script>
</body>
</html>
