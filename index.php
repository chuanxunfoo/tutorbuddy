<?php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TutorBuddy | Peer-to-Peer Learning Platform</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <style>
        :root {
            --primary: #10b981; /* Emerald */
            --primary-dark: #059669;
            --dark: #1e293b; /* Charcoal Navy */
            --bg: #f8fafc;
            --text-main: #334155;
            --text-muted: #64748b;
            --white: #ffffff;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background-color: var(--bg); color: var(--text-main); line-height: 1.6; }

        /* --- Navbar --- */
        nav {
            position: absolute;
            top: 0;
            width: 100%;
            padding: 30px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 100;
        }
        .logo { font-size: 1.5rem; font-weight: 800; color: var(--white); letter-spacing: -1px; }
        .logo span { color: var(--primary); }

        /* --- Hero Section --- */
        .hero {
            height: 100vh;
            background: linear-gradient(rgba(15, 23, 42, 0.7), rgba(15, 23, 42, 0.7)), 
                        url('https://images.unsplash.com/photo-1523240795612-9a054b0db644?q=80&w=2070&auto=format&fit=crop') center/cover no-repeat;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            color: var(--white);
            padding: 0 20px;
        }
        .hero-content { max-width: 800px; }
        .hero h1 { font-size: clamp(2.5rem, 6vw, 4rem); font-weight: 800; line-height: 1.1; margin-bottom: 20px; }
        .hero p { font-size: 1.2rem; color: rgba(255,255,255,0.8); margin-bottom: 35px; }

        /* --- Buttons --- */
        .btn-group { display: flex; gap: 15px; justify-content: center; }
        .btn {
            padding: 14px 32px;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 700;
            font-size: 0.95rem;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }
        .btn-primary { background: var(--primary); color: var(--white); }
        .btn-primary:hover { background: var(--primary-dark); transform: translateY(-2px); box-shadow: 0 10px 20px rgba(16, 185, 129, 0.3); }
        
        .btn-outline { border: 2px solid var(--white); color: var(--white); }
        .btn-outline:hover { background: var(--white); color: var(--dark); }

        /* --- Features Section --- */
        .features { padding: 100px 5%; max-width: 1200px; margin: auto; }
        .section-header { text-align: center; margin-bottom: 60px; }
        .section-header h2 { font-size: 2.2rem; font-weight: 800; color: var(--dark); margin-bottom: 10px; }
        .section-header p { color: var(--text-muted); font-size: 1.1rem; }

        .feature-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 30px;
        }
        .feature-card {
            background: var(--white);
            padding: 40px;
            border-radius: 24px;
            border: 1px solid #e2e8f0;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        .feature-card:hover { 
            transform: translateY(-10px); 
            border-color: var(--primary);
            box-shadow: 0 20px 40px rgba(0,0,0,0.05);
        }
        .icon-box {
            width: 60px; height: 60px;
            background: rgba(16, 185, 129, 0.1);
            color: var(--primary);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 25px;
        }
        .feature-card h3 { font-size: 1.25rem; font-weight: 700; margin-bottom: 15px; color: var(--dark); }
        .feature-card p { font-size: 0.95rem; color: var(--text-muted); }

        /* --- Footer --- */
        footer {
            background: var(--dark);
            color: rgba(255,255,255,0.6);
            padding: 60px 5% 30px;
            text-align: center;
        }
        .footer-logo { font-size: 1.5rem; font-weight: 800; color: var(--white); margin-bottom: 20px; }
        .footer-logo span { color: var(--primary); }
        .copyright { border-top: 1px solid rgba(255,255,255,0.1); margin-top: 40px; padding-top: 20px; font-size: 0.85rem; }

        @media (max-width: 768px) {
            .btn-group { flex-direction: column; }
            nav { justify-content: center; }
        }
    </style>
</head>
<body>

    <nav>
        <div class="logo">Tutor<span>Buddy</span></div>
    </nav>

    <section class="hero">
        <div class="hero-content">
            <h1>Master Your Subjects with Peer Mentorship</h1>
            <p>A collaborative management system built for students, by students. Bridge the knowledge gap and excel together.</p>
            <div class="btn-group">
                <a href="auth/login.php" class="btn btn-primary">Sign In <i class="fa-solid fa-arrow-right"></i></a>
                <a href="auth/register.php" class="btn btn-outline">Join the Community</a>
            </div>
        </div>
    </section>

    <section class="features">
        <div class="section-header">
            <h2>Why TutorBuddy?</h2>
            <p>The smartest way to manage peer-to-peer education.</p>
        </div>

        <div class="feature-grid">
            <div class="feature-card">
                <div class="icon-box"><i class="fa-solid fa-user-group"></i></div>
                <h3>Verified Mentors</h3>
                <p>Learn from top-performing fellow students who have already mastered the subjects you're taking.</p>
            </div>

            <div class="feature-card">
                <div class="icon-box"><i class="fa-solid fa-calendar-check"></i></div>
                <h3>Smart Scheduling</h3>
                <p>Request sessions, manage availability, and keep track of your learning journey in one clean interface.</p>
            </div>

            <div class="feature-card">
                <div class="icon-box"><i class="fa-solid fa-chart-line"></i></div>
                <h3>Progress Analytics</h3>
                <p>Track your grade improvements and mentorship hours with our built-in performance monitoring tools.</p>
            </div>

            <div class="feature-card">
                <div class="icon-box"><i class="fa-solid fa-shield-halved"></i></div>
                <h3>Quality Feedback</h3>
                <p>Our rating and evaluation system ensures that only the most helpful and punctual tutors stay active.</p>
            </div>
        </div>
    </section>

    <footer>
        <div class="footer-logo">Tutor<span>Buddy</span></div>
        <p>Subang Jaya, Selangor, Malaysia</p>
        <div class="copyright">
            &copy; 2026 TutorBuddy Platform. All rights reserved.
        </div>
    </footer>

</body>
</html>