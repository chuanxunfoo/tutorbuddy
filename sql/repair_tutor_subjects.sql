-- Rebuild tutor_subjects from known teaching history + tutor_details CSV
INSERT IGNORE INTO tutor_subjects (tutor_id, subject)
SELECT DISTINCT tutor_id, subject FROM tutor_sessions WHERE subject IS NOT NULL AND subject <> '';

INSERT IGNORE INTO tutor_subjects (tutor_id, subject)
SELECT DISTINCT tutor_id, subject FROM tutor_requests WHERE tutor_id IS NOT NULL AND subject IS NOT NULL AND subject <> '';
