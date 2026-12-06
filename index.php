<?php
session_start();
$logged_in = isset($_SESSION['user_id']);
$role = isset($_SESSION['role']) ? $_SESSION['role'] : '';
if ($role === 'admin') $dash = 'dashboard/admin_dashboard.php';
elseif ($role === 'tutor') $dash = 'dashboard/tutor_dashboard.php';
elseif ($role === 'tutee') $dash = 'dashboard/tutee_dashboard.php';
else $dash = 'auth/login.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TutorBuddy | Peer tutoring that actually fits your schedule</title>
    <meta name="description" content="TutorBuddy matches tutors and tutees on overlapping availability, keeps bookings conflict-free, and syncs every dashboard in real time.">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="tb-shell">
    <header class="tb-hero">
        <nav class="tb-nav">
            <a class="tb-brand" href="index.php">Tutor<span>Buddy</span></a>
            <div style="display:flex;gap:0.7rem;align-items:center;">
                <?php if ($logged_in): ?>
                    <a class="tb-btn tb-btn-ghost" href="<?php echo htmlspecialchars($dash); ?>">Open dashboard</a>
                <?php else: ?>
                    <a class="tb-btn tb-btn-ghost" href="auth/login.php">Sign in</a>
                    <a class="tb-btn tb-btn-primary" href="auth/register.php">Join</a>
                <?php endif; ?>
            </div>
        </nav>

        <div class="tb-hero-inner">
            <p style="display:inline-flex;align-items:center;gap:0.45rem;padding:0.35rem 0.8rem;border-radius:999px;background:rgba(255,255,255,0.12);border:1px solid rgba(255,255,255,0.18);font-size:0.82rem;font-weight:600;letter-spacing:0.04em;text-transform:uppercase;margin:0 0 1.1rem;">
                <span class="tb-status-dot" style="background:#7dd3c7;"></span> College peer tutoring
            </p>
            <h1>TutorBuddy</h1>
            <p>Book sessions on overlapping free time — no clashes, clear statuses, and the same schedule on every dashboard.</p>
            <div class="tb-hero-actions">
                <?php if ($logged_in): ?>
                    <a class="tb-btn tb-btn-primary" href="<?php echo htmlspecialchars($dash); ?>">Go to dashboard</a>
                <?php else: ?>
                    <a class="tb-btn tb-btn-primary" href="auth/register.php">Get started</a>
                    <a class="tb-btn tb-btn-ghost" href="auth/login.php">I already have an account</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main>
        <section class="tb-section">
            <div class="tb-section-head">
                <h2>Built for real campus booking</h2>
                <p>From availability to accepted session, TutorBuddy keeps tutors, tutees, and admins looking at one shared timeline.</p>
            </div>
            <div class="tb-grid-3">
                <article class="tb-feature">
                    <div class="icon"><i class="fa-solid fa-calendar-check"></i></div>
                    <h3>Overlap matching</h3>
                    <p>Only show 1-hour windows where both people are free. Taken slots disappear before you book.</p>
                </article>
                <article class="tb-feature">
                    <div class="icon"><i class="fa-solid fa-shield-halved"></i></div>
                    <h3>Clash protection</h3>
                    <p>Pending requests and confirmed sessions block the same time for both sides — including admin creates.</p>
                </article>
                <article class="tb-feature">
                    <div class="icon"><i class="fa-solid fa-arrows-rotate"></i></div>
                    <h3>Live status sync</h3>
                    <p>Scheduled, completed, and expired update in one place so every dashboard stays consistent.</p>
                </article>
            </div>
        </section>
    </main>

    <footer class="tb-footer">
        &copy; <?php echo date('Y'); ?> TutorBuddy · Peer-to-peer learning for campus
    </footer>
</body>
</html>
