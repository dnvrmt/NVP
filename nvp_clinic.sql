-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 03, 2026 at 06:07 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `nvp_clinic`
--

-- --------------------------------------------------------

--
-- Table structure for table `access_requests`
--

CREATE TABLE `access_requests` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `account_type` enum('client','admin','staff','veterinarian') NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `email` varchar(254) NOT NULL,
  `phone` varchar(40) NOT NULL,
  `address` varchar(250) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` bigint(20) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `review_note` varchar(500) NOT NULL DEFAULT '',
  `forwarded_by` bigint(20) UNSIGNED DEFAULT NULL,
  `forwarded_at` datetime DEFAULT NULL,
  `email_verification_token_hash` char(64) DEFAULT NULL,
  `email_verification_expires_at` datetime DEFAULT NULL,
  `email_verified_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `access_requests`
--

INSERT INTO `access_requests` (`id`, `account_type`, `full_name`, `email`, `phone`, `address`, `password_hash`, `status`, `reviewed_by`, `reviewed_at`, `created_at`, `review_note`, `forwarded_by`, `forwarded_at`, `email_verification_token_hash`, `email_verification_expires_at`, `email_verified_at`) VALUES
(4, 'admin', 'Liela Gabuco', 'liela@gmail.com', '09852979525', 'Centro', '$2y$10$TOJkFMhoiDCjAEdr0NGDvuzdlQQx87PcYy2rkNcc5TDCO8BX2XpH6', 'approved', 3, '2026-12-02 16:57:52', '2026-12-02 08:57:15', '', NULL, NULL, NULL, NULL, '2026-12-02 16:57:52'),
(5, 'client', 'Denver Manato', 'denvermanato0@gmail.com', '09502667745', 'Centro, Proper Bansud, Bansud Oriental Mindoro', '$2y$10$Atr/LvO58K5t//MssqAB7u/kMM0XaGPU2.v.6eQNjR4dAfkl/zR2a', 'rejected', 3, '2026-12-03 22:05:45', '2026-12-03 12:58:03', 'bawal sya', NULL, NULL, '70368af580b2b415d153390cf486a1af174a80772e0ad33bced07e928a6b8c5a', '2026-12-04 21:32:55', NULL),
(6, 'client', 'Mcaulken Lee Ong', 'leesioti99@gmail.com', '09502667746', 'Zone III, Pag-asa, Bansud Oriental Mindoro', '$2y$10$EP54pJlmeUa.Kk.hbsXyo.30pa8ounZaVKAOeO2i//YS58d.FCbU2', 'approved', 3, '2026-12-03 22:54:04', '2026-12-03 14:38:38', '', NULL, NULL, '1eb232b5ee5f296266d0c4c481a8bf3128dcaa4c0d0f87b911dce55be50687f9', '2026-12-04 22:38:38', NULL),
(7, 'client', 'DENVER A. MANATO', 'denvermanato2@gmail.com', '09852979525', 'Centro', '$2y$10$nf2.LWCLriL5W5nUKI0nJO0UjjV9xJAC0gCc0XLKXvseSQac8.G7i', 'pending', NULL, NULL, '2026-12-03 16:28:28', '', NULL, NULL, 'e671194a20fecfb5f0f8b22f7230a9f488bd032764e24e2042cdad8e8f6122d9', '2026-12-05 00:28:28', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `admin_audit_logs`
--

CREATE TABLE `admin_audit_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `admin_id` bigint(20) UNSIGNED DEFAULT NULL,
  `action` varchar(40) NOT NULL,
  `request_id` bigint(20) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_audit_logs`
--

INSERT INTO `admin_audit_logs` (`id`, `admin_id`, `action`, `request_id`, `created_at`) VALUES
(2, 4, 'admin_login', NULL, '2026-12-02 06:46:05'),
(3, 4, 'admin_login', NULL, '2026-12-02 06:46:37'),
(4, 4, 'admin_login', NULL, '2026-12-02 06:48:12'),
(5, 4, 'admin_login', NULL, '2026-12-02 06:48:32'),
(6, 4, 'admin_login', NULL, '2026-12-02 06:49:47'),
(7, 5, 'admin_login', NULL, '2026-12-02 06:49:47'),
(8, 6, 'admin_login', NULL, '2026-12-02 06:49:48'),
(9, 3, 'admin_login', NULL, '2026-12-02 06:53:46'),
(13, 5, 'admin_login', NULL, '2026-12-02 07:12:01'),
(15, 4, 'admin_login', NULL, '2026-12-02 07:13:23'),
(16, 3, 'admin_login', NULL, '2026-12-02 07:15:34'),
(17, 3, 'admin_login', NULL, '2026-12-02 07:16:52'),
(18, 3, 'password_reset', NULL, '2026-12-02 07:17:11'),
(19, 3, 'admin_login', NULL, '2026-12-02 07:18:32'),
(20, 3, 'user_updated', NULL, '2026-12-02 07:20:35'),
(21, 4, 'admin_login', NULL, '2026-12-02 07:21:01'),
(22, 5, 'admin_login', NULL, '2026-12-02 07:34:50'),
(23, 6, 'admin_login', NULL, '2026-12-02 07:35:59'),
(24, 4, 'admin_login', NULL, '2026-12-02 07:37:11'),
(25, 3, 'admin_login', NULL, '2026-12-02 07:46:29'),
(26, 5, 'admin_login', NULL, '2026-12-02 07:47:04'),
(27, 6, 'admin_login', NULL, '2026-12-02 08:30:02'),
(28, 5, 'admin_login', NULL, '2026-12-02 08:54:07'),
(29, 5, 'appointment_pending', NULL, '2026-12-02 08:54:21'),
(30, 5, 'appointment_pending', NULL, '2026-12-02 08:54:24'),
(31, 5, 'appointment_approved', NULL, '2026-12-02 08:54:39'),
(32, 3, 'admin_login', NULL, '2026-12-02 08:57:31'),
(33, 3, 'approve', 4, '2026-12-02 08:57:52'),
(34, 8, 'admin_login', NULL, '2026-12-02 08:58:06'),
(35, 3, 'admin_login', NULL, '2026-12-02 13:43:52'),
(36, 4, 'admin_login', NULL, '2026-12-02 13:44:18'),
(37, 3, 'admin_login', NULL, '2026-12-03 10:22:28'),
(38, 3, 'admin_login', NULL, '2026-12-03 12:38:46'),
(39, 3, 'admin_login', NULL, '2026-12-03 13:42:06'),
(40, 3, 'admin_login', NULL, '2026-12-03 13:49:48'),
(41, 3, 'user_deactivated', NULL, '2026-12-03 14:02:27'),
(42, 3, 'user_deactivated', NULL, '2026-12-03 14:03:35'),
(43, 3, 'user_deactivated', NULL, '2026-12-03 14:03:37'),
(44, 3, 'reject', 5, '2026-12-03 14:05:45'),
(45, 3, 'reject', 6, '2026-12-03 14:06:09'),
(46, 6, 'admin_login', NULL, '2026-12-03 14:06:49'),
(47, 3, 'admin_login', NULL, '2026-12-03 14:40:14'),
(48, 3, 'admin_login', NULL, '2026-12-03 14:48:17'),
(49, 3, 'admin_login', NULL, '2026-12-03 14:53:59'),
(50, 3, 'approve', 6, '2026-12-03 14:54:04');

-- --------------------------------------------------------

--
-- Table structure for table `admin_login_attempts`
--

CREATE TABLE `admin_login_attempts` (
  `email_key` char(64) NOT NULL,
  `failed_attempts` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `window_started_at` bigint(20) UNSIGNED NOT NULL,
  `locked_until` bigint(20) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_login_attempts`
--

INSERT INTO `admin_login_attempts` (`email_key`, `failed_attempts`, `window_started_at`, `locked_until`) VALUES
('5c89a665a0bfb72b92e024f4e484da9cf703ec8d7f436ab674e5a0f399810207', 3, 1795924533, NULL),
('6db9beeb4be31a0b2f28e97d6c65a03e9b05bb06a7e6c1088c1036dcd9f4484f', 0, 1796302789, NULL),
('c9e9685b107440bf49198e871bc8fd3ad4255a3f5cc93284c507e35c65f99fea', 2, 1796195793, NULL),
('fbc8f4769a3c71bf0908c4179aa1026014645bd1e2668c4a9c898443a3936fe1', 0, 1796309218, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `admin_users`
--

CREATE TABLE `admin_users` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `email` varchar(254) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('super_admin','admin','staff','veterinarian') NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_users`
--

INSERT INTO `admin_users` (`id`, `full_name`, `email`, `password_hash`, `role`, `is_active`, `created_at`) VALUES
(3, 'Denver Manato', 'denvermanato200@gmail.com', '$2y$10$ta/i9hY./vMX6l4GjQra1e.xtsz5GM4mxOX90sJjUm4THAR81xqkG', 'super_admin', 1, '2026-11-29 02:23:08'),
(4, 'Mcaulken Lee Carreon', 'mcaulken@gmail.com', '$2y$10$9OdVMzmli.5OxD2nzpU3huaEk0cR6yRhmvrPt2KTAQkmGAkr1EVxi', 'admin', 0, '2026-11-29 02:40:09'),
(5, 'Temporary Staff', 'lee@gmail.com', '$2y$10$pTpXzedgPTakoMYddPD8BOSj.9DKpMRj1cAH67Gv/GJiP3.1Gou2q', 'staff', 1, '2026-11-29 02:46:16'),
(6, 'Temporary Veterinarian', 'ver@gmail.com', '$2y$10$p.E2GjCs.10ixl4VvTkKVeNtMC9yjK6NE0o6xRJqrnvQO.FpamV12', 'veterinarian', 1, '2026-11-29 03:38:28'),
(8, 'Liela Gabuco', 'liela@gmail.com', '$2y$10$TOJkFMhoiDCjAEdr0NGDvuzdlQQx87PcYy2rkNcc5TDCO8BX2XpH6', 'admin', 1, '2026-12-02 08:57:52');

-- --------------------------------------------------------

--
-- Table structure for table `appointments`
--

CREATE TABLE `appointments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `client_id` bigint(20) UNSIGNED NOT NULL,
  `pet_id` bigint(20) UNSIGNED NOT NULL,
  `veterinarian_id` bigint(20) UNSIGNED DEFAULT NULL,
  `service_id` bigint(20) UNSIGNED DEFAULT NULL,
  `appointment_at` datetime NOT NULL,
  `status` enum('pending','approved','rejected','completed','cancelled') NOT NULL DEFAULT 'pending',
  `notes` varchar(1000) NOT NULL DEFAULT '',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `reason_for_visit` varchar(300) NOT NULL DEFAULT '',
  `pet_condition` text NOT NULL DEFAULT '',
  `triage_level` enum('red','yellow','green') NOT NULL DEFAULT 'green'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `appointments`
--

INSERT INTO `appointments` (`id`, `client_id`, `pet_id`, `veterinarian_id`, `service_id`, `appointment_at`, `status`, `notes`, `created_at`, `updated_at`, `reason_for_visit`, `pet_condition`, `triage_level`) VALUES
(1, 2, 1, 6, 1, '2026-12-03 10:00:00', 'approved', '', '2026-12-02 08:53:04', '2026-12-02 08:54:39', '', '', 'green');

-- --------------------------------------------------------

--
-- Table structure for table `appointment_scheduler_lock`
--

CREATE TABLE `appointment_scheduler_lock` (
  `lock_id` tinyint(3) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `appointment_scheduler_lock`
--

INSERT INTO `appointment_scheduler_lock` (`lock_id`) VALUES
(1);

-- --------------------------------------------------------

--
-- Table structure for table `clients`
--

CREATE TABLE `clients` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `email` varchar(254) NOT NULL,
  `phone` varchar(40) NOT NULL,
  `address` varchar(250) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `profile_picture` varchar(500) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `clients`
--

INSERT INTO `clients` (`id`, `full_name`, `email`, `phone`, `address`, `password_hash`, `created_at`, `is_active`, `profile_picture`) VALUES
(2, 'Temporary Client', 'den@gmail.com', '09000000000', 'Pinamalayan', '$2y$10$Tt1qRwlKFpzJGL0N7fMzse.aDMlT9DKdZpmOys.e9/N/cfqFIUmxS', '2026-11-29 03:53:49', 1, ''),
(3, 'Shiella Pagcaliwagan', 'shiella@gmail.com', '09852979525', 'Centro', '$2y$10$/2v4wwJL/GlEFQzM6aDvGOaW4PfcB8prMWf01w3MCsNGyo8BzmT4i', '2026-12-02 13:43:33', 0, ''),
(5, 'Shiella Pagcaliwagan', 'shiellap@gmail.com', '09852979525', 'Centro', '$2y$10$lzQqZgM0XlsfwdjWKRD0Guv7ixR3eKTpI50XzpEX5MVmbO3/Bjcwa', '2026-12-02 13:45:50', 0, ''),
(6, 'Mcaulken Lee Ong', 'leesioti99@gmail.com', '09502667746', 'Zone III, Pag-asa, Bansud Oriental Mindoro', '$2y$10$EP54pJlmeUa.Kk.hbsXyo.30pa8ounZaVKAOeO2i//YS58d.FCbU2', '2026-12-03 14:54:04', 1, '');

-- --------------------------------------------------------

--
-- Table structure for table `client_activity_notifications`
--

CREATE TABLE `client_activity_notifications` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `client_id` bigint(20) UNSIGNED NOT NULL,
  `category` varchar(60) NOT NULL DEFAULT 'general',
  `title` varchar(180) NOT NULL,
  `message` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `read_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `client_activity_notifications`
--

INSERT INTO `client_activity_notifications` (`id`, `client_id`, `category`, `title`, `message`, `created_at`, `read_at`) VALUES
(1, 2, 'pet_profile', 'Pet profile saved', 'The profile for Rocky was saved.', '2026-12-02 08:51:57', '2026-12-02 16:55:24'),
(2, 2, 'appointment', 'Appointment request received', 'Your appointment request #1 has been submitted for staff review.', '2026-12-02 08:53:04', '2026-12-02 16:55:23'),
(3, 2, 'appointment_reminder', 'Appointment reminder #1', 'Reminder: Rocky has an approved appointment at 2026-12-03 10:00:00.', '2026-12-02 14:25:59', NULL),
(6, 5, 'pet_profile', 'Pet profile saved', 'The profile for Rocky was saved.', '2026-12-02 14:32:24', NULL),
(7, 5, 'emergency_triage', 'Emergency warning recorded', 'The symptom checker detected a possible emergency warning. Contact the clinic or an emergency veterinarian immediately; do not wait for a routine appointment.', '2026-12-02 14:33:04', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `client_notification_reads`
--

CREATE TABLE `client_notification_reads` (
  `client_id` bigint(20) UNSIGNED NOT NULL,
  `notification_id` bigint(20) UNSIGNED NOT NULL,
  `read_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `client_notification_reads`
--

INSERT INTO `client_notification_reads` (`client_id`, `notification_id`, `read_at`) VALUES
(2, 2, '2026-12-02 16:55:20'),
(2, 3, '2026-12-02 16:55:18'),
(2, 4, '2026-12-02 16:55:16');

-- --------------------------------------------------------

--
-- Table structure for table `client_reschedule_requests`
--

CREATE TABLE `client_reschedule_requests` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `appointment_id` bigint(20) UNSIGNED NOT NULL,
  `client_id` bigint(20) UNSIGNED NOT NULL,
  `requested_at` datetime NOT NULL,
  `reason` varchar(1000) NOT NULL DEFAULT '',
  `review_note` varchar(500) NOT NULL DEFAULT '',
  `status` enum('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  `reviewed_by` bigint(20) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `clinical_consultations`
--

CREATE TABLE `clinical_consultations` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `appointment_id` bigint(20) UNSIGNED DEFAULT NULL,
  `checkin_id` bigint(20) UNSIGNED DEFAULT NULL,
  `pet_id` bigint(20) UNSIGNED NOT NULL,
  `veterinarian_id` bigint(20) UNSIGNED NOT NULL,
  `consultation_at` datetime NOT NULL,
  `chief_complaint` varchar(500) NOT NULL DEFAULT '',
  `presenting_symptoms` text NOT NULL,
  `physical_examination` text NOT NULL,
  `body_temperature` decimal(4,1) DEFAULT NULL,
  `weight_kg` decimal(6,2) DEFAULT NULL,
  `heart_rate` smallint(5) UNSIGNED DEFAULT NULL,
  `respiratory_rate` smallint(5) UNSIGNED DEFAULT NULL,
  `examination_findings` text NOT NULL,
  `consultation_notes` text NOT NULL,
  `status` enum('pending','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `clinical_diagnoses`
--

CREATE TABLE `clinical_diagnoses` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `consultation_id` bigint(20) UNSIGNED NOT NULL,
  `veterinarian_id` bigint(20) UNSIGNED NOT NULL,
  `diagnosis_date` datetime NOT NULL,
  `chief_complaint` varchar(500) NOT NULL DEFAULT '',
  `clinical_findings` text NOT NULL,
  `diagnosis_name` varchar(180) NOT NULL,
  `diagnosis_description` text NOT NULL,
  `disease_category` varchar(120) NOT NULL DEFAULT '',
  `severity` enum('unspecified','mild','moderate','severe','critical') NOT NULL DEFAULT 'unspecified',
  `diagnostic_notes` text NOT NULL,
  `laboratory_results` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `clinical_treatments`
--

CREATE TABLE `clinical_treatments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `consultation_id` bigint(20) UNSIGNED NOT NULL,
  `diagnosis_id` bigint(20) UNSIGNED DEFAULT NULL,
  `veterinarian_id` bigint(20) UNSIGNED NOT NULL,
  `treatment_date` datetime NOT NULL,
  `treatment_type` varchar(120) NOT NULL,
  `treatment_description` text NOT NULL,
  `medical_procedures` text NOT NULL,
  `medication_administered` varchar(500) NOT NULL DEFAULT '',
  `dosage` varchar(120) NOT NULL DEFAULT '',
  `treatment_instructions` text NOT NULL,
  `treatment_progress` text NOT NULL,
  `treatment_status` enum('planned','in_progress','completed','cancelled') NOT NULL DEFAULT 'planned',
  `next_treatment_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `clinic_notifications`
--

CREATE TABLE `clinic_notifications` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `audience_role` enum('all','client','admin','head','staff','veterinarian') NOT NULL DEFAULT 'all',
  `title` varchar(180) NOT NULL,
  `message` text NOT NULL,
  `created_by` bigint(20) UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `recipient_client_id` bigint(20) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `clinic_notifications`
--

INSERT INTO `clinic_notifications` (`id`, `audience_role`, `title`, `message`, `created_by`, `created_at`, `recipient_client_id`) VALUES
(2, 'client', 'Appointment status updated', 'Your appointment #1 is now pending.', 5, '2026-12-02 08:54:21', 2),
(3, 'client', 'Appointment status updated', 'Your appointment #1 is now pending.', 5, '2026-12-02 08:54:24', 2),
(4, 'client', 'Appointment status updated', 'Your appointment #1 is now approved.', 5, '2026-12-02 08:54:39', 2);

-- --------------------------------------------------------

--
-- Table structure for table `clinic_settings`
--

CREATE TABLE `clinic_settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text NOT NULL,
  `updated_by` bigint(20) UNSIGNED DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `clinic_settings`
--

INSERT INTO `clinic_settings` (`setting_key`, `setting_value`, `updated_by`, `updated_at`) VALUES
('appointment_advance_days', '30', NULL, '2026-12-02 06:49:35'),
('clinic_address', '0377 Quezon St, Pinamalayan, Oriental Mindoro', NULL, '2026-12-02 06:42:00'),
('clinic_contact', '', NULL, '2026-12-02 06:42:00'),
('clinic_name', 'NVP ANIMAL CLINIC', NULL, '2026-12-02 06:42:00'),
('maintenance_mode', 'off', NULL, '2026-12-02 06:49:35'),
('notification_settings', 'Email and in-app reminders enabled', NULL, '2026-12-02 06:49:35'),
('operating_hours', 'Monday-Saturday: 8:00 AM-5:00 PM', NULL, '2026-12-02 06:42:00'),
('password_security_settings', 'Minimum password length: 8', NULL, '2026-12-02 06:49:35'),
('reservation_settings', 'Pending staff confirmation', NULL, '2026-12-02 06:49:35');

-- --------------------------------------------------------

--
-- Table structure for table `follow_up_records`
--

CREATE TABLE `follow_up_records` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `pet_id` bigint(20) UNSIGNED NOT NULL,
  `consultation_id` bigint(20) UNSIGNED DEFAULT NULL,
  `veterinarian_id` bigint(20) UNSIGNED NOT NULL,
  `previous_diagnosis` text NOT NULL,
  `previous_treatment` text NOT NULL,
  `follow_up_date` datetime NOT NULL,
  `follow_up_instructions` text NOT NULL,
  `follow_up_status` enum('pending','completed','cancelled') NOT NULL DEFAULT 'pending',
  `patient_progress` text NOT NULL,
  `completed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `email_key` char(64) NOT NULL,
  `failed_attempts` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `window_started_at` bigint(20) UNSIGNED NOT NULL,
  `locked_until` bigint(20) UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `login_attempts`
--

INSERT INTO `login_attempts` (`email_key`, `failed_attempts`, `window_started_at`, `locked_until`) VALUES
('2a3286244ff3d5418bdff2c4e1cff575d06192169510644573f0de0ed223972c', 3, 1796307034, 1796307942),
('49bfa1d73b0eb1db0e0958a6917eb4d36133f3a00beaaf1640e512f94fb59e38', 1, 1796200159, NULL),
('aa7feed561fb8138cda1142d7395ba6251c4038e2e14aa0a798ae764b803618b', 2, 1796200171, NULL),
('b5e7a2c7cd281489c9e969aec2af5a88a1c1422253a89b60fc4d70097b66e7b2', 1, 1796201633, NULL),
('c9e9685b107440bf49198e871bc8fd3ad4255a3f5cc93284c507e35c65f99fea', 1, 1796195900, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `medical_certificates`
--

CREATE TABLE `medical_certificates` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `pet_id` bigint(20) UNSIGNED NOT NULL,
  `consultation_id` bigint(20) UNSIGNED DEFAULT NULL,
  `veterinarian_id` bigint(20) UNSIGNED NOT NULL,
  `certificate_type` varchar(120) NOT NULL,
  `examination_date` date NOT NULL,
  `medical_findings` text NOT NULL,
  `diagnosis` text NOT NULL,
  `vaccination_status` varchar(180) NOT NULL DEFAULT '',
  `certificate_date` date NOT NULL,
  `certificate_remarks` text NOT NULL,
  `certificate_status` enum('issued','revoked') NOT NULL DEFAULT 'issued',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `medical_records`
--

CREATE TABLE `medical_records` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `pet_id` bigint(20) UNSIGNED NOT NULL,
  `veterinarian_id` bigint(20) UNSIGNED NOT NULL,
  `consultation_at` datetime NOT NULL,
  `diagnosis` text NOT NULL,
  `treatment` text NOT NULL,
  `prescribed_medication` text NOT NULL,
  `vaccination_history` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `patient_checkins`
--

CREATE TABLE `patient_checkins` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `appointment_id` bigint(20) UNSIGNED NOT NULL,
  `queue_date` date NOT NULL,
  `queue_number` int(10) UNSIGNED NOT NULL,
  `checked_in_by` bigint(20) UNSIGNED NOT NULL,
  `checked_in_at` datetime NOT NULL DEFAULT current_timestamp(),
  `consultation_status` enum('waiting','in_consultation','completed') NOT NULL DEFAULT 'waiting',
  `checked_out_by` bigint(20) UNSIGNED DEFAULT NULL,
  `checked_out_at` datetime DEFAULT NULL,
  `notes` varchar(500) NOT NULL DEFAULT '',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `patient_queue_counters`
--

CREATE TABLE `patient_queue_counters` (
  `queue_date` date NOT NULL,
  `last_number` int(10) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `client_id` bigint(20) UNSIGNED NOT NULL,
  `appointment_id` bigint(20) UNSIGNED DEFAULT NULL,
  `reservation_id` bigint(20) UNSIGNED DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` enum('cash','gcash','bank_transfer','card','other') NOT NULL DEFAULT 'cash',
  `status` enum('paid','unpaid') NOT NULL DEFAULT 'unpaid',
  `paid_at` datetime DEFAULT NULL,
  `created_by` bigint(20) UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `pet_id` bigint(20) UNSIGNED DEFAULT NULL,
  `service_id` bigint(20) UNSIGNED DEFAULT NULL,
  `service_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `additional_charges` decimal(10,2) NOT NULL DEFAULT 0.00,
  `reference_number` varchar(120) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pets`
--

CREATE TABLE `pets` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `owner_id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `species` varchar(80) NOT NULL,
  `breed` varchar(120) NOT NULL DEFAULT '',
  `age_years` decimal(4,1) DEFAULT NULL,
  `sex` enum('male','female','unknown') NOT NULL DEFAULT 'unknown',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `birthday` date DEFAULT NULL,
  `weight_kg` decimal(6,2) DEFAULT NULL,
  `color` varchar(80) NOT NULL DEFAULT '',
  `allergies` varchar(1000) NOT NULL DEFAULT '',
  `existing_conditions` varchar(1000) NOT NULL DEFAULT '',
  `pet_picture_url` varchar(500) NOT NULL DEFAULT '',
  `description` text NOT NULL DEFAULT '',
  `qr_token` char(64) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pets`
--

INSERT INTO `pets` (`id`, `owner_id`, `name`, `species`, `breed`, `age_years`, `sex`, `created_at`, `updated_at`, `birthday`, `weight_kg`, `color`, `allergies`, `existing_conditions`, `pet_picture_url`, `description`, `qr_token`) VALUES
(1, 2, 'Rocky', 'Dog', 'Aspin', 4.0, 'male', '2026-12-02 08:51:57', '2026-12-02 14:15:41', '2026-07-31', 7.00, '', '', '', '', '', '475570bf37fcf70c9551297ccc40956bff79fd7092cee2ba7fc0cc8986dce224'),
(2, 5, 'Rocky', 'Dog', 'Aspin', 4.0, 'unknown', '2026-12-02 14:32:24', '2026-12-02 14:32:24', '2026-07-31', 7.00, 'brown', '', '', '', '', 'fec905ad1e02e8a3e41f476cf162062d4cdc5a1c7538a67af8054bdd548f59c7');

-- --------------------------------------------------------

--
-- Table structure for table `pet_triage_assessments`
--

CREATE TABLE `pet_triage_assessments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `client_id` bigint(20) UNSIGNED NOT NULL,
  `pet_id` bigint(20) UNSIGNED NOT NULL,
  `appointment_id` bigint(20) UNSIGNED DEFAULT NULL,
  `classification` enum('red','yellow','green') NOT NULL,
  `symptoms` text NOT NULL,
  `selected_flags` text NOT NULL,
  `recommendation` varchar(1000) NOT NULL,
  `reviewed_by` bigint(20) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pet_triage_assessments`
--

INSERT INTO `pet_triage_assessments` (`id`, `client_id`, `pet_id`, `appointment_id`, `classification`, `symptoms`, `selected_flags`, `recommendation`, `reviewed_by`, `reviewed_at`, `created_at`) VALUES
(5, 5, 2, NULL, 'red', 'vomitting', '[\"Seizure\",\"Not eating\"]', 'Possible emergency. Do not wait for an online response or a routine appointment. Contact the clinic immediately or go to the nearest emergency veterinarian.', NULL, NULL, '2026-12-02 14:33:04');

-- --------------------------------------------------------

--
-- Table structure for table `prescriptions`
--

CREATE TABLE `prescriptions` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `pet_id` bigint(20) UNSIGNED NOT NULL,
  `consultation_id` bigint(20) UNSIGNED DEFAULT NULL,
  `veterinarian_id` bigint(20) UNSIGNED NOT NULL,
  `medication_name` varchar(180) NOT NULL,
  `medication_type` varchar(120) NOT NULL DEFAULT '',
  `dosage` varchar(120) NOT NULL,
  `frequency` varchar(120) NOT NULL,
  `duration` varchar(120) NOT NULL,
  `quantity` varchar(80) NOT NULL DEFAULT '',
  `administration_instructions` text NOT NULL,
  `prescription_date` date NOT NULL,
  `prescription_status` enum('issued','completed','cancelled') NOT NULL DEFAULT 'issued',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reservations`
--

CREATE TABLE `reservations` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `client_id` bigint(20) UNSIGNED NOT NULL,
  `pet_id` bigint(20) UNSIGNED NOT NULL,
  `service_id` bigint(20) UNSIGNED NOT NULL,
  `reservation_at` datetime NOT NULL,
  `status` enum('pending','approved','rejected','completed','cancelled') NOT NULL DEFAULT 'pending',
  `notes` varchar(1000) NOT NULL DEFAULT '',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `service_price` decimal(10,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `role_permissions`
--

CREATE TABLE `role_permissions` (
  `role_name` enum('admin','head','staff','veterinarian','client') NOT NULL,
  `module_key` varchar(80) NOT NULL,
  `can_view` tinyint(1) NOT NULL DEFAULT 0,
  `can_manage` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `role_permissions`
--

INSERT INTO `role_permissions` (`role_name`, `module_key`, `can_view`, `can_manage`) VALUES
('admin', 'appointment-management', 1, 1),
('admin', 'appointment-monitoring', 1, 1),
('admin', 'audit-logs', 1, 1),
('admin', 'dashboard', 1, 1),
('admin', 'financial-reports', 1, 1),
('admin', 'medical-records', 1, 1),
('admin', 'my-profile', 1, 1),
('admin', 'notifications', 1, 1),
('admin', 'patient-check-in', 1, 1),
('admin', 'pet-owner-management', 1, 1),
('admin', 'pet-records', 1, 1),
('admin', 'pet-records-monitoring', 1, 1),
('admin', 'reports-analytics', 1, 1),
('admin', 'reservation-management', 1, 1),
('admin', 'reservation-monitoring', 1, 1),
('admin', 'role-management', 1, 1),
('admin', 'service-management', 1, 1),
('admin', 'staff-management', 1, 1),
('admin', 'system-settings', 1, 1),
('admin', 'user-approval', 1, 1),
('admin', 'user-management', 1, 1),
('admin', 'veterinarian-management', 1, 1),
('admin', 'veterinarian-schedule', 1, 1),
('head', 'appointment-management', 1, 0),
('head', 'appointment-monitoring', 1, 0),
('head', 'audit-logs', 1, 0),
('head', 'dashboard', 1, 0),
('head', 'financial-reports', 1, 0),
('head', 'medical-records', 1, 0),
('head', 'my-profile', 1, 0),
('head', 'notifications', 1, 1),
('head', 'patient-check-in', 1, 0),
('head', 'pet-owner-management', 1, 0),
('head', 'pet-records', 1, 0),
('head', 'pet-records-monitoring', 1, 0),
('head', 'reports-analytics', 1, 0),
('head', 'reservation-management', 1, 0),
('head', 'reservation-monitoring', 1, 0),
('head', 'role-management', 1, 0),
('head', 'service-management', 1, 1),
('head', 'staff-management', 1, 1),
('head', 'system-settings', 1, 0),
('head', 'user-approval', 1, 1),
('head', 'user-management', 1, 0),
('head', 'veterinarian-management', 1, 0),
('head', 'veterinarian-schedule', 1, 0),
('staff', 'appointment-management', 1, 1),
('staff', 'appointment-monitoring', 0, 0),
('staff', 'audit-logs', 0, 0),
('staff', 'dashboard', 1, 0),
('staff', 'financial-reports', 1, 1),
('staff', 'medical-records', 1, 0),
('staff', 'my-profile', 1, 1),
('staff', 'notifications', 1, 1),
('staff', 'patient-check-in', 1, 1),
('staff', 'pet-owner-management', 1, 1),
('staff', 'pet-records', 1, 1),
('staff', 'pet-records-monitoring', 0, 0),
('staff', 'reports-analytics', 1, 0),
('staff', 'reservation-management', 1, 1),
('staff', 'reservation-monitoring', 0, 0),
('staff', 'role-management', 0, 0),
('staff', 'service-management', 1, 0),
('staff', 'staff-management', 0, 0),
('staff', 'system-settings', 0, 0),
('staff', 'user-approval', 0, 0),
('staff', 'user-management', 0, 0),
('staff', 'veterinarian-management', 1, 0),
('staff', 'veterinarian-schedule', 1, 0),
('veterinarian', 'appointment-management', 1, 0),
('veterinarian', 'appointment-monitoring', 0, 0),
('veterinarian', 'audit-logs', 0, 0),
('veterinarian', 'dashboard', 1, 0),
('veterinarian', 'financial-reports', 0, 0),
('veterinarian', 'medical-records', 1, 1),
('veterinarian', 'my-profile', 1, 1),
('veterinarian', 'notifications', 1, 0),
('veterinarian', 'patient-check-in', 1, 1),
('veterinarian', 'pet-owner-management', 0, 0),
('veterinarian', 'pet-records', 1, 0),
('veterinarian', 'pet-records-monitoring', 0, 0),
('veterinarian', 'reports-analytics', 0, 0),
('veterinarian', 'reservation-management', 0, 0),
('veterinarian', 'reservation-monitoring', 0, 0),
('veterinarian', 'role-management', 0, 0),
('veterinarian', 'service-management', 0, 0),
('veterinarian', 'staff-management', 0, 0),
('veterinarian', 'system-settings', 0, 0),
('veterinarian', 'user-approval', 0, 0),
('veterinarian', 'user-management', 0, 0),
('veterinarian', 'veterinarian-management', 0, 0),
('veterinarian', 'veterinarian-schedule', 1, 0),
('client', 'appointment-management', 0, 0),
('client', 'appointment-monitoring', 0, 0),
('client', 'audit-logs', 0, 0),
('client', 'dashboard', 0, 0),
('client', 'financial-reports', 0, 0),
('client', 'medical-records', 0, 0),
('client', 'my-profile', 0, 0),
('client', 'notifications', 0, 0),
('client', 'patient-check-in', 0, 0),
('client', 'pet-owner-management', 0, 0),
('client', 'pet-records', 0, 0),
('client', 'pet-records-monitoring', 0, 0),
('client', 'reports-analytics', 0, 0),
('client', 'reservation-management', 0, 0),
('client', 'reservation-monitoring', 0, 0),
('client', 'role-management', 0, 0),
('client', 'service-management', 0, 0),
('client', 'staff-management', 0, 0),
('client', 'system-settings', 0, 0),
('client', 'user-approval', 0, 0),
('client', 'user-management', 0, 0),
('client', 'veterinarian-management', 0, 0),
('client', 'veterinarian-schedule', 0, 0);

-- --------------------------------------------------------

--
-- Table structure for table `services`
--

CREATE TABLE `services` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `service_name` varchar(160) NOT NULL,
  `category` varchar(100) NOT NULL DEFAULT '',
  `description` text NOT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `duration_minutes` smallint(5) UNSIGNED NOT NULL DEFAULT 30,
  `is_available` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `services`
--

INSERT INTO `services` (`id`, `service_name`, `category`, `description`, `price`, `duration_minutes`, `is_available`, `created_at`, `updated_at`) VALUES
(1, 'General Consultation', 'Consultation', 'General veterinary consultation.', 0.00, 30, 1, '2026-12-02 06:42:00', '2026-12-02 06:42:00'),
(2, 'Vaccination', 'Preventive Care', 'Routine pet vaccination service.', 0.00, 30, 1, '2026-12-02 06:42:00', '2026-12-02 06:42:00'),
(3, 'Deworming', 'Preventive Care', 'Routine deworming service.', 0.00, 20, 1, '2026-12-02 06:42:00', '2026-12-02 06:42:00'),
(4, 'Grooming', 'Grooming', 'Basic pet grooming service.', 0.00, 60, 1, '2026-12-02 06:42:00', '2026-12-02 06:42:00'),
(5, 'Laboratory Examination', 'Diagnostics', 'Laboratory examination service.', 0.00, 45, 1, '2026-12-02 06:42:00', '2026-12-02 06:42:00'),
(6, 'Anti-Rabies Vaccination', 'Preventive Care', 'Anti-rabies vaccination service.', 0.00, 30, 1, '2026-12-02 06:42:00', '2026-12-02 06:42:00');

-- --------------------------------------------------------

--
-- Table structure for table `service_proposals`
--

CREATE TABLE `service_proposals` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `proposal_type` enum('new_service','price_change') NOT NULL,
  `service_id` bigint(20) UNSIGNED DEFAULT NULL,
  `service_name` varchar(160) NOT NULL DEFAULT '',
  `category` varchar(100) NOT NULL DEFAULT '',
  `description` text NOT NULL,
  `proposed_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `duration_minutes` smallint(5) UNSIGNED NOT NULL DEFAULT 30,
  `proposed_by` bigint(20) UNSIGNED NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `review_note` varchar(500) NOT NULL DEFAULT '',
  `reviewed_by` bigint(20) UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `staff_profiles`
--

CREATE TABLE `staff_profiles` (
  `admin_user_id` bigint(20) UNSIGNED NOT NULL,
  `employee_code` varchar(40) NOT NULL DEFAULT '',
  `position` varchar(120) NOT NULL DEFAULT '',
  `department` varchar(120) NOT NULL DEFAULT '',
  `contact_number` varchar(40) NOT NULL DEFAULT '',
  `responsibilities` varchar(1000) NOT NULL DEFAULT '',
  `work_schedule` varchar(500) NOT NULL DEFAULT '',
  `attendance_summary` varchar(500) NOT NULL DEFAULT '',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `address` varchar(250) NOT NULL DEFAULT '',
  `profile_picture` varchar(500) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `vaccination_records`
--

CREATE TABLE `vaccination_records` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `pet_id` bigint(20) UNSIGNED NOT NULL,
  `consultation_id` bigint(20) UNSIGNED DEFAULT NULL,
  `veterinarian_id` bigint(20) UNSIGNED NOT NULL,
  `vaccine_name` varchar(180) NOT NULL,
  `vaccine_type` varchar(120) NOT NULL DEFAULT '',
  `vaccination_date` date NOT NULL,
  `dosage` varchar(120) NOT NULL DEFAULT '',
  `lot_number` varchar(120) NOT NULL DEFAULT '',
  `administered_by` varchar(120) NOT NULL DEFAULT '',
  `next_vaccination_date` date DEFAULT NULL,
  `vaccination_status` enum('scheduled','administered','cancelled') NOT NULL DEFAULT 'administered',
  `notes` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `veterinarian_profiles`
--

CREATE TABLE `veterinarian_profiles` (
  `admin_user_id` bigint(20) UNSIGNED NOT NULL,
  `specialization` varchar(160) NOT NULL DEFAULT '',
  `contact_number` varchar(40) NOT NULL DEFAULT '',
  `availability_schedule` varchar(500) NOT NULL DEFAULT '',
  `employment_status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `license_number` varchar(80) NOT NULL DEFAULT '',
  `clinic_position` varchar(120) NOT NULL DEFAULT 'Veterinarian',
  `profile_picture` varchar(500) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `veterinarian_unavailability`
--

CREATE TABLE `veterinarian_unavailability` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `veterinarian_id` bigint(20) UNSIGNED NOT NULL,
  `starts_at` datetime NOT NULL,
  `ends_at` datetime NOT NULL,
  `reason` varchar(500) NOT NULL DEFAULT '',
  `created_by` bigint(20) UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `access_requests`
--
ALTER TABLE `access_requests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_access_requests_email` (`email`),
  ADD KEY `idx_access_requests_status` (`status`),
  ADD KEY `fk_access_requests_reviewer` (`reviewed_by`),
  ADD KEY `idx_access_request_verification_token` (`email_verification_token_hash`);

--
-- Indexes for table `admin_audit_logs`
--
ALTER TABLE `admin_audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_admin_audit_logs_created` (`created_at`),
  ADD KEY `fk_admin_audit_logs_admin` (`admin_id`);

--
-- Indexes for table `admin_login_attempts`
--
ALTER TABLE `admin_login_attempts`
  ADD PRIMARY KEY (`email_key`);

--
-- Indexes for table `admin_users`
--
ALTER TABLE `admin_users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_admin_users_email` (`email`),
  ADD KEY `idx_admin_users_role` (`role`);

--
-- Indexes for table `appointments`
--
ALTER TABLE `appointments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_appointments_client` (`client_id`),
  ADD KEY `idx_appointments_pet` (`pet_id`),
  ADD KEY `idx_appointments_vet_date` (`veterinarian_id`,`appointment_at`),
  ADD KEY `idx_appointments_status_date` (`status`,`appointment_at`),
  ADD KEY `fk_appointments_service` (`service_id`),
  ADD KEY `idx_appointments_priority` (`triage_level`,`status`,`appointment_at`);

--
-- Indexes for table `appointment_scheduler_lock`
--
ALTER TABLE `appointment_scheduler_lock`
  ADD PRIMARY KEY (`lock_id`);

--
-- Indexes for table `clients`
--
ALTER TABLE `clients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_clients_email` (`email`);

--
-- Indexes for table `client_activity_notifications`
--
ALTER TABLE `client_activity_notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_client_activity_notification` (`client_id`,`read_at`,`created_at`);

--
-- Indexes for table `client_notification_reads`
--
ALTER TABLE `client_notification_reads`
  ADD PRIMARY KEY (`client_id`,`notification_id`),
  ADD KEY `fk_client_notification_read_notification` (`notification_id`);

--
-- Indexes for table `client_reschedule_requests`
--
ALTER TABLE `client_reschedule_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_reschedule_client_status` (`client_id`,`status`,`created_at`),
  ADD KEY `idx_reschedule_appointment_status` (`appointment_id`,`status`),
  ADD KEY `fk_reschedule_reviewer` (`reviewed_by`);

--
-- Indexes for table `clinical_consultations`
--
ALTER TABLE `clinical_consultations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_clinical_consultation_checkin` (`checkin_id`),
  ADD KEY `idx_clinical_consultation_vet_date` (`veterinarian_id`,`consultation_at`),
  ADD KEY `idx_clinical_consultation_pet_date` (`pet_id`,`consultation_at`),
  ADD KEY `idx_clinical_consultation_status` (`veterinarian_id`,`status`),
  ADD KEY `fk_clinical_consultation_appointment` (`appointment_id`);

--
-- Indexes for table `clinical_diagnoses`
--
ALTER TABLE `clinical_diagnoses`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_clinical_diagnosis_consultation` (`consultation_id`),
  ADD KEY `idx_clinical_diagnosis_vet_date` (`veterinarian_id`,`diagnosis_date`);

--
-- Indexes for table `clinical_treatments`
--
ALTER TABLE `clinical_treatments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_clinical_treatment_consultation` (`consultation_id`),
  ADD KEY `idx_clinical_treatment_vet_status` (`veterinarian_id`,`treatment_status`,`next_treatment_at`),
  ADD KEY `fk_clinical_treatment_diagnosis` (`diagnosis_id`);

--
-- Indexes for table `clinic_notifications`
--
ALTER TABLE `clinic_notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notifications_created` (`created_at`),
  ADD KEY `fk_notifications_admin` (`created_by`);

--
-- Indexes for table `clinic_settings`
--
ALTER TABLE `clinic_settings`
  ADD PRIMARY KEY (`setting_key`),
  ADD KEY `fk_settings_admin` (`updated_by`);

--
-- Indexes for table `follow_up_records`
--
ALTER TABLE `follow_up_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_follow_up_vet_date` (`veterinarian_id`,`follow_up_status`,`follow_up_date`),
  ADD KEY `idx_follow_up_pet_date` (`pet_id`,`follow_up_date`),
  ADD KEY `fk_follow_up_consultation` (`consultation_id`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`email_key`);

--
-- Indexes for table `medical_certificates`
--
ALTER TABLE `medical_certificates`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_certificate_pet_date` (`pet_id`,`certificate_date`),
  ADD KEY `idx_certificate_vet_date` (`veterinarian_id`,`certificate_date`),
  ADD KEY `fk_certificate_consultation` (`consultation_id`);

--
-- Indexes for table `medical_records`
--
ALTER TABLE `medical_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_medical_records_pet_date` (`pet_id`,`consultation_at`),
  ADD KEY `idx_medical_records_vet` (`veterinarian_id`);

--
-- Indexes for table `patient_checkins`
--
ALTER TABLE `patient_checkins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_patient_checkin_appointment` (`appointment_id`),
  ADD UNIQUE KEY `uq_patient_queue_number` (`queue_date`,`queue_number`),
  ADD KEY `idx_patient_checkin_queue` (`queue_date`,`consultation_status`,`queue_number`),
  ADD KEY `fk_patient_checkin_creator` (`checked_in_by`),
  ADD KEY `fk_patient_checkout_creator` (`checked_out_by`);

--
-- Indexes for table `patient_queue_counters`
--
ALTER TABLE `patient_queue_counters`
  ADD PRIMARY KEY (`queue_date`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_payments_client` (`client_id`),
  ADD KEY `idx_payments_status_date` (`status`,`paid_at`),
  ADD KEY `idx_payments_method` (`payment_method`),
  ADD KEY `fk_payments_appointment` (`appointment_id`),
  ADD KEY `fk_payments_reservation` (`reservation_id`),
  ADD KEY `fk_payments_admin` (`created_by`);

--
-- Indexes for table `pets`
--
ALTER TABLE `pets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pets_qr_token` (`qr_token`),
  ADD KEY `idx_pets_owner` (`owner_id`);

--
-- Indexes for table `pet_triage_assessments`
--
ALTER TABLE `pet_triage_assessments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_triage_priority` (`classification`,`reviewed_at`,`created_at`),
  ADD KEY `idx_triage_client_pet` (`client_id`,`pet_id`,`created_at`),
  ADD KEY `fk_triage_pet` (`pet_id`),
  ADD KEY `fk_triage_appointment` (`appointment_id`),
  ADD KEY `fk_triage_reviewer` (`reviewed_by`);

--
-- Indexes for table `prescriptions`
--
ALTER TABLE `prescriptions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_prescription_pet_date` (`pet_id`,`prescription_date`),
  ADD KEY `idx_prescription_vet_status` (`veterinarian_id`,`prescription_status`),
  ADD KEY `fk_prescription_consultation` (`consultation_id`);

--
-- Indexes for table `reservations`
--
ALTER TABLE `reservations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_reservations_client` (`client_id`),
  ADD KEY `idx_reservations_service_date` (`service_id`,`reservation_at`),
  ADD KEY `idx_reservations_status_date` (`status`,`reservation_at`),
  ADD KEY `fk_reservations_pet` (`pet_id`);

--
-- Indexes for table `role_permissions`
--
ALTER TABLE `role_permissions`
  ADD PRIMARY KEY (`role_name`,`module_key`);

--
-- Indexes for table `services`
--
ALTER TABLE `services`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_services_name` (`service_name`),
  ADD KEY `idx_services_available` (`is_available`);

--
-- Indexes for table `service_proposals`
--
ALTER TABLE `service_proposals`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_service_proposals_status` (`status`,`created_at`),
  ADD KEY `fk_service_proposal_service` (`service_id`),
  ADD KEY `fk_service_proposal_author` (`proposed_by`),
  ADD KEY `fk_service_proposal_reviewer` (`reviewed_by`);

--
-- Indexes for table `staff_profiles`
--
ALTER TABLE `staff_profiles`
  ADD PRIMARY KEY (`admin_user_id`),
  ADD UNIQUE KEY `uq_staff_employee_code` (`employee_code`);

--
-- Indexes for table `vaccination_records`
--
ALTER TABLE `vaccination_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_vaccination_pet_date` (`pet_id`,`vaccination_date`),
  ADD KEY `idx_vaccination_vet_next` (`veterinarian_id`,`next_vaccination_date`,`vaccination_status`),
  ADD KEY `fk_vaccination_consultation` (`consultation_id`);

--
-- Indexes for table `veterinarian_profiles`
--
ALTER TABLE `veterinarian_profiles`
  ADD PRIMARY KEY (`admin_user_id`);

--
-- Indexes for table `veterinarian_unavailability`
--
ALTER TABLE `veterinarian_unavailability`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_vet_unavailability_window` (`veterinarian_id`,`starts_at`,`ends_at`),
  ADD KEY `fk_vet_unavailability_creator` (`created_by`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `access_requests`
--
ALTER TABLE `access_requests`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `admin_audit_logs`
--
ALTER TABLE `admin_audit_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=51;

--
-- AUTO_INCREMENT for table `admin_users`
--
ALTER TABLE `admin_users`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `appointments`
--
ALTER TABLE `appointments`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `clients`
--
ALTER TABLE `clients`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `client_activity_notifications`
--
ALTER TABLE `client_activity_notifications`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `client_reschedule_requests`
--
ALTER TABLE `client_reschedule_requests`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `clinical_consultations`
--
ALTER TABLE `clinical_consultations`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `clinical_diagnoses`
--
ALTER TABLE `clinical_diagnoses`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `clinical_treatments`
--
ALTER TABLE `clinical_treatments`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `clinic_notifications`
--
ALTER TABLE `clinic_notifications`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `follow_up_records`
--
ALTER TABLE `follow_up_records`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `medical_certificates`
--
ALTER TABLE `medical_certificates`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `medical_records`
--
ALTER TABLE `medical_records`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `patient_checkins`
--
ALTER TABLE `patient_checkins`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `pets`
--
ALTER TABLE `pets`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `pet_triage_assessments`
--
ALTER TABLE `pet_triage_assessments`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `prescriptions`
--
ALTER TABLE `prescriptions`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `reservations`
--
ALTER TABLE `reservations`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `services`
--
ALTER TABLE `services`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=87;

--
-- AUTO_INCREMENT for table `service_proposals`
--
ALTER TABLE `service_proposals`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `vaccination_records`
--
ALTER TABLE `vaccination_records`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `veterinarian_unavailability`
--
ALTER TABLE `veterinarian_unavailability`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `access_requests`
--
ALTER TABLE `access_requests`
  ADD CONSTRAINT `fk_access_requests_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `admin_audit_logs`
--
ALTER TABLE `admin_audit_logs`
  ADD CONSTRAINT `fk_admin_audit_logs_admin` FOREIGN KEY (`admin_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `appointments`
--
ALTER TABLE `appointments`
  ADD CONSTRAINT `fk_appointments_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_appointments_pet` FOREIGN KEY (`pet_id`) REFERENCES `pets` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_appointments_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_appointments_vet` FOREIGN KEY (`veterinarian_id`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `client_activity_notifications`
--
ALTER TABLE `client_activity_notifications`
  ADD CONSTRAINT `fk_client_activity_notification_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `client_notification_reads`
--
ALTER TABLE `client_notification_reads`
  ADD CONSTRAINT `fk_client_notification_read_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_client_notification_read_notification` FOREIGN KEY (`notification_id`) REFERENCES `clinic_notifications` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `client_reschedule_requests`
--
ALTER TABLE `client_reschedule_requests`
  ADD CONSTRAINT `fk_reschedule_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_reschedule_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_reschedule_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `clinical_consultations`
--
ALTER TABLE `clinical_consultations`
  ADD CONSTRAINT `fk_clinical_consultation_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_clinical_consultation_checkin` FOREIGN KEY (`checkin_id`) REFERENCES `patient_checkins` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_clinical_consultation_pet` FOREIGN KEY (`pet_id`) REFERENCES `pets` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_clinical_consultation_vet` FOREIGN KEY (`veterinarian_id`) REFERENCES `admin_users` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `clinical_diagnoses`
--
ALTER TABLE `clinical_diagnoses`
  ADD CONSTRAINT `fk_clinical_diagnosis_consultation` FOREIGN KEY (`consultation_id`) REFERENCES `clinical_consultations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_clinical_diagnosis_vet` FOREIGN KEY (`veterinarian_id`) REFERENCES `admin_users` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `clinical_treatments`
--
ALTER TABLE `clinical_treatments`
  ADD CONSTRAINT `fk_clinical_treatment_consultation` FOREIGN KEY (`consultation_id`) REFERENCES `clinical_consultations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_clinical_treatment_diagnosis` FOREIGN KEY (`diagnosis_id`) REFERENCES `clinical_diagnoses` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_clinical_treatment_vet` FOREIGN KEY (`veterinarian_id`) REFERENCES `admin_users` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `clinic_notifications`
--
ALTER TABLE `clinic_notifications`
  ADD CONSTRAINT `fk_notifications_admin` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `clinic_settings`
--
ALTER TABLE `clinic_settings`
  ADD CONSTRAINT `fk_settings_admin` FOREIGN KEY (`updated_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `follow_up_records`
--
ALTER TABLE `follow_up_records`
  ADD CONSTRAINT `fk_follow_up_consultation` FOREIGN KEY (`consultation_id`) REFERENCES `clinical_consultations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_follow_up_pet` FOREIGN KEY (`pet_id`) REFERENCES `pets` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_follow_up_vet` FOREIGN KEY (`veterinarian_id`) REFERENCES `admin_users` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `medical_certificates`
--
ALTER TABLE `medical_certificates`
  ADD CONSTRAINT `fk_certificate_consultation` FOREIGN KEY (`consultation_id`) REFERENCES `clinical_consultations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_certificate_pet` FOREIGN KEY (`pet_id`) REFERENCES `pets` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_certificate_vet` FOREIGN KEY (`veterinarian_id`) REFERENCES `admin_users` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `medical_records`
--
ALTER TABLE `medical_records`
  ADD CONSTRAINT `fk_medical_records_pet` FOREIGN KEY (`pet_id`) REFERENCES `pets` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_medical_records_vet` FOREIGN KEY (`veterinarian_id`) REFERENCES `admin_users` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `patient_checkins`
--
ALTER TABLE `patient_checkins`
  ADD CONSTRAINT `fk_patient_checkin_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_patient_checkin_creator` FOREIGN KEY (`checked_in_by`) REFERENCES `admin_users` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_patient_checkout_creator` FOREIGN KEY (`checked_out_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `fk_payments_admin` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_payments_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_payments_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_payments_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `pets`
--
ALTER TABLE `pets`
  ADD CONSTRAINT `fk_pets_owner` FOREIGN KEY (`owner_id`) REFERENCES `clients` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `pet_triage_assessments`
--
ALTER TABLE `pet_triage_assessments`
  ADD CONSTRAINT `fk_triage_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_triage_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_triage_pet` FOREIGN KEY (`pet_id`) REFERENCES `pets` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_triage_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `prescriptions`
--
ALTER TABLE `prescriptions`
  ADD CONSTRAINT `fk_prescription_consultation` FOREIGN KEY (`consultation_id`) REFERENCES `clinical_consultations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_prescription_pet` FOREIGN KEY (`pet_id`) REFERENCES `pets` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_prescription_vet` FOREIGN KEY (`veterinarian_id`) REFERENCES `admin_users` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `reservations`
--
ALTER TABLE `reservations`
  ADD CONSTRAINT `fk_reservations_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_reservations_pet` FOREIGN KEY (`pet_id`) REFERENCES `pets` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_reservations_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `service_proposals`
--
ALTER TABLE `service_proposals`
  ADD CONSTRAINT `fk_service_proposal_author` FOREIGN KEY (`proposed_by`) REFERENCES `admin_users` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_service_proposal_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `admin_users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_service_proposal_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `staff_profiles`
--
ALTER TABLE `staff_profiles`
  ADD CONSTRAINT `fk_staff_profile_user` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `vaccination_records`
--
ALTER TABLE `vaccination_records`
  ADD CONSTRAINT `fk_vaccination_consultation` FOREIGN KEY (`consultation_id`) REFERENCES `clinical_consultations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_vaccination_pet` FOREIGN KEY (`pet_id`) REFERENCES `pets` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_vaccination_vet` FOREIGN KEY (`veterinarian_id`) REFERENCES `admin_users` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `veterinarian_profiles`
--
ALTER TABLE `veterinarian_profiles`
  ADD CONSTRAINT `fk_vet_profile_user` FOREIGN KEY (`admin_user_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `veterinarian_unavailability`
--
ALTER TABLE `veterinarian_unavailability`
  ADD CONSTRAINT `fk_vet_unavailability_creator` FOREIGN KEY (`created_by`) REFERENCES `admin_users` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_vet_unavailability_user` FOREIGN KEY (`veterinarian_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
