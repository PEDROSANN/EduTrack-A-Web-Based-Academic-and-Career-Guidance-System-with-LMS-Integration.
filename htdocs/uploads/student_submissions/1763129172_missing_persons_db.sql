-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 13, 2025 at 04:08 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET FOREIGN_KEY_CHECKS=0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `missing_persons_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin_users`
--

CREATE TABLE `admin_users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admin_users`
--

INSERT INTO `admin_users` (`id`, `username`, `email`, `password_hash`, `is_active`, `last_login`, `created_at`, `updated_at`) VALUES
(4, 'aaa', 'aaa@gmail.com', '$2y$10$cq71hDm2LWv8HPOBgOvw.OePhc5qZ8CkuHhOj5yV9MeALIAMODMSe', 1, '2025-11-13 21:07:44', '2025-10-27 13:19:26', '2025-11-13 13:07:44');

-- --------------------------------------------------------

--
-- Table structure for table `alphabet_gestures`
--

CREATE TABLE `alphabet_gestures` (
  `id` int(11) NOT NULL,
  `description` text NOT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `date_uploaded` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `alphabet_gestures`
--

INSERT INTO `alphabet_gestures` (`id`, `description`, `photo_path`, `date_uploaded`) VALUES
(24, 'G', 'uploads/6915e8b4d4a95_FIND.gif', '2025-11-13 14:18:28');

-- --------------------------------------------------------

--
-- Table structure for table `failed_attempts`
--

CREATE TABLE `failed_attempts` (
  `id` int(11) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `attempt_count` int(11) DEFAULT 0,
  `first_attempt` datetime DEFAULT current_timestamp(),
  `last_attempt` datetime DEFAULT current_timestamp(),
  `locked_until` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `failed_attempts`
--

INSERT INTO `failed_attempts` (`id`, `ip_address`, `attempt_count`, `first_attempt`, `last_attempt`, `locked_until`) VALUES
(1, '::1', 1, '2025-10-25 00:09:18', '2025-10-25 00:09:18', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `gesture_requests`
--

CREATE TABLE `gesture_requests` (
  `id` int(11) NOT NULL,
  `gesture_name` varchar(255) NOT NULL,
  `details` text NOT NULL,
  `status` varchar(50) DEFAULT 'Pending',
  `date_requested` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `gesture_requests`
--

INSERT INTO `gesture_requests` (`id`, `gesture_name`, `details`, `status`, `date_requested`) VALUES
(16, 'asdasd', 'asdasdasd', 'done', '2025-11-03 16:50:59');

-- --------------------------------------------------------

--
-- Table structure for table `hand_gestures`
--

CREATE TABLE `hand_gestures` (
  `id` int(11) NOT NULL,
  `photo_path` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `difficulty` varchar(10) NOT NULL,
  `video_link` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `hand_gestures`
--

INSERT INTO `hand_gestures` (`id`, `photo_path`, `description`, `difficulty`, `video_link`) VALUES
(147, 'uploads/6908d94fba79b_BABY.gif', 'Baby', 'Easy', 'https://www.youtube.com/embed/dGE5ojfb4Uo'),
(148, 'uploads/6908dabcdb180_FATHER.gif', 'Father', 'Medium', 'https://www.tiktok.com/embed/v2/7299586576512814368'),
(149, 'uploads/6908dae8436fd_HELLO.gif', 'Hello', 'Easy', 'https://www.youtube.com/embed/jWCk3WqtVi4'),
(150, 'uploads/6908db46906e5_MOTHER.gif', 'Mother', 'Easy', 'https://www.tiktok.com/embed/v2/7299586576512814368'),
(151, 'uploads/6908dbd81e99e_THANKYOU.gif', 'Thank you', 'Easy', 'https://www.youtube.com/embed/EPlhDhll9mw'),
(152, 'uploads/6908dcb8cf922_ILOVEYOU.gif', 'Ilove you', 'Easy', 'https://www.youtube.com/embed/PjWz8JebOoA'),
(154, 'uploads/6915d834149e9_Screenshot 2025-05-11 230411.png', 'sadsa', 'Easy', NULL),
(155, 'uploads/6915d9ec8820e_Screenshot 2025-05-08 001439.png', 'asdasd', 'Easy', NULL),
(156, 'uploads/6915dcf0c9d96_Screenshot 2025-05-06 141113.png', 'sadasd', 'Medium', NULL),
(157, 'uploads/6915de2c44588_Screenshot 2025-05-16 175714.png', 'asdasd', 'Easy', NULL),
(158, 'uploads/6915dfc21ec06_Screenshot 2025-09-03 160343.png', 'dasdsad', 'Easy', NULL),
(159, 'uploads/6915e2483f56d_Screenshot 2025-11-04 011800.png', 'asdasddfdfghghgh', 'Hard', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL,
  `username` varchar(255) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `attempt_count` int(11) DEFAULT 0,
  `first_attempt` datetime DEFAULT current_timestamp(),
  `last_attempt` datetime DEFAULT current_timestamp(),
  `locked_until` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin_users`
--
ALTER TABLE `admin_users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_username` (`username`),
  ADD KEY `idx_email` (`email`);

--
-- Indexes for table `alphabet_gestures`
--
ALTER TABLE `alphabet_gestures`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `failed_attempts`
--
ALTER TABLE `failed_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ip` (`ip_address`),
  ADD KEY `idx_locked` (`locked_until`);

--
-- Indexes for table `gesture_requests`
--
ALTER TABLE `gesture_requests`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `hand_gestures`
--
ALTER TABLE `hand_gestures`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `login_attempts`
--
ALTER TABLE `login_attempts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_username` (`username`),
  ADD KEY `idx_ip` (`ip_address`),
  ADD KEY `idx_locked` (`locked_until`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin_users`
--
ALTER TABLE `admin_users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `alphabet_gestures`
--
ALTER TABLE `alphabet_gestures`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT for table `failed_attempts`
--
ALTER TABLE `failed_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `gesture_requests`
--
ALTER TABLE `gesture_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `hand_gestures`
--
ALTER TABLE `hand_gestures`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=160;

--
-- AUTO_INCREMENT for table `login_attempts`
--
ALTER TABLE `login_attempts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;
SET FOREIGN_KEY_CHECKS=1;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
