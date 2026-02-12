-- phpMyAdmin SQL Dump
-- version 4.9.0.1
-- https://www.phpmyadmin.net/
--
-- Host: sql303.infinityfree.com
-- Generation Time: Feb 12, 2026 at 12:21 PM
-- Server version: 11.4.10-MariaDB
-- PHP Version: 7.2.22

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `if0_39923386_blacky`
--

-- --------------------------------------------------------

--
-- Table structure for table `category`
--

CREATE TABLE `category` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `category`
--

INSERT INTO `category` (`id`, `name`, `description`) VALUES
(1, 'Tote Bags', 'Spacious and versatile tote bags perfect for everyday use, shopping, and work. Our totes combine style with functionality.'),
(2, 'Shoulder Bags', 'Elegant shoulder bags designed for comfort and sophistication. Perfect for both casual and formal occasions.'),
(3, 'Satchels', 'Classic satchel bags with timeless appeal. Professional yet stylish, ideal for office and business settings.'),
(4, 'Clutches', 'Compact and chic clutch bags for evening events and special occasions. Add a touch of glamour to your outfit.'),
(5, 'Backpacks', 'Functional backpacks with modern design. Perfect for students, travelers, and active lifestyles.'),
(6, 'Crossbody Bags', 'Convenient crossbody bags that keep your essentials within reach. Stylish and practical for daily use.'),
(7, 'Bucket Bags', 'Trendy bucket bags with a relaxed, bohemian vibe. Perfect for casual outings and beach days.'),
(8, 'Hobo Bags', 'Comfortable hobo bags with a relaxed silhouette. Ideal for those who prefer a more laid-back style.'),
(9, 'Mini Bags', 'Adorable mini bags for a playful touch. Perfect for evenings out or as statement accessories.'),
(10, 'Laptop Bags', 'Professional laptop bags designed to protect your devices while maintaining style. Perfect for the modern professional.');

-- --------------------------------------------------------

--
-- Table structure for table `pre_orders`
--

CREATE TABLE `pre_orders` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `customer_name` varchar(100) NOT NULL,
  `customer_phone` varchar(20) NOT NULL,
  `customer_location` text NOT NULL,
  `payment_option` enum('full','half') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `order_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` enum('pending','confirmed','cancelled') DEFAULT 'pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `image_path` varchar(234) NOT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `sku` varchar(100) DEFAULT NULL,
  `weight` decimal(10,2) DEFAULT NULL,
  `dimensions` varchar(50) DEFAULT NULL,
  `stock_status` enum('in_stock','pre_order') DEFAULT 'in_stock',
  `pre_order_end_time` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `name`, `category_id`, `image_path`, `price`, `description`, `sku`, `weight`, `dimensions`, `stock_status`, `pre_order_end_time`, `created_at`) VALUES
(50, 'H.U Office', 2, '', '17000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 01:42:01'),
(51, 'H.U Office', 2, '', '17000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 01:42:01'),
(52, 'H.U Office', 2, '', '17000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 01:42:01'),
(53, 'H.U Office', 2, '', '17000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 01:42:01'),
(54, 'Mini Canvas', 6, '', '10000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 02:01:06'),
(55, 'Mini Canvas', 6, '', '10000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 02:01:06'),
(56, 'Mini Canvas', 6, '', '10000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 02:01:06'),
(57, 'Mini Canvas', 6, '', '10000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 02:01:06'),
(58, 'Mini Canvas', 6, '', '10000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 02:01:06'),
(59, 'Mini Canvas', 6, '', '10000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 02:01:06'),
(68, 'Cotton Canva Large', 7, '', '18000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 02:36:19'),
(69, 'Cotton Canva Large', 7, '', '20000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 02:36:19'),
(70, 'Cotton Canva Large', 7, '', '20000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 02:36:19'),
(71, 'Cotton Canva Large', 7, '', '20000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 02:36:19'),
(72, 'Messenger Bag', 8, '', '22000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 02:39:26'),
(73, 'Messenger Bag', 8, '', '22000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 02:39:26'),
(74, 'Messenger Bag', 8, '', '22000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 02:39:26'),
(75, 'Messenger Bag', 8, '', '22000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-20 02:39:26'),
(96, 'Embro', 1, 'uploads/1758788239_0_1000168800.png', '12000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-25 08:17:18'),
(97, 'Simple Armp', 6, 'uploads/1758788399_0_1000168797.png', '12000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-25 08:19:59'),
(137, 'Chain 2nd', 1, 'uploads/1759199991_0_0_zzz.jpg', '30000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-30 02:39:51'),
(138, 'Chain 2nd', 1, 'uploads/1759200030_0_0_zz.jpg', '30000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-30 02:40:30'),
(139, 'Chain 2nd', 1, 'uploads/1759200057_0_0_z.jpg', '30000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-30 02:40:57'),
(140, 'Ory Large', 7, 'uploads/1759200516_0_0_xxx.jpg', '20000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-30 02:48:36'),
(141, 'Ory Large', 7, 'uploads/1759200550_0_0_xx.png', '20000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-09-30 02:49:10'),
(142, 'H.H', 6, 'uploads/1759652758_0_0_1000172000.png', '70000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-10-05 08:25:58'),
(143, 'H.H', 6, 'uploads/1759652876_0_0_1000172001.png', '70000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-10-05 08:27:56'),
(144, 'H.H', 6, 'uploads/1759652909_0_0_1000170459.png', '70000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-10-05 08:28:29'),
(145, 'H.H', 6, 'uploads/1759652998_0_0_1000170457.png', '70000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-10-05 08:29:58'),
(146, ' O.T Large', 7, 'uploads/1759653078_0_0_1000170452.png', '65000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-10-05 08:31:18'),
(147, 'B.U Large', 7, 'uploads/1759890882_0_0_1759257988737.png', '20000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-10-08 02:34:42'),
(148, 'New Minvers', 6, 'uploads/1760496916_0_0_1760494892178.png', '25000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-10-15 02:55:16'),
(149, 'Vantage Ft', 1, 'uploads/1760497165_0_0_1760494533432.png', '180000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-10-15 02:59:25'),
(150, 'New Minvers', 6, 'uploads/1760497338_0_0_1760494892178.png', '25000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-10-15 03:02:18'),
(151, 'Vantage Ft', 1, 'uploads/1760497655_0_0_1760494530585.png', '18000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-10-15 03:07:35'),
(153, 'Nohoo Wave', 2, 'uploads/1760498032_0_0_1760494971267.png', '25000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-10-15 03:13:52'),
(154, 'Zip Clos', 6, 'uploads/1760498237_0_0_1760494699460.png', '15000.00', NULL, NULL, NULL, NULL, 'in_stock', NULL, '2025-10-15 03:17:17');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','user') DEFAULT 'user',
  `status` enum('active','pending') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password`, `role`, `status`, `created_at`) VALUES
(1, 'Admin User', 'admin@blacklady.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'active', '2025-01-01 00:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `product_images`
--

CREATE TABLE `product_images` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `image_path` varchar(255) NOT NULL,
  `is_primary` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `product_images`
--

INSERT INTO `product_images` (`id`, `product_id`, `image_path`, `is_primary`) VALUES
(1, 50, 'uploads/1758332521_a.png', 1),
(2, 51, 'uploads/1758332521_b.png', 1),
(3, 52, 'uploads/1758332521_c.png', 1),
(4, 53, 'uploads/1758332521_d.png', 1),
(5, 54, 'uploads/1758333666_1.png', 1),
(6, 55, 'uploads/1758333666_1758333177649.png', 1),
(7, 56, 'uploads/1758333666_1758333174268.png', 1),
(8, 57, 'uploads/1758333666_1758333171263.png', 1),
(9, 58, 'uploads/1758333666_1758333180356.png', 1),
(10, 59, 'uploads/1758333666_1758333182931.png', 1),
(15, 68, 'uploads/1758335779_Photoroom-20250919_171049_3.png', 1),
(16, 69, 'uploads/1758335779_Photoroom-20250919_171049_2.png', 1),
(17, 70, 'uploads/1758335779_Photoroom-20250919_171048_1.png', 1),
(18, 71, 'uploads/1758335779_Photoroom-20250919_161447789.png', 1),
(19, 72, 'uploads/1758335966_Photoroom-20250919_170747730.png', 1),
(20, 73, 'uploads/1758335966_Photoroom-20250919_171049_6.png', 1),
(21, 74, 'uploads/1758335966_Photoroom-20250919_171049_4.png', 1),
(22, 75, 'uploads/1758335966_Photoroom-20250919_171049_5.png', 1),
(48, 146, 'uploads/1759653078_0_1_1000170451.png', 1),
(49, 146, 'uploads/1759653078_0_2_1000170450.png', 0),
(50, 146, 'uploads/1759653078_0_3_1000170449.png', 0),
(51, 146, 'uploads/1759653078_0_4_1000170448.png', 0),
(52, 146, 'uploads/1759653078_0_5_1000170447.png', 0),
(53, 146, 'uploads/1759653078_0_6_1000170446.png', 0),
(54, 147, 'uploads/1759890882_0_1_1759258016533.png', 1),
(55, 148, 'uploads/1760496916_0_1_1760494904372.png', 1),
(57, 154, 'uploads/1760498237_0_1_1760494706930.png', 1),
(58, 154, 'uploads/1760498237_0_2_1760494712136.png', 0),
(59, 154, 'uploads/1760498237_0_3_1760494714735.png', 0),
(60, 154, 'uploads/1760498237_0_4_1760494718766.png', 0),
(61, 154, 'uploads/1760498237_0_5_1760494892178.png', 0);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `category`
--
ALTER TABLE `category`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `pre_orders`
--
ALTER TABLE `pre_orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_category` (`category_id`),
  ADD KEY `idx_stock_status` (`stock_status`);

--
-- Indexes for table `product_images`
--
ALTER TABLE `product_images`
  ADD PRIMARY KEY (`id`),
  ADD KEY `product_id` (`product_id`);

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
-- AUTO_INCREMENT for table `category`
--
ALTER TABLE `category`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `pre_orders`
--
ALTER TABLE `pre_orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=155;

--
-- AUTO_INCREMENT for table `product_images`
--
ALTER TABLE `product_images`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=62;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `pre_orders`
--
ALTER TABLE `pre_orders`
  ADD CONSTRAINT `pre_orders_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `products`
--
ALTER TABLE `products`
  ADD CONSTRAINT `fk_category` FOREIGN KEY (`category_id`) REFERENCES `category` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `product_images`
--
ALTER TABLE `product_images`
  ADD CONSTRAINT `product_images_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;