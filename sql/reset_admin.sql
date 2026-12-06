-- Reset / ensure the single college admin account
-- Email shown on login form: tutorbuddy@admin
-- Password: tutorbuddy  (MD5 stored to match current app)

UPDATE users
SET email = 'tutorbuddy@admin',
    password = 'f311c275ad86f2570fae6a2dff55ade5',
    role = 'admin',
    is_approved = 1,
    full_name = 'System Admin'
WHERE role = 'admin'
   OR email IN ('admin@tutorbuddy.com', 'tutorbuddy@admin');

INSERT INTO users (full_name, gender, email, phone, program, semester, role, password, is_approved)
SELECT 'System Admin', '', 'tutorbuddy@admin', '', '', '', 'admin', 'f311c275ad86f2570fae6a2dff55ade5', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users WHERE role = 'admin' OR email = 'tutorbuddy@admin');

-- Repair blank request statuses from older data
UPDATE tutor_requests SET status = 'pending' WHERE status = '' OR status IS NULL;
