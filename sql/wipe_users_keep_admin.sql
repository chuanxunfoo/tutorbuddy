-- Wipe all tutor/tutee operational data. Keep only admin account(s).
SET FOREIGN_KEY_CHECKS = 0;

DELETE FROM tutor_sessions;
DELETE FROM tutor_requests;
DELETE FROM tutor_requests_backup;
DELETE FROM availability;
DELETE FROM tutor_subjects;
DELETE FROM tutor_details;
DELETE FROM tutee_details;
DELETE FROM tutor_profiles;
DELETE FROM tutee_profiles;
DELETE FROM tutor_evaluations;
DELETE FROM tutee_evaluations;
DELETE FROM tutor_exam_results;
DELETE FROM tutee_exam_results;
DELETE FROM tutor_certificates;

DELETE FROM users WHERE role IN ('tutor', 'tutee');

-- Ensure clean admin login: tutorbuddy@admin / tutorbuddy (MD5)
UPDATE users
SET email = 'tutorbuddy@admin',
    password = 'f311c275ad86f2570fae6a2dff55ade5',
    full_name = 'TutorBuddy Admin',
    role = 'admin',
    is_approved = 1
WHERE role = 'admin'
LIMIT 1;

SET FOREIGN_KEY_CHECKS = 1;
