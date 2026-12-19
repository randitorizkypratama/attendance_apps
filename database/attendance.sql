-- Attendance App database export
-- Generated: 2026-12-19 09:47:28

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'employee',
  `two_factor_secret` text COLLATE utf8mb4_unicode_ci,
  `two_factor_recovery_codes` text COLLATE utf8mb4_unicode_ci,
  `two_factor_confirmed_at` timestamp NULL DEFAULT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users` (`id`, `name`, `email`, `email_verified_at`, `password`, `role`, `two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`, `remember_token`, `created_at`, `updated_at`) VALUES ('1', 'HR User', 'hr@example.com', '2026-12-19 09:02:58', '$2y$12$Z1eRzGzeF7FlH2btoxaP/.fLNJxFWmUQLSMdX82hwCRr121lUqVgy', 'hr', NULL, NULL, NULL, 'oVgnw1tIPxTAg6OKEeoc7cNNuqjg6dEynWT6v2KVS90TcMackJnZZgVpeDae', '2026-12-19 09:02:58', '2026-12-19 09:02:58');
INSERT INTO `users` (`id`, `name`, `email`, `email_verified_at`, `password`, `role`, `two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`, `remember_token`, `created_at`, `updated_at`) VALUES ('2', 'Employee One', 'employee1@example.com', '2026-12-19 09:02:58', '$2y$12$Z1eRzGzeF7FlH2btoxaP/.fLNJxFWmUQLSMdX82hwCRr121lUqVgy', 'employee', NULL, NULL, NULL, 'nu0yTYrSfTEphqH0T4KZzZUFxrxJ8J0zrUcOb7Q6Vb6IEVelPAFnXqjgbpM9', '2026-12-19 09:02:58', '2026-12-19 09:02:58');
INSERT INTO `users` (`id`, `name`, `email`, `email_verified_at`, `password`, `role`, `two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`, `remember_token`, `created_at`, `updated_at`) VALUES ('3', 'Employee Two', 'employee2@example.com', '2026-12-19 09:02:58', '$2y$12$Z1eRzGzeF7FlH2btoxaP/.fLNJxFWmUQLSMdX82hwCRr121lUqVgy', 'employee', NULL, NULL, NULL, 'F0rSam82cR', '2026-12-19 09:02:58', '2026-12-19 09:02:58');

DROP TABLE IF EXISTS `attendance`;
CREATE TABLE `attendance` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `users_id` bigint unsigned NOT NULL,
  `date` date NOT NULL,
  `clock_in` time DEFAULT NULL,
  `clock_out` time DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `attendance_users_id_date_unique` (`users_id`,`date`),
  CONSTRAINT `attendance_users_id_foreign` FOREIGN KEY (`users_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `attendance` (`id`, `users_id`, `date`, `clock_in`, `clock_out`, `status`, `created_at`) VALUES ('1', '2', '2026-12-19', '09:18:02', '09:26:23', 'late', '2026-12-19 09:18:02');
INSERT INTO `attendance` (`id`, `users_id`, `date`, `clock_in`, `clock_out`, `status`, `created_at`) VALUES ('2', '1', '2026-12-19', '09:23:16', '09:23:19', 'late', '2026-12-19 09:23:16');

SET FOREIGN_KEY_CHECKS = 1;
