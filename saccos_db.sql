-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jun 14, 2026 at 03:29 AM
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
-- Database: `saccos_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `timestamp` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `activity_logs`
--

INSERT INTO `activity_logs` (`id`, `user_id`, `action`, `details`, `ip_address`, `user_agent`, `timestamp`) VALUES
(1, NULL, 'register', 'New member registered: ABDALLA ABRAHMANI ABDALLA (M20269321)', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 18:35:23'),
(2, NULL, 'register', 'New member registered: ABDALLA ABRAHMANI ABDALLA (M20268535)', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 18:38:20'),
(3, NULL, 'register', 'New member registered: Muhammed Haji Ameir (M20265455)', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 18:43:49'),
(4, NULL, 'register', 'New member registered: EUTICK JOSEPH TESHA (M20264067)', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 18:50:02'),
(5, 1, 'login', 'User logged in successfully', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 18:58:21'),
(6, 1, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 19:54:08'),
(7, NULL, 'login_failed', 'Failed login attempt for: admin@saccos.co.tz', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 19:55:33'),
(8, 1, 'login', 'User logged in successfully. Role: admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 19:55:44'),
(9, 1, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 21:20:06'),
(10, 1, 'login', 'User logged in successfully. Role: admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 21:20:39'),
(11, 1, 'change_password', 'User changed their password', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 21:22:12'),
(12, 1, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 21:25:03'),
(13, 1, 'login', 'User logged in successfully. Role: admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 21:25:10'),
(14, 1, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 21:39:39'),
(15, 17, 'login', 'User logged in successfully. Role: manager', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 21:40:40'),
(16, 17, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 21:48:45'),
(17, NULL, 'login_failed', 'Failed login attempt for: ali@gmail.com', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 21:49:03'),
(18, 17, 'login', 'User logged in successfully. Role: manager', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 21:49:15'),
(19, 17, 'change_password', 'Manager changed their password', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:08:47'),
(20, 17, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:08:57'),
(21, 1, 'login', 'User logged in successfully. Role: admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:09:07'),
(22, 1, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:10:40'),
(23, 18, 'login', 'User logged in successfully. Role: accountant', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:10:47'),
(24, 18, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:14:27'),
(25, 18, 'login', 'User logged in successfully. Role: accountant', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:14:32'),
(26, 18, 'change_password', 'Accountant changed their password', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:27:56'),
(27, 18, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:28:16'),
(28, 1, 'login', 'User logged in successfully. Role: admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:28:38'),
(29, 1, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:30:14'),
(30, 19, 'login', 'User logged in successfully. Role: auditor', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:30:21'),
(31, 19, 'change_password', 'Auditor changed their password', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:52:50'),
(32, 19, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:53:09'),
(33, 1, 'login', 'User logged in successfully. Role: admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:53:24'),
(34, 1, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:55:14'),
(35, 20, 'login', 'User logged in successfully. Role: loan_officer', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 22:55:18'),
(36, NULL, 'login_failed', 'Failed login attempt for: admin@saccoss.com', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36 Edg/149.0.0.0', '2026-06-13 23:11:49'),
(37, 1, 'login', 'User logged in successfully. Role: admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36 Edg/149.0.0.0', '2026-06-13 23:12:52'),
(38, 1, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36 Edg/149.0.0.0', '2026-06-13 23:13:07'),
(39, NULL, 'login_failed', 'Failed login attempt for: loan@gmail.com', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36 Edg/149.0.0.0', '2026-06-13 23:13:22'),
(40, 20, 'login', 'User logged in successfully. Role: loan_officer', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36 Edg/149.0.0.0', '2026-06-13 23:13:31'),
(41, 20, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36 Edg/149.0.0.0', '2026-06-13 23:16:20'),
(42, 20, 'login', 'User logged in successfully. Role: loan_officer', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36 Edg/149.0.0.0', '2026-06-13 23:17:55'),
(43, 20, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36 Edg/149.0.0.0', '2026-06-13 23:18:28'),
(44, 20, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:19:13'),
(45, 1, 'login', 'User logged in successfully. Role: admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:19:23'),
(46, 1, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:19:34'),
(47, 20, 'login', 'User logged in successfully. Role: loan_officer', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:19:55'),
(48, 20, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:32:09'),
(49, 1, 'login', 'User logged in successfully. Role: admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:32:17'),
(50, 1, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:33:48'),
(51, 20, 'login', 'User logged in successfully. Role: loan_officer', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:34:07'),
(52, 20, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:37:55'),
(53, 1, 'login', 'User logged in successfully. Role: admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:38:04'),
(54, 1, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:39:12'),
(55, 20, 'login', 'User logged in successfully. Role: loan_officer', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:39:28'),
(56, 20, 'change_password', 'Loan Officer changed their password', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:55:36'),
(57, 20, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:58:42'),
(58, 1, 'login', 'User logged in successfully. Role: admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:58:54'),
(59, 1, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:59:37'),
(60, 20, 'login', 'User logged in successfully. Role: loan_officer', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-13 23:59:51'),
(61, 20, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:00:15'),
(62, 1, 'login', 'User logged in successfully. Role: admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:00:52'),
(63, 1, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:02:58'),
(64, 21, 'login', 'User logged in successfully. Role: member', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:03:03'),
(65, 21, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:07:10'),
(66, 21, 'login', 'User logged in successfully. Role: member', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:07:15'),
(67, 21, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:09:11'),
(68, 1, 'login', 'User logged in successfully. Role: admin', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:09:20'),
(69, 1, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:10:19'),
(70, 10, 'login', 'User logged in successfully. Role: member', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:10:40'),
(71, 10, 'savings_withdrawal', 'Member requested withdrawal of TZS 55,000 via bank_transfer', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:19:28'),
(72, 10, 'savings_deposit', 'Member deposited TZS 100,000,000 via bank_transfer', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:20:03'),
(73, 10, 'savings_withdrawal', 'Member requested withdrawal of TZS 55,000 via mobile_money', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:20:16'),
(74, 10, 'loan_application', 'Member applied for loan of TZS 500,000 (Loan #: LN202606145465)', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:23:15'),
(75, 10, 'profile_update', 'Member updated their profile information', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:30:36'),
(76, 10, 'profile_update', 'Member updated their profile information', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:31:04'),
(77, 10, 'change_password', 'Member changed their password', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:32:27'),
(78, 10, 'logout', 'User logged out', '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36', '2026-06-14 00:33:07');

-- --------------------------------------------------------

--
-- Table structure for table `audit_trails`
--

CREATE TABLE `audit_trails` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `table_name` varchar(50) DEFAULT NULL,
  `record_id` int(11) DEFAULT NULL,
  `action` varchar(20) DEFAULT NULL,
  `old_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`old_data`)),
  `new_data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`new_data`)),
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `guarantors`
--

CREATE TABLE `guarantors` (
  `id` int(11) NOT NULL,
  `loan_id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `full_name` varchar(100) DEFAULT NULL,
  `phone` varchar(15) DEFAULT NULL,
  `national_id` varchar(20) DEFAULT NULL,
  `relationship` varchar(50) DEFAULT NULL,
  `amount_guaranteed` decimal(15,2) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `guarantors`
--

INSERT INTO `guarantors` (`id`, `loan_id`, `member_id`, `full_name`, `phone`, `national_id`, `relationship`, `amount_guaranteed`, `created_at`) VALUES
(1, 5, 8, 'MARCO JOSEPH', '0765683291', NULL, 'Guarantor', 500000.00, '2026-06-14 00:23:15');

-- --------------------------------------------------------

--
-- Table structure for table `loans`
--

CREATE TABLE `loans` (
  `id` int(11) NOT NULL,
  `loan_number` varchar(50) NOT NULL,
  `member_id` int(11) NOT NULL,
  `loan_type_id` int(11) NOT NULL,
  `requested_amount` decimal(15,2) NOT NULL,
  `approved_amount` decimal(15,2) DEFAULT NULL,
  `interest_rate` decimal(5,2) NOT NULL,
  `repayment_period` int(11) NOT NULL,
  `monthly_installment` decimal(15,2) DEFAULT NULL,
  `total_payable` decimal(15,2) DEFAULT NULL,
  `application_date` date NOT NULL,
  `loan_purpose` text DEFAULT NULL,
  `approval_date` date DEFAULT NULL,
  `disbursement_date` date DEFAULT NULL,
  `due_date` date DEFAULT NULL,
  `status` enum('pending','under_review','approved','rejected','active','completed','defaulted') DEFAULT 'pending',
  `rejection_reason` text DEFAULT NULL,
  `loan_officer_notes` text DEFAULT NULL,
  `manager_notes` text DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `loans`
--

INSERT INTO `loans` (`id`, `loan_number`, `member_id`, `loan_type_id`, `requested_amount`, `approved_amount`, `interest_rate`, `repayment_period`, `monthly_installment`, `total_payable`, `application_date`, `loan_purpose`, `approval_date`, `disbursement_date`, `due_date`, `status`, `rejection_reason`, `loan_officer_notes`, `manager_notes`, `approved_by`, `created_by`, `created_at`, `updated_at`) VALUES
(3, 'LN202606143279', 10, 1, 100000.00, 100000.00, 10.00, 6, 17156.14, 102936.84, '2026-06-14', NULL, '2026-06-14', NULL, NULL, 'approved', NULL, '', NULL, 20, 1, '2026-06-13 23:38:31', '2026-06-13 23:39:45'),
(5, 'LN202606145465', 10, 1, 500000.00, NULL, 10.00, 6, 85780.70, 514684.18, '2026-06-14', 'cbhbvhfj viulv', NULL, NULL, NULL, 'pending', NULL, NULL, NULL, NULL, 10, '2026-06-14 00:23:15', '2026-06-14 00:23:15');

-- --------------------------------------------------------

--
-- Table structure for table `loan_documents`
--

CREATE TABLE `loan_documents` (
  `id` int(11) NOT NULL,
  `loan_id` int(11) NOT NULL,
  `document_name` varchar(100) DEFAULT NULL,
  `document_path` varchar(255) DEFAULT NULL,
  `uploaded_by` int(11) DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `loan_payments`
--

CREATE TABLE `loan_payments` (
  `id` int(11) NOT NULL,
  `payment_number` varchar(50) NOT NULL,
  `loan_id` int(11) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `principal_amount` decimal(15,2) DEFAULT NULL,
  `interest_amount` decimal(15,2) DEFAULT NULL,
  `payment_date` date NOT NULL,
  `due_date` date DEFAULT NULL,
  `payment_method` enum('cash','bank_transfer','mobile_money','cheque') DEFAULT 'cash',
  `transaction_reference` varchar(100) DEFAULT NULL,
  `receipt_number` varchar(50) DEFAULT NULL,
  `penalty_amount` decimal(15,2) DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `recorded_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `loan_types`
--

CREATE TABLE `loan_types` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `name_sw` varchar(50) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `min_amount` decimal(15,2) NOT NULL,
  `max_amount` decimal(15,2) NOT NULL,
  `interest_rate` decimal(5,2) NOT NULL,
  `min_period` int(11) NOT NULL,
  `max_period` int(11) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `loan_types`
--

INSERT INTO `loan_types` (`id`, `name`, `name_sw`, `description`, `min_amount`, `max_amount`, `interest_rate`, `min_period`, `max_period`, `is_active`, `created_at`) VALUES
(1, 'Emergency Loan', 'Mkopo wa Dharura', 'Short-term emergency loans', 50000.00, 500000.00, 10.00, 1, 6, 1, '2026-06-13 17:06:10'),
(2, 'Education Loan', 'Mkopo wa Elimu', 'Loans for education expenses', 100000.00, 2000000.00, 12.00, 3, 24, 1, '2026-06-13 17:06:10'),
(3, 'Business Loan', 'Mkopo wa Biashara', 'Loans for business growth', 500000.00, 10000000.00, 15.00, 6, 36, 1, '2026-06-13 17:06:10'),
(4, 'Agriculture Loan', 'Mkopo wa Kilimo', 'Agricultural development loans', 200000.00, 5000000.00, 14.00, 6, 24, 1, '2026-06-13 17:06:10'),
(5, 'Housing Loan', 'Mkopo wa Nyumba', 'Home improvement and housing', 1000000.00, 20000000.00, 16.00, 12, 120, 1, '2026-06-13 17:06:10');

-- --------------------------------------------------------

--
-- Table structure for table `members`
--

CREATE TABLE `members` (
  `id` int(11) NOT NULL,
  `member_number` varchar(20) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `gender` enum('male','female','other') NOT NULL,
  `date_of_birth` date NOT NULL,
  `national_id` varchar(20) DEFAULT NULL,
  `phone` varchar(15) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `region` varchar(50) DEFAULT NULL,
  `district` varchar(50) DEFAULT NULL,
  `ward` varchar(50) DEFAULT NULL,
  `village` varchar(100) DEFAULT NULL,
  `occupation` varchar(100) DEFAULT NULL,
  `membership_date` date NOT NULL,
  `passport_photo` varchar(255) DEFAULT NULL,
  `status` enum('active','suspended','inactive') DEFAULT 'active',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `members`
--

INSERT INTO `members` (`id`, `member_number`, `first_name`, `last_name`, `gender`, `date_of_birth`, `national_id`, `phone`, `email`, `region`, `district`, `ward`, `village`, `occupation`, `membership_date`, `passport_photo`, `status`, `created_by`, `created_at`, `updated_at`) VALUES
(8, 'M20269063', 'MARCO', 'JOSEPH', 'male', '2026-06-13', NULL, '0765683291', 'marco@gmail.com', NULL, NULL, NULL, NULL, NULL, '2026-06-13', NULL, 'active', NULL, '2026-06-13 20:30:49', '2026-06-13 20:30:49'),
(10, 'M20260011', 'HUSSEIN', 'ABDALLA', 'male', '2026-06-13', '', '0775892103', 'husseinali2334@gmail.com', 'Dar es Salaam', 'MOTOTO', '', '', '', '2026-06-13', 'member_10_1781397112.jpg', 'active', NULL, '2026-06-13 20:47:09', '2026-06-14 00:31:52'),
(15, 'M20260078', 'Sultan', 'Abdulla', 'male', '2026-06-14', NULL, '0773154031', 'sultan@gmail.com', NULL, NULL, NULL, NULL, NULL, '2026-06-14', NULL, 'inactive', NULL, '2026-06-13 21:32:16', '2026-06-13 21:32:46'),
(17, 'M20269401', 'member', 'saccos', 'female', '2026-06-14', NULL, '0777424877', 'member@gmail.com', NULL, NULL, NULL, NULL, NULL, '2026-06-14', NULL, 'active', NULL, '2026-06-14 00:02:27', '2026-06-14 00:02:27');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `member_id` int(11) DEFAULT NULL,
  `title` varchar(255) DEFAULT NULL,
  `message` text DEFAULT NULL,
  `type` enum('email','sms','system') DEFAULT 'system',
  `is_read` tinyint(1) DEFAULT 0,
  `sent_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL,
  `email` varchar(100) NOT NULL,
  `token` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `password_resets`
--

INSERT INTO `password_resets` (`id`, `email`, `token`, `expires_at`, `used`, `created_at`) VALUES
(1, 'husseinali2334@gmail.com', '3d265896298f8ce99a436dcd2436e8da735efab6de62a5e9d40aa9921cbe3c16bfcb2019c8503dd32ea99378e36e6c9a006b232ad4dfbdbe3e7a38055ba54ced', '2026-06-14 04:01:13', 0, '2026-06-14 01:01:13'),
(2, 'husseinali2334@gmail.com', '2739897dfa8f1683a0f5df6e7aac7bfab03ab29174db70d8f620f918eafee54061e6e7afce007d26d22364f3cc57e1390bde3a63a21ca346d0dabdbc1452a887', '2026-06-14 04:04:02', 0, '2026-06-14 01:04:02'),
(3, 'husseinali2334@gmail.com', 'febd104a4ab3309dd5961e3e3672f91d66b31f25c10c0157559f43ef898625c2c74a82299b79412ca14d5e96b33d5d8bbf613d9261913144a814b456d88bfddd', '2026-06-14 04:04:21', 0, '2026-06-14 01:04:21'),
(4, 'husseinali2334@gmail.com', '87c67b0d17e92f425ee94e229739dcf8c9c9f4de2304ebdd6f06036b44ff89e8ef04ec919114d5c1f05f929aafbe19fb3fd0555346976c448a7d2613164b5f10', '2026-06-14 04:04:36', 0, '2026-06-14 01:04:36'),
(5, 'husseinali2334@gmail.com', 'ecfd8d9f2b93158cdd43216cc256ab267b3a1a817030840364a719e1b54314ff238f2e15d5d34688e1936eb24ca2c2ac827e059b6df4ac65f951bec59dead54a', '2026-06-14 04:04:54', 0, '2026-06-14 01:04:54'),
(6, 'husseinali2334@gmail.com', 'f82087c44f1fc9c484709d06a2cbdb5789b177342881fbc0e8af575036d4341ae03e7e3651145c5dce67e3681a7290b51d1c660f1ba1c95a75397533093a45e6', '2026-06-14 04:06:36', 0, '2026-06-14 01:06:36'),
(7, 'husseinali2334@gmail.com', '01c90ec0997bf647d02bf7c9a12a0d002f1309ce11c03331142784fc1b123238002882d4f619e72261f2b2871933f8a49a178082d2d8306b423e78fc63161167', '2026-06-14 04:09:41', 0, '2026-06-14 01:09:41'),
(8, 'husseinali2334@gmail.com', 'b51543c60cd168d307fb47fe8c0132e2471e939fa10ae9ccf485e5acdcface86b47549e764e400dcabe1bf3758a27e3ebb8fbfa98e3d88738ff98a79b444fe5c', '2026-06-14 04:09:55', 0, '2026-06-14 01:09:55'),
(9, 'husseinali2334@gmail.com', 'b7e01fd0b39d7f0507722787d80c7fba1c5a3db252d6ee98fc38e9c2baaa7e11cc4aaee9bfbc0cecf49cdf00b4c1f33827e39e6843163147428e0890869bf176', '2026-06-14 04:12:58', 0, '2026-06-14 01:12:58'),
(10, 'husseinali2334@gmail.com', 'abc29a7336626f0d18620cbf37c0466166a7a89b8f79e1c273cbad170247c58498ca696c1103b25553bb3a2fc54a0c29dacffb854fa9d736f0c5322a99445c0e', '2026-06-14 04:13:11', 0, '2026-06-14 01:13:11'),
(11, 'husseinali2334@gmail.com', '3121224c7f7f79c4baef2eb7091d1a44a5615dabd98e70e76984bbac47663469de1f882d8b7130d3c870cd6d0a86ba32f52945f0156d69784fb499f87f8ba305', '2026-06-14 04:15:16', 0, '2026-06-14 01:15:16'),
(12, 'husseinali2334@gmail.com', 'de8ca6c279a71ba9170717c94a6354aaeea1169cfa771aef1d3e94916052a769718d9c75d829beb79d87b1b3d66c811d7f04600216074dbce009bb56ca0e73ca', '2026-06-14 04:16:49', 0, '2026-06-14 01:16:49'),
(13, 'husseinali2334@gmail.com', 'b26c47d170d267c0612d43ed71705290e00dd9b2eafde2bf1f1a36a00f465a09e6310d051ebb864a162ccb29160dd74c1d240c2ba21c085f51ba24b9ac8e5914', '2026-06-14 04:17:06', 0, '2026-06-14 01:17:06'),
(14, 'husseinali2334@gmail.com', '869ba6d39e4897f2932b3fa400cde1f49ffc81454e8aadd99791ea08d7c79610e467708c065cc6fb47a4aea613235e226374bca13898071e9e07548b1e6e312a', '2026-06-14 04:21:16', 0, '2026-06-14 01:21:16'),
(15, 'husseinali2334@gmail.com', '805935754cea450e296224ad35ff7cf9bd4d271f83d7c59688476ff769efaa8a766c308d2882c3001325d17a7b2e9f5179d57aa4f21f03e581acdff35ae750ed', '2026-06-14 04:22:02', 0, '2026-06-14 01:22:02'),
(17, 'husseinali2334@gmail.com', 'a684219c93d10d8be8e18a71181ae7d0b003514a3eb0b718b6b1e358e541f2a94d861608fddd871c49b0f665b924401259eec48e30af8340c02ff3115013d850', '2026-06-15 03:26:12', 0, '2026-06-14 01:26:12');

-- --------------------------------------------------------

--
-- Table structure for table `savings`
--

CREATE TABLE `savings` (
  `id` int(11) NOT NULL,
  `receipt_number` varchar(50) NOT NULL,
  `member_id` int(11) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `deposit_date` date NOT NULL,
  `deposit_type` enum('deposit','withdrawal') DEFAULT 'deposit',
  `payment_method` enum('cash','bank_transfer','mobile_money','cheque') DEFAULT 'cash',
  `transaction_reference` varchar(100) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `recorded_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `savings`
--

INSERT INTO `savings` (`id`, `receipt_number`, `member_id`, `amount`, `deposit_date`, `deposit_type`, `payment_method`, `transaction_reference`, `notes`, `recorded_by`, `created_at`) VALUES
(2, 'RCP202606133948', 10, 55000.00, '2026-06-13', 'deposit', 'cash', 'TRX-2026-001', '', 1, '2026-06-13 20:58:07'),
(3, 'WDL202606135479', 10, 55000.00, '2026-06-13', 'withdrawal', 'cash', NULL, '', 1, '2026-06-13 20:58:20'),
(4, 'RCP202606136211', 10, 2000000.00, '2026-06-14', 'deposit', 'cash', '0002023', '', 17, '2026-06-13 21:52:21'),
(5, 'WDL202606139157', 10, 100000.00, '2026-06-14', 'withdrawal', 'cash', NULL, '', 17, '2026-06-13 21:52:41'),
(6, 'RCP202606143202', 8, 10000000.00, '2026-06-14', 'deposit', 'bank_transfer', '0002024', '', 18, '2026-06-13 22:18:30'),
(7, 'WDL202606146689', 8, 55000.00, '2026-06-14', 'withdrawal', 'cash', NULL, '', 18, '2026-06-13 22:18:50'),
(8, 'WDR20260614021928707', 10, 55000.00, '2026-06-14', 'withdrawal', 'bank_transfer', '', '', 10, '2026-06-14 00:19:28'),
(9, 'RCP20260614022003957', 10, 100000000.00, '2026-06-14', 'deposit', 'bank_transfer', '00034', '', 10, '2026-06-14 00:20:03'),
(10, 'WDR20260614022016508', 10, 55000.00, '2026-06-14', 'withdrawal', 'mobile_money', '', '', 10, '2026-06-14 00:20:16');

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `setting_type` enum('text','number','boolean','json') DEFAULT 'text',
  `description` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`id`, `setting_key`, `setting_value`, `setting_type`, `description`, `updated_at`) VALUES
(1, 'org_name', 'Tanzania SACCOS', 'text', 'Organization Name', '2026-06-13 17:06:10'),
(2, 'org_email', 'info@saccos.co.tz', 'text', 'Organization Email', '2026-06-13 17:06:10'),
(3, 'org_phone', '+255XXXXXXXXX', 'text', 'Organization Phone', '2026-06-13 17:06:10'),
(4, 'org_address', 'Dar es Salaam, Tanzania', 'text', 'Organization Address', '2026-06-13 17:06:10'),
(5, 'currency', 'TZS', 'text', 'Currency', '2026-06-13 17:06:10'),
(6, 'date_format', 'Y-m-d', 'text', 'Date Format', '2026-06-13 17:06:10'),
(7, 'timezone', 'Africa/Dar_es_Salaam', 'text', 'Timezone', '2026-06-13 17:06:10'),
(8, 'language', 'en', 'text', 'Default Language', '2026-06-13 17:06:10'),
(9, 'share_price', '1000', 'number', 'Share Price per Unit', '2026-06-13 17:06:10'),
(10, 'savings_interest_rate', '5', 'number', 'Savings Interest Rate (%)', '2026-06-13 17:06:10'),
(11, 'loan_interest_rate', '12', 'number', 'Default Loan Interest Rate (%)', '2026-06-13 17:06:10'),
(12, 'max_loan_multiplier', '3', 'number', 'Maximum Loan Multiple (x savings)', '2026-06-13 17:06:10'),
(13, 'late_penalty_rate', '2', 'number', 'Late Payment Penalty Rate (%)', '2026-06-13 17:06:10');

-- --------------------------------------------------------

--
-- Table structure for table `shares`
--

CREATE TABLE `shares` (
  `id` int(11) NOT NULL,
  `share_number` varchar(50) NOT NULL,
  `member_id` int(11) NOT NULL,
  `share_value` decimal(15,2) NOT NULL,
  `number_of_shares` int(11) NOT NULL,
  `total_amount` decimal(15,2) NOT NULL,
  `purchase_date` date NOT NULL,
  `payment_status` enum('paid','pending','partial') DEFAULT 'paid',
  `transaction_reference` varchar(100) DEFAULT NULL,
  `recorded_by` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `shares`
--

INSERT INTO `shares` (`id`, `share_number`, `member_id`, `share_value`, `number_of_shares`, `total_amount`, `purchase_date`, `payment_status`, `transaction_reference`, `recorded_by`, `created_at`) VALUES
(2, 'SHR202606138017', 10, 1000.00, 1, 1000.00, '2026-06-14', 'partial', '', 17, '2026-06-13 21:55:31');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `role` enum('admin','manager','accountant','loan_officer','auditor','member') DEFAULT 'member',
  `member_id` int(11) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `remember_token` varchar(255) DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `last_ip` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `email`, `password`, `full_name`, `role`, `member_id`, `is_active`, `remember_token`, `last_login`, `last_ip`, `created_at`, `updated_at`) VALUES
(1, 'hussein', 'admin@saccos.co.tz', '$2y$10$/8aaWMN9O6GbSfWpN8ugKOy5CZs.IIrAqa.4iGb61ydsW0iRQ53ZG', 'Hussein Ali Abdulrahman', 'admin', NULL, 1, NULL, '2026-06-14 03:09:20', '127.0.0.1', '2026-06-13 17:06:10', '2026-06-14 00:09:20'),
(8, 'marco', 'marco@gmail.com', '$2y$10$GedTU6l2OSPE.Qkd5LlQDuCcAa7.8xS.uZs/n0jAMf6AnZR480hpi', 'MARCO JOSEPH', 'member', 8, 1, NULL, NULL, NULL, '2026-06-13 20:30:49', '2026-06-13 20:30:49'),
(10, 'husseinali2334', 'husseinali2334@gmail.com', '$2y$10$s2iKJ8/YDzS.P4WCH9D4u.ZbuJeGR6J.Fe1pUkLppq3LZOuHCfLcS', 'ABDALLA ABDALLA', 'member', 10, 1, NULL, '2026-06-14 03:10:40', '127.0.0.1', '2026-06-13 20:47:09', '2026-06-14 01:26:02'),
(15, 'admin@saccos.co.tz', 'sultan@gmail.com', '$2y$10$JihUcB4VzYHSJ/S1lkdaK.Ujh9aok0CugsNX1XjwD36efEGXgI0Ki', 'Sultan Abdulla', 'member', 15, 1, NULL, NULL, NULL, '2026-06-13 21:32:16', '2026-06-13 21:49:56'),
(17, 'ali', 'ali@gmail.com', '$2y$10$TkLTWskoQNa2Rmp44YB4Bu4tLh/rDxJ4JTG.ryhTMMRe.UR66adKK', 'Ali Abdullah', 'manager', NULL, 1, NULL, '2026-06-14 00:49:15', '127.0.0.1', '2026-06-13 21:39:07', '2026-06-13 22:08:47'),
(18, 'tatu', 'tatu@gmail.com', '$2y$10$v0/QuhLaD64YE3p21RkNouIQQLcIeFFxuAlu4jCE.M6Whym9uKtri', 'tatu haji', 'accountant', NULL, 1, NULL, '2026-06-14 01:14:32', '127.0.0.1', '2026-06-13 22:10:25', '2026-06-13 22:27:56'),
(19, 'audit', 'audit@gmail.com', '$2y$10$YSozhN7mjTeU3bO5TYvl/eKiAqX9IOsPy3Y.uMtkiS.uuIzrDXaYS', 'Ismail Ahsante', 'auditor', NULL, 1, NULL, '2026-06-14 01:30:21', '127.0.0.1', '2026-06-13 22:29:48', '2026-06-13 22:52:50'),
(20, 'loan', 'loan@gmail.com', '$2y$10$5jRMFPI3rj0zQvFZ5VKKiO33j/9OFefcqXHFsQMN3.fdfiqUqNZQO', 'loan hussein Officer', 'loan_officer', NULL, 1, NULL, '2026-06-14 02:59:51', '127.0.0.1', '2026-06-13 22:54:36', '2026-06-13 23:59:51'),
(21, 'member', 'member@gmail.com', '$2y$10$ew0ICAIxkuxFwF7ubR46nu6k9xzllK6k0mWMoSrL7NTjmgKxU9d9K', 'member saccos', 'member', 17, 1, NULL, '2026-06-14 03:07:15', '127.0.0.1', '2026-06-14 00:02:27', '2026-06-14 00:07:15');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_action` (`action`),
  ADD KEY `idx_timestamp` (`timestamp`);

--
-- Indexes for table `audit_trails`
--
ALTER TABLE `audit_trails`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `idx_table_record` (`table_name`,`record_id`);

--
-- Indexes for table `guarantors`
--
ALTER TABLE `guarantors`
  ADD PRIMARY KEY (`id`),
  ADD KEY `member_id` (`member_id`),
  ADD KEY `idx_loan` (`loan_id`);

--
-- Indexes for table `loans`
--
ALTER TABLE `loans`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `loan_number` (`loan_number`),
  ADD KEY `loan_type_id` (`loan_type_id`),
  ADD KEY `approved_by` (`approved_by`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_loan_number` (`loan_number`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_member` (`member_id`);

--
-- Indexes for table `loan_documents`
--
ALTER TABLE `loan_documents`
  ADD PRIMARY KEY (`id`),
  ADD KEY `loan_id` (`loan_id`),
  ADD KEY `uploaded_by` (`uploaded_by`);

--
-- Indexes for table `loan_payments`
--
ALTER TABLE `loan_payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `payment_number` (`payment_number`),
  ADD KEY `recorded_by` (`recorded_by`),
  ADD KEY `idx_loan` (`loan_id`),
  ADD KEY `idx_payment_number` (`payment_number`),
  ADD KEY `idx_date` (`payment_date`);

--
-- Indexes for table `loan_types`
--
ALTER TABLE `loan_types`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `members`
--
ALTER TABLE `members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `member_number` (`member_number`),
  ADD UNIQUE KEY `national_id` (`national_id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_member_number` (`member_number`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_phone` (`phone`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `member_id` (`member_id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_read` (`is_read`);

--
-- Indexes for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_token` (`token`),
  ADD KEY `idx_email` (`email`),
  ADD KEY `idx_used_expires` (`used`,`expires_at`);

--
-- Indexes for table `savings`
--
ALTER TABLE `savings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `receipt_number` (`receipt_number`),
  ADD KEY `recorded_by` (`recorded_by`),
  ADD KEY `idx_member` (`member_id`),
  ADD KEY `idx_date` (`deposit_date`),
  ADD KEY `idx_receipt` (`receipt_number`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indexes for table `shares`
--
ALTER TABLE `shares`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `share_number` (`share_number`),
  ADD KEY `recorded_by` (`recorded_by`),
  ADD KEY `idx_member` (`member_id`),
  ADD KEY `idx_share_number` (`share_number`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_role` (`role`),
  ADD KEY `idx_member` (`member_id`),
  ADD KEY `idx_active` (`is_active`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=79;

--
-- AUTO_INCREMENT for table `audit_trails`
--
ALTER TABLE `audit_trails`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `guarantors`
--
ALTER TABLE `guarantors`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `loans`
--
ALTER TABLE `loans`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `loan_documents`
--
ALTER TABLE `loan_documents`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `loan_payments`
--
ALTER TABLE `loan_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `loan_types`
--
ALTER TABLE `loan_types`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `members`
--
ALTER TABLE `members`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT for table `savings`
--
ALTER TABLE `savings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `settings`
--
ALTER TABLE `settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `shares`
--
ALTER TABLE `shares`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `activity_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `audit_trails`
--
ALTER TABLE `audit_trails`
  ADD CONSTRAINT `audit_trails_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `guarantors`
--
ALTER TABLE `guarantors`
  ADD CONSTRAINT `guarantors_ibfk_1` FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `guarantors_ibfk_2` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`);

--
-- Constraints for table `loans`
--
ALTER TABLE `loans`
  ADD CONSTRAINT `loans_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  ADD CONSTRAINT `loans_ibfk_2` FOREIGN KEY (`loan_type_id`) REFERENCES `loan_types` (`id`),
  ADD CONSTRAINT `loans_ibfk_3` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `loans_ibfk_4` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `loan_documents`
--
ALTER TABLE `loan_documents`
  ADD CONSTRAINT `loan_documents_ibfk_1` FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `loan_documents_ibfk_2` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `loan_payments`
--
ALTER TABLE `loan_payments`
  ADD CONSTRAINT `loan_payments_ibfk_1` FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `loan_payments_ibfk_2` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `members`
--
ALTER TABLE `members`
  ADD CONSTRAINT `members_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `notifications_ibfk_2` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `savings`
--
ALTER TABLE `savings`
  ADD CONSTRAINT `savings_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `savings_ibfk_2` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `shares`
--
ALTER TABLE `shares`
  ADD CONSTRAINT `shares_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `shares_ibfk_2` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
