-- phpMyAdmin SQL Dump
-- version 5.2.0
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: May 22, 2026 at 01:20 PM
-- Server version: 8.0.30
-- PHP Version: 8.1.10

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `signdoc`
--

-- --------------------------------------------------------

--
-- Table structure for table `documents`
--

CREATE TABLE `documents` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `filename` varchar(255) NOT NULL,
  `filepath` varchar(500) NOT NULL,
  `sha256_hash` varchar(64) NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `documents`
--

INSERT INTO `documents` (`id`, `user_id`, `filename`, `filepath`, `sha256_hash`, `created_at`) VALUES
(1, 1, 'cs-uasKb.docx', '25285c3ea98bcdc9d761bf1ceffa8ea1.docx', 'cf80392bad723b9c07bf4b486541214f85841c0771b3c2f9f8a3222da0f960e9', '2026-05-22 14:52:37'),
(2, 2, 'cs-utsSO.docx', 'f2a7080b780ec128619bdec572ed306d.docx', '1941b8cb55dbfc95733e8958512db56498f916b8e8e8da710fbfc31363b366d', '2026-05-22 15:07:29');

-- --------------------------------------------------------

--
-- Table structure for table `document_signers`
--

CREATE TABLE `document_signers` (
  `id` int NOT NULL,
  `document_id` int NOT NULL,
  `user_id` int NOT NULL,
  `invited_by` int NOT NULL,
  `invited_at` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `document_signers`
--

INSERT INTO `document_signers` (`id`, `document_id`, `user_id`, `invited_by`, `invited_at`) VALUES
(1, 2, 1, 2, '2026-05-22 15:07:42');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `type` varchar(50) NOT NULL,
  `message` text NOT NULL,
  `link` varchar(255) DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT '0',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `type`, `message`, `link`, `is_read`, `created_at`) VALUES
(1, 1, 'invite', 'jijahhh mengundang kamu untuk menandatangani dokumen «cs-utsSO.docx».', 'shared.php', 1, '2026-05-22 15:07:42'),
(2, 2, 'signed', 'Lee Jeno telah menandatangani dokumen «cs-utsSO.docx».', 'share.php?doc=2', 1, '2026-05-22 15:11:39');

-- --------------------------------------------------------

--
-- Table structure for table `signatures`
--

CREATE TABLE `signatures` (
  `id` int NOT NULL,
  `document_id` int NOT NULL,
  `user_id` int NOT NULL,
  `signature_b64` text NOT NULL,
  `signed_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `notes` text
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `signatures`
--

INSERT INTO `signatures` (`id`, `document_id`, `user_id`, `signature_b64`, `signed_at`, `notes`) VALUES
(1, 1, 1, 'HBeDBVFRzMpC+OVcZhtw+cVJfG/P/sqYKHwVv08oKQ6GsSCxYYfhQcodM0mcRH1dQTWE61KcrttfrZfJOwG+8rNuwY5dViPI5bNhnffoYWA2iuzV7HkptoU6EpUkbkK5np0CERia7Elsgd4TmE4p8OCBJ60JeBLp85OELXcMq2X+YCVwubq+T2cEPCy/ffvXUiaMqmT+M1QYz0ZHuhsYl4S0ogavGRvLDb+eBFcqB8TIUXPyLCKdSAUgZlF3SblRwQYzFguq3g5g5OhGGI2TCRQhwbSUSS2jKSBkU59v0BGBC55vDIiQReEuJNwNKRUASNKcsZuS+dBK766PQMtlYA==', '2026-05-22 14:52:37', NULL),
(2, 2, 2, 'ZfgXmE01xse9koqxg6lWTol9NcWxYE+ys00s1zc/kwzv+Sl9d274IVSeTq++gEADBdzLQkglOQtmaFDPrY8PO69pOUgQi7OfHggMqseUG4F6r0QYry853Vi6RgmhDw1zWwKpRxJZJ4E6TaXq4hNYWNgE5JFTZ4BXLbBHyXhQt06zsM33SUDbsyxhxHrDohXEzzEyNW0Qk9d9+O2Vz0jPYipDrbMOSRPXN2f0cOSgzoG0GzaCOhVmzYWIdHy8vAqpQOA6zFuqkiDfRj8XQrJq/5MWy++FCpdTOHMevZqnZCVRR8Q4aroB9nJkT5EvnE3uPgvraXf4KidaTZiOZaa/fA==', '2026-05-22 15:07:29', NULL),
(3, 2, 1, 'V97E+qhz4PIvKYwp0A2ZwukQi8q8+SPxUtVE7znrAcEuxCa88BzbAcKFJEeDaI88Lur8LC8HwyhudEBJILDVBTRNAZ532bKuAyjN58RVRZ/K1tmhksPNfn34vDWxgHOeGEEhaSPJK6Pk8wyVLaFlSPKqDzkZAcLz9vAyYMeo4WSoEeKZsUnuonVcMH+3ccm2OhmhsWocRAWLPOy96jnoabqPnKfP4MXrPA3LcIxuKd/lJupNRbaDjhA4RnPF4HNFxzDIDJeGg/uOX6waNB+M9pqnwIJNoZL0jLDBFBAyJksASfisTkv4NgRZ8XGCkANOnaJEK1izsB8uvYCoPepCQ==', '2026-05-22 15:11:39', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int NOT NULL,
  `nama` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `public_key` text NOT NULL,
  `private_key_enc` text NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `nama`, `email`, `password_hash`, `public_key`, `private_key_enc`, `created_at`) VALUES
(1, 'Lee Jeno', 'jn@gmail.com', '$2y$12$GNT7moLZVaOhouvnbLyQKukyxxNllOMGhLUT7hN9dk/HzOQAqoe4y', '-----BEGIN PUBLIC KEY-----\nMIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEA0g+PsoVPTVx4lqRSkbpE\n0f85XNBtAtXauCUw/15in40BIt1V4KFHF8JWOT5BYGom6cMW2b/J4rj/8rvXCHg2\nlhKzLdXjcvvUVplt8fweyhEYoCb4nWxYKAp1UeAwrOtwwD2ECZjAVxaQqczaCG0Q\nIFUTBd6lkQQV8EPkchrV5WH+LEecfRtk6fDeSCyfORpcfHPw2Z/I5LqYrGxEaxW0\nPm3CkjXtLhTD9Y9mGl0l3zTrD6nHcAroXz+aLRa1g3LCXdIf9tmtA+/TKKFJAmtD\nkD7hEHFZUP1NjXmVbjOjMNGEvfmwwoiCTyLwqF7V5e39Z3GYXI/NuM4ZE9emr3Cu\n9QIDAQAB\n-----END PUBLIC KEY-----\n', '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', '2026-05-22 14:51:42'),
(2, 'jijahhh', 'jj@gmail.com', '$2y$12$H869BM/DdCrJMoTpygDXj.6oSBVfezukdWyH3JjDjzVk9ZiOQU1JC', '-----BEGIN PUBLIC KEY-----\nMIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEArTbNdt0ysYal1gw4Xi/r\npLXtkak9jjQUU3+zGq9U6PzPCdJLN9dn9o4h5cZx48yNLsBaPTRbA+Nu0WBJ7ont\n0kXdhE+230XDkpNwKip9UEE76OuPeCqjY5eYxpRJdaM7aMD13hgXVcLe0SpNx8Rb\nv/hCBG7H4CN7bCTGuyam8HFGutEHgpDV+Yl49IXlzEBH9BaUN7ZGq3q7HmLcL5+6\n2639niEwdDGoyy1kL78rT7+1Z8oAtM/30tb/DxkgmA9qO4J6gHymZNJHZs4zm22U\nKMcWmixwCMCVR+2j4Df9e+F7PWxu22Q+4lixMVWVfwfBbQFTfPPjDjYBptlMrB93\nwQIDAQAB\n-----END PUBLIC KEY-----\n', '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', '2026-05-22 15:05:31');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `documents`
--
ALTER TABLE `documents`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `document_signers`
--
ALTER TABLE `document_signers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_invite` (`document_id`,`user_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `invited_by` (`invited_by`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `signatures`
--
ALTER TABLE `signatures`
  ADD PRIMARY KEY (`id`),
  ADD KEY `document_id` (`document_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `documents`
--
ALTER TABLE `documents`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `document_signers`
--
ALTER TABLE `document_signers`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `signatures`
--
ALTER TABLE `signatures`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `documents`
--
ALTER TABLE `documents`
  ADD CONSTRAINT `documents_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `document_signers`
--
ALTER TABLE `document_signers`
  ADD CONSTRAINT `document_signers_ibfk_1` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `document_signers_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `document_signers_ibfk_3` FOREIGN KEY (`invited_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `signatures`
--
ALTER TABLE `signatures`
  ADD CONSTRAINT `signatures_ibfk_1` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `signatures_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
