SET NAMES utf8mb4;

SET FOREIGN_KEY_CHECKS=0;

CREATE TABLE IF NOT EXISTS `availability` (
  `availability_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `role` enum('tutor','tutee') NOT NULL,
  `week_start` date NOT NULL,
  `week_end` date NOT NULL,
  `day_of_week` varchar(10) NOT NULL,
  `time_slot` varchar(20) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`availability_id`),
  UNIQUE KEY `user_id` (`user_id`,`role`,`week_start`,`day_of_week`,`time_slot`)
) ENGINE=MyISAM AUTO_INCREMENT=560 DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `tutee_details` (
  `tutee_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `subjects` varchar(255) NOT NULL,
  `results` text NOT NULL,
  `results_post` text,
  `subject_teacher` varchar(255) NOT NULL,
  `preferred_tutor` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`tutee_id`),
  KEY `user_id` (`user_id`)
) ENGINE=MyISAM AUTO_INCREMENT=13 DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `tutee_evaluations` (
  `evaluation_id` int NOT NULL AUTO_INCREMENT,
  `session_id` int NOT NULL,
  `tutor_id` int NOT NULL,
  `tutee_id` int NOT NULL,
  `punctuality` tinyint NOT NULL,
  `attentiveness` tinyint NOT NULL,
  `questions` tinyint NOT NULL,
  `interest` tinyint NOT NULL,
  `understanding` tinyint NOT NULL,
  `comments` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`evaluation_id`)
) ENGINE=MyISAM AUTO_INCREMENT=39 DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `tutee_exam_results` (
  `exam_result_id` int NOT NULL AUTO_INCREMENT,
  `tutee_id` int NOT NULL,
  `tutor_id` int NOT NULL,
  `subject` varchar(100) NOT NULL,
  `program` varchar(100) NOT NULL,
  `exam_name` varchar(100) DEFAULT NULL,
  `pre_grade` varchar(5) DEFAULT NULL,
  `post_grade` varchar(5) DEFAULT NULL,
  `total_hours_upto_exam` decimal(6,2) DEFAULT NULL,
  `exam_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`exam_result_id`)
) ENGINE=MyISAM AUTO_INCREMENT=20 DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `tutee_profiles` (
  `tutee_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `program` varchar(100) DEFAULT NULL,
  `semester` int DEFAULT NULL,
  `subject_needed` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`tutee_id`),
  KEY `user_id` (`user_id`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `tutor_certificates` (
  `certificate_id` int NOT NULL AUTO_INCREMENT,
  `tutor_id` int NOT NULL,
  `total_sessions` int NOT NULL,
  `issued_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `certificate_code` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`certificate_id`),
  UNIQUE KEY `certificate_code` (`certificate_code`),
  KEY `tutor_id` (`tutor_id`)
) ENGINE=MyISAM AUTO_INCREMENT=2 DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `tutor_details` (
  `tutor_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `subjects` varchar(255) NOT NULL,
  `results` text NOT NULL,
  `results_post` text,
  `referee` varchar(255) NOT NULL,
  `preferred_tutee` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`tutor_id`),
  KEY `user_id` (`user_id`)
) ENGINE=MyISAM AUTO_INCREMENT=16 DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `tutor_evaluations` (
  `evaluation_id` int NOT NULL AUTO_INCREMENT,
  `session_id` int NOT NULL,
  `tutee_id` int NOT NULL,
  `tutor_id` int NOT NULL,
  `punctuality` int NOT NULL,
  `helpfulness` int NOT NULL,
  `knowledge` int NOT NULL,
  `preparation` int NOT NULL,
  `comments` text,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`evaluation_id`)
) ENGINE=MyISAM AUTO_INCREMENT=25 DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `tutor_exam_results` (
  `exam_result_id` int NOT NULL AUTO_INCREMENT,
  `tutor_id` int NOT NULL,
  `subject` varchar(100) NOT NULL,
  `program` varchar(100) NOT NULL,
  `exam_name` varchar(100) DEFAULT NULL,
  `pre_grade` varchar(2) NOT NULL,
  `post_grade` varchar(2) NOT NULL,
  `total_hours_upto_exam` decimal(6,2) DEFAULT NULL,
  `exam_date` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`exam_result_id`),
  KEY `tutor_id` (`tutor_id`),
  KEY `subject` (`subject`),
  KEY `exam_date` (`exam_date`)
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `tutor_profiles` (
  `tutor_id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `program` varchar(100) DEFAULT NULL,
  `semester` int DEFAULT NULL,
  `subject` varchar(100) DEFAULT NULL,
  `grade` varchar(5) DEFAULT NULL,
  `post_result` varchar(20) DEFAULT NULL,
  `max_subjects` int DEFAULT '2',
  `total_hours` int DEFAULT '0',
  `approved` tinyint(1) DEFAULT '0',
  PRIMARY KEY (`tutor_id`),
  KEY `user_id` (`user_id`)
) ENGINE=MyISAM AUTO_INCREMENT=8 DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `tutor_requests` (
  `request_id` int NOT NULL AUTO_INCREMENT,
  `tutee_id` int NOT NULL,
  `subject` varchar(100) NOT NULL,
  `tutor_id` int DEFAULT NULL,
  `status` enum('pending','scheduled','rejected') NOT NULL DEFAULT 'pending',
  `session_id` int DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `preferred_date` date DEFAULT NULL,
  `preferred_start` time DEFAULT NULL,
  `preferred_end` time DEFAULT NULL,
  `session_type` enum('individual','group') DEFAULT 'individual',
  PRIMARY KEY (`request_id`),
  UNIQUE KEY `uniq_request` (`tutee_id`,`tutor_id`,`subject`,`preferred_date`,`preferred_start`,`preferred_end`)
) ENGINE=MyISAM AUTO_INCREMENT=119 DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `tutor_requests_backup` (
  `request_id` int NOT NULL DEFAULT '0',
  `tutee_id` int NOT NULL,
  `subject` varchar(100) NOT NULL,
  `tutor_id` int DEFAULT NULL,
  `status` enum('pending','accepted','rejected') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT '0000-00-00 00:00:00',
  `preferred_date` date DEFAULT NULL,
  `preferred_start` time DEFAULT NULL,
  `preferred_end` time DEFAULT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `tutor_sessions` (
  `session_id` int NOT NULL AUTO_INCREMENT,
  `tutor_id` int NOT NULL,
  `tutee_id` int NOT NULL,
  `subject` varchar(100) NOT NULL,
  `session_number` int NOT NULL,
  `session_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `max_tutees` int NOT NULL DEFAULT '10',
  `venue` varchar(255) NOT NULL,
  `topics` text,
  `status` enum('scheduled','completed','cancelled') DEFAULT 'scheduled',
  `group_id` int DEFAULT NULL,
  `created_by` enum('tutor','tutee','admin') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `attendance_status` enum('present','absent') NOT NULL DEFAULT 'present',
  `admin_remark` text,
  PRIMARY KEY (`session_id`),
  KEY `idx_conflict_check` (`tutor_id`,`session_date`,`start_time`,`end_time`)
) ENGINE=InnoDB AUTO_INCREMENT=79 DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `tutor_subjects` (
  `tutor_id` int NOT NULL,
  `subject` varchar(100) NOT NULL,
  PRIMARY KEY (`tutor_id`,`subject`)
) ENGINE=MyISAM DEFAULT CHARSET=latin1;

CREATE TABLE IF NOT EXISTS `users` (
  `user_id` int NOT NULL AUTO_INCREMENT,
  `full_name` varchar(255) NOT NULL,
  `gender` varchar(10) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(50) NOT NULL,
  `program` varchar(255) NOT NULL,
  `semester` varchar(50) NOT NULL,
  `role` varchar(20) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `profile_image` varchar(255) DEFAULT NULL,
  `is_approved` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=MyISAM AUTO_INCREMENT=29 DEFAULT CHARSET=latin1;


INSERT INTO users (full_name, gender, email, phone, program, semester, role, password, is_approved)
SELECT 'TutorBuddy Admin', 'Other', 'tutorbuddy@admin', '-', 'Admin', '0', 'admin',
       'f311c275ad86f2570fae6a2dff55ade5', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users WHERE role = 'admin' LIMIT 1);


SET FOREIGN_KEY_CHECKS=1;