-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 13, 2026 at 10:49 AM
-- Server version: 8.4.3
-- PHP Version: 8.3.16

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `cakra_apps`
--

DELIMITER $$
--
-- Procedures
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_assert_batch_scope` (IN `p_batch_id` BIGINT UNSIGNED, IN `p_org` BIGINT UNSIGNED, IN `p_unit` BIGINT UNSIGNED)   BEGIN
  IF p_batch_id IS NOT NULL AND NOT EXISTS (
       SELECT 1 FROM product_batches
       WHERE id = p_batch_id AND organization_id = p_org
         AND (organization_unit_id IS NULL OR organization_unit_id = p_unit)) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Batch tidak berlaku untuk unit ini';
  END IF;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `active_ingredients`
--

CREATE TABLE `active_ingredients` (
  `id` bigint UNSIGNED NOT NULL,
  `name` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `inn_name` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cas_number` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `active_ingredients`
--

INSERT INTO `active_ingredients` (`id`, `name`, `inn_name`, `cas_number`, `description`, `created_at`, `updated_at`) VALUES
(1, 'Paracetamol', 'Acetaminophen', '103-90-2', 'Analgesik dan antipiretik', '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(2, 'Amoxicillin', 'Amoxicillin', '26787-78-0', 'Antibiotik golongan penisilin', '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(3, 'Warfarin', 'Warfarin', '81-81-2', 'Antikoagulan', '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(4, 'Ibuprofen', 'Ibuprofen', '15687-27-1', 'NSAID, analgesik dan antiinflamasi', '2026-11-20 10:00:00', '2026-11-20 10:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `cash_transactions`
--

CREATE TABLE `cash_transactions` (
  `id` bigint UNSIGNED NOT NULL,
  `transaction_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `transaction_date` datetime NOT NULL,
  `transaction_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference_type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference_id` bigint UNSIGNED NOT NULL,
  `description` varchar(180) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `payment_method` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL
) ;

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `id` bigint UNSIGNED NOT NULL,
  `module` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'general',
  `type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'umum',
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED DEFAULT NULL,
  `parent_id` bigint UNSIGNED DEFAULT NULL,
  `org_scope_key` bigint UNSIGNED GENERATED ALWAYS AS (coalesce(`organization_id`,0)) STORED
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`id`, `module`, `type`, `name`, `description`, `is_active`, `created_at`, `updated_at`, `organization_id`, `parent_id`) VALUES
(1, 'pharmacy', 'obat', 'Analgesik', NULL, 1, '2026-11-06 02:26:11', '2026-11-14 23:55:32', NULL, NULL),
(2, 'pharmacy', 'obat', 'Antibiotik', NULL, 1, '2026-11-06 17:27:48', '2026-11-14 20:09:28', NULL, NULL),
(4, 'pharmacy', 'obat', 'Vitamin', NULL, 1, '2026-11-14 20:09:39', '2026-11-14 20:09:39', NULL, NULL),
(5, 'pharmacy', 'obat', 'Antihistamin', NULL, 1, '2026-11-14 23:39:15', '2026-11-14 23:39:15', NULL, NULL),
(6, 'pharmacy', 'obat', 'Antihistaminaas', NULL, 1, '2026-11-14 23:39:15', '2026-11-22 21:41:13', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `category_types`
--

CREATE TABLE `category_types` (
  `id` tinyint UNSIGNED NOT NULL,
  `module` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` smallint UNSIGNED DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `category_types`
--

INSERT INTO `category_types` (`id`, `module`, `code`, `label`, `sort_order`, `is_active`) VALUES
(1, 'pharmacy', 'obat', 'Obat', 1, 1),
(2, 'pharmacy', 'alkes', 'Alat Kesehatan', 2, 1),
(3, 'pharmacy', 'herbal', 'Herbal', 3, 1),
(4, 'pharmacy', 'vitamin', 'Vitamin & Suplemen', 4, 1),
(5, 'pharmacy', 'kosmetik', 'Kosmetik', 5, 1),
(6, 'pharmacy', 'umum', 'Umum', 6, 1),
(7, 'minimarket', 'makanan', 'Makanan', 1, 1),
(8, 'minimarket', 'minuman', 'Minuman', 2, 1),
(9, 'minimarket', 'sembako', 'Sembako', 3, 1),
(10, 'minimarket', 'kebersihan', 'Kebersihan', 4, 1),
(11, 'minimarket', 'rumah_tangga', 'Rumah Tangga', 5, 1),
(12, 'minimarket', 'rokok', 'Rokok', 6, 1),
(13, 'minimarket', 'umum', 'Umum', 7, 1);

-- --------------------------------------------------------

--
-- Table structure for table `customers`
--

CREATE TABLE `customers` (
  `id` bigint UNSIGNED NOT NULL,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `member_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `barcode` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_type_id` bigint UNSIGNED DEFAULT NULL,
  `phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED DEFAULT NULL COMMENT 'NULL = dipakai bersama semua organisasi'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `customers`
--

INSERT INTO `customers` (`id`, `code`, `member_number`, `barcode`, `name`, `customer_type`, `customer_type_id`, `phone`, `email`, `address`, `is_active`, `created_by`, `updated_by`, `created_at`, `updated_at`, `organization_id`) VALUES
(1, 'CUS-00001', NULL, '8889978657667', 'abce', 'grosir', 2, '082214', 'abc@gmail.com', 'ksasa', 1, 1, 1, '2026-11-06 18:56:25', '2026-11-06 18:56:33', NULL),
(2, 'CUS-00002', NULL, NULL, 'Customer 2', 'Retail', 1, '088234221', 'customer@gmail.com', '-', 1, 1, NULL, '2026-11-29 06:34:33', '2026-11-29 06:34:33', NULL),
(3, 'CUS-CNA-00002', NULL, NULL, 'ADI', 'Individu', 9, '099898', 'adi@gmail.com', 'ajhsjahsjahsas', 1, 1, NULL, '2026-12-10 00:14:56', '2026-12-10 00:14:56', 2);

-- --------------------------------------------------------

--
-- Table structure for table `customer_payments`
--

CREATE TABLE `customer_payments` (
  `id` bigint UNSIGNED NOT NULL,
  `payment_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_id` bigint UNSIGNED NOT NULL,
  `sale_id` bigint UNSIGNED DEFAULT NULL,
  `distribution_order_id` bigint UNSIGNED DEFAULT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `payment_method` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL
) ;

-- --------------------------------------------------------

--
-- Table structure for table `customer_payment_allocations`
--

CREATE TABLE `customer_payment_allocations` (
  `id` bigint UNSIGNED NOT NULL,
  `customer_payment_id` bigint UNSIGNED NOT NULL,
  `sale_id` bigint UNSIGNED DEFAULT NULL,
  `distribution_order_id` bigint UNSIGNED DEFAULT NULL,
  `allocated_amount` decimal(18,2) NOT NULL,
  `allocation_date` date NOT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `target_type` varchar(20) COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS ((case when (`sale_id` is not null) then _utf8mb4'sale' when (`distribution_order_id` is not null) then _utf8mb4'distribution' end)) STORED,
  `target_id` bigint UNSIGNED GENERATED ALWAYS AS (coalesce(`sale_id`,`distribution_order_id`)) STORED
) ;

--
-- Triggers `customer_payment_allocations`
--
DELIMITER $$
CREATE TRIGGER `trg_cpa_validate_before_insert` BEFORE INSERT ON `customer_payment_allocations` FOR EACH ROW BEGIN
    IF (
        (NEW.sale_id IS NULL AND NEW.distribution_order_id IS NULL)
        OR
        (NEW.sale_id IS NOT NULL AND NEW.distribution_order_id IS NOT NULL)
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Allocation must reference exactly one target';
    END IF;

    IF NEW.allocated_amount <= 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Allocated amount must be greater than zero';
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_cpa_validate_before_update` BEFORE UPDATE ON `customer_payment_allocations` FOR EACH ROW BEGIN
    IF (
        (NEW.sale_id IS NULL AND NEW.distribution_order_id IS NULL)
        OR
        (NEW.sale_id IS NOT NULL AND NEW.distribution_order_id IS NOT NULL)
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Allocation must reference exactly one target';
    END IF;

    IF NEW.allocated_amount <= 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Allocated amount must be greater than zero';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `customer_types`
--

CREATE TABLE `customer_types` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED DEFAULT NULL,
  `code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `customer_types`
--

INSERT INTO `customer_types` (`id`, `organization_id`, `code`, `name`, `description`, `is_system`, `is_active`, `created_by`, `updated_by`, `created_at`, `updated_at`) VALUES
(1, NULL, 'RETAIL', 'Retail', NULL, 1, 1, NULL, NULL, '2026-12-10 00:13:15', '2026-12-10 00:13:15'),
(2, NULL, 'WHOLESALE', 'Grosir', NULL, 1, 1, NULL, NULL, '2026-12-10 00:13:15', '2026-12-10 00:13:15'),
(3, NULL, 'RESELLER', 'Reseller', NULL, 1, 1, NULL, NULL, '2026-12-10 00:13:15', '2026-12-10 00:13:15'),
(4, NULL, 'DISTRIBUTOR', 'Distributor', NULL, 1, 1, NULL, NULL, '2026-12-10 00:13:15', '2026-12-10 00:13:15'),
(5, NULL, 'UMKM', 'UMKM', NULL, 1, 1, NULL, NULL, '2026-12-10 00:13:15', '2026-12-10 00:13:15'),
(6, NULL, 'COOPERATIVE', 'Koperasi', NULL, 1, 1, NULL, NULL, '2026-12-10 00:13:15', '2026-12-10 00:13:15'),
(7, NULL, 'CORPORATE', 'Perusahaan', NULL, 1, 1, NULL, NULL, '2026-12-10 00:13:15', '2026-12-10 00:13:15'),
(8, NULL, 'GOVERNMENT', 'Instansi', NULL, 1, 1, NULL, NULL, '2026-12-10 00:13:15', '2026-12-10 00:13:15'),
(9, NULL, 'INDIVIDUAL', 'Individu', NULL, 1, 1, NULL, NULL, '2026-12-10 00:13:15', '2026-12-10 00:13:15');

-- --------------------------------------------------------

--
-- Table structure for table `deliveries`
--

CREATE TABLE `deliveries` (
  `id` bigint UNSIGNED NOT NULL,
  `delivery_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `distribution_order_id` bigint UNSIGNED NOT NULL,
  `delivery_date` date NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `recipient_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recipient_phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `shipping_address` text COLLATE utf8mb4_unicode_ci,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `location_id` bigint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `delivery_items`
--

CREATE TABLE `delivery_items` (
  `id` bigint UNSIGNED NOT NULL,
  `delivery_id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `distribution_item_id` bigint UNSIGNED NOT NULL,
  `batch_id` bigint UNSIGNED DEFAULT NULL,
  `quantity_dispatched` decimal(18,3) NOT NULL DEFAULT '0.000',
  `unit_price` decimal(18,2) NOT NULL DEFAULT '0.00',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `distribution_items`
--

CREATE TABLE `distribution_items` (
  `id` bigint UNSIGNED NOT NULL,
  `distribution_order_id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `quantity` decimal(18,3) NOT NULL DEFAULT '0.000',
  `unit_price` decimal(18,2) NOT NULL DEFAULT '0.00',
  `discount_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `subtotal` decimal(18,2) NOT NULL DEFAULT '0.00',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `distribution_orders`
--

CREATE TABLE `distribution_orders` (
  `id` bigint UNSIGNED NOT NULL,
  `order_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_id` bigint UNSIGNED NOT NULL,
  `order_date` date NOT NULL,
  `requested_delivery_date` date DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `subtotal` decimal(18,2) NOT NULL DEFAULT '0.00',
  `discount_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `tax_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `total_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `doctors`
--

CREATE TABLE `doctors` (
  `id` bigint UNSIGNED NOT NULL,
  `name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `sip_number` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `specialization` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

--
-- Dumping data for table `doctors`
--

INSERT INTO `doctors` (`id`, `name`, `sip_number`, `specialization`, `phone`, `address`, `is_active`, `notes`, `created_at`, `updated_at`) VALUES
(1, 'Dr. Sunda', '1234567789', 'Penyakit', '082213212321', 'Jalan TOkoh Negara Desa Damai Sejahtera Kecamtan Linglung', 1, '-', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `document_number_counters`
--

CREATE TABLE `document_number_counters` (
  `document_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_key` char(8) COLLATE utf8mb4_unicode_ci NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL DEFAULT '0',
  `organization_unit_id` bigint UNSIGNED NOT NULL DEFAULT '0',
  `location_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `next_number` int UNSIGNED NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `document_number_counters`
--

INSERT INTO `document_number_counters` (`document_type`, `date_key`, `organization_id`, `organization_unit_id`, `location_code`, `next_number`, `created_at`, `updated_at`) VALUES
('good_receipt', '20261207', 2, 3, '', 5, '2026-12-07 12:44:12', '2026-12-07 20:11:42'),
('good_receipt', '20261211', 2, 3, '', 4, '2026-12-11 03:39:41', '2026-12-11 04:05:07'),
('good_receipt', '20261213', 2, 3, '', 3, '2026-12-13 00:48:52', '2026-12-13 05:52:38'),
('inventory', '20261130', 0, 0, 'CAB-MAJ', 2, '2026-11-30 00:51:59', '2026-11-30 00:51:59'),
('purchase_invoice', '20261207', 2, 3, '', 2, '2026-12-07 19:40:45', '2026-12-07 19:40:45'),
('purchase_invoice', '20261211', 2, 3, '', 2, '2026-12-11 03:59:06', '2026-12-11 03:59:06'),
('purchase_invoice', '20261213', 2, 3, '', 2, '2026-12-13 11:00:50', '2026-12-13 11:00:50'),
('purchase_order', '20261213', 2, 3, '', 4, '2026-12-13 05:48:02', '2026-12-13 05:48:02'),
('sales', '20261130', 2, 3, '', 6, '2026-11-30 00:50:15', '2026-11-30 19:31:15'),
('sales', '20261201', 2, 3, '', 6, '2026-12-01 09:06:38', '2026-12-01 13:59:59'),
('sales', '20261202', 2, 3, '', 3, '2026-12-02 05:07:37', '2026-12-02 05:10:22'),
('sales', '20261204', 2, 3, '', 8, '2026-12-04 02:23:50', '2026-12-04 08:49:44'),
('sales', '20261205', 2, 3, '', 2, '2026-12-05 09:14:14', '2026-12-05 09:14:14'),
('sales', '20261208', 2, 3, '', 2, '2026-12-08 21:53:12', '2026-12-08 21:53:12'),
('sales', '20261211', 2, 3, '', 3, '2026-12-11 17:56:26', '2026-12-11 19:47:52');

-- --------------------------------------------------------

--
-- Table structure for table `document_number_types`
--

CREATE TABLE `document_number_types` (
  `document_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `prefix` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `document_number_types`
--

INSERT INTO `document_number_types` (`document_type`, `prefix`, `is_active`, `created_at`, `updated_at`) VALUES
('cash_transaction', 'CT', 1, '2026-12-02 13:32:56', '2026-12-02 13:32:56'),
('checkout', 'CO', 1, '2026-12-02 13:32:56', '2026-12-02 13:32:56'),
('customer_payment', 'CP', 1, '2026-12-02 13:32:56', '2026-12-02 13:32:56'),
('distribution', 'DST', 1, '2026-11-30 00:40:10', '2026-11-30 00:40:10'),
('finance', 'FIN', 1, '2026-11-30 00:40:10', '2026-11-30 00:40:10'),
('good_receipt', 'GR', 1, '2026-11-30 00:40:10', '2026-11-30 00:40:10'),
('inventory', 'INV', 1, '2026-11-30 00:40:10', '2026-11-30 00:40:10'),
('inventory_transfer', 'TRF', 1, '2026-12-10 14:10:44', '2026-12-10 14:10:44'),
('procurement', 'PRC', 1, '2026-11-30 00:40:10', '2026-11-30 00:40:10'),
('purchase_invoice', 'PI', 1, '2026-12-07 14:42:08', '2026-12-07 14:42:08'),
('purchase_order', 'PO', 1, '2026-11-30 00:40:10', '2026-11-30 00:40:10'),
('sales', 'POS', 1, '2026-11-30 00:40:10', '2026-11-30 00:40:10'),
('supplier_payment', 'SP', 1, '2026-12-12 22:58:26', '2026-12-12 22:58:26');

-- --------------------------------------------------------

--
-- Table structure for table `drug_interactions`
--

CREATE TABLE `drug_interactions` (
  `id` bigint UNSIGNED NOT NULL,
  `ingredient_a_id` bigint UNSIGNED NOT NULL,
  `ingredient_b_id` bigint UNSIGNED NOT NULL,
  `severity` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'moderate',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `management` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `source` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

-- --------------------------------------------------------

--
-- Table structure for table `expenses`
--

CREATE TABLE `expenses` (
  `id` bigint UNSIGNED NOT NULL,
  `expense_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expense_date` date NOT NULL,
  `category` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `payment_method` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `finance_accounts`
--

CREATE TABLE `finance_accounts` (
  `id` int NOT NULL,
  `parent_id` int DEFAULT NULL,
  `code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `type_id` int UNSIGNED NOT NULL,
  `is_cash` tinyint(1) DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '0',
  `is_transaction` tinyint(1) NOT NULL DEFAULT '1',
  `is_adjustment` tinyint(1) NOT NULL,
  `order` int NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `finance_accounts`
--

INSERT INTO `finance_accounts` (`id`, `parent_id`, `code`, `name`, `type_id`, `is_cash`, `is_active`, `is_transaction`, `is_adjustment`, `order`, `created_at`, `updated_at`) VALUES
(1, NULL, '1000', 'ASET', 1, 0, 1, 0, 0, 0, '2025-09-10 07:21:56', '2025-09-15 01:48:04'),
(2, NULL, '2000', 'KEWAJIBAN / LIABILITY', 2, 0, 1, 0, 0, 1, '2025-09-10 07:21:56', '2025-09-16 23:38:37'),
(3, NULL, '3000', 'EKUITAS', 3, 0, 1, 0, 0, 2, '2025-09-10 07:21:56', '2025-09-15 08:44:20'),
(4, NULL, '4000', 'PENDAPATAN', 4, 0, 1, 0, 0, 3, '2025-09-10 07:21:56', '2025-09-15 06:50:28'),
(5, NULL, '5000', 'BEBAN', 5, 0, 1, 0, 0, 4, '2025-09-10 07:21:56', '2025-09-15 08:44:13'),
(6, 1, '1100', 'ASET LANCAR', 1, 0, 1, 0, 0, 0, '2025-09-10 07:21:56', '2025-09-16 22:36:27'),
(7, 1, '1200', 'ASET TIDAK LANCAR', 1, 0, 1, 0, 0, 1, '2025-09-10 07:21:56', '2025-09-16 22:36:27'),
(8, 2, '2100', 'KEWAJIBAN LANCAR', 2, 0, 1, 0, 0, 0, '2025-09-10 07:21:56', '2025-09-14 22:22:41'),
(9, 2, '2200', 'KEWAJIBAN JANGKA PANJANG', 2, 0, 1, 0, 0, 2, '2025-09-10 07:21:56', '2025-09-14 22:22:41'),
(10, 3, '3100', 'MODAL', 3, 0, 1, 0, 0, 0, '2025-09-10 07:21:56', '2025-09-12 00:44:16'),
(11, 3, '3200', 'LABA DITAHAN / BERJALAN', 3, 0, 1, 0, 0, 0, '2025-09-10 07:21:56', '2025-09-12 00:44:17'),
(12, 4, '4100', 'PENJUALAN', 4, 0, 1, 0, 0, 0, '2025-09-10 07:21:56', '2025-09-14 23:46:10'),
(13, 4, '4200', 'PENDAPATAN LAIN', 4, 0, 1, 0, 0, 1, '2025-09-10 07:21:56', '2025-09-14 23:46:10'),
(14, 5, '5100', 'BEBAN POKOK PENJUALAN', 5, 0, 1, 0, 1, 1, '2025-09-10 07:21:56', '2026-10-10 06:33:32'),
(15, 5, '5200', 'BEBAN OPERASIONAL', 5, 0, 1, 0, 0, 1, '2025-09-10 07:21:56', '2025-09-12 00:44:24'),
(16, 5, '5300', 'BEBAN NON OPERASIONAL', 5, 0, 1, 0, 0, 2, '2025-09-10 07:21:56', '2025-09-12 00:44:25'),
(17, 6, '1110', 'Kas dan Setara Kas', 1, 1, 1, 0, 0, 0, '2025-09-10 07:21:56', '2026-10-10 06:35:26'),
(18, 17, '1113', 'Dompet Digital', 1, 1, 1, 1, 0, 2, '2025-09-10 07:21:56', '2026-10-10 06:39:59'),
(19, 17, '1112', 'Bank', 1, 1, 1, 1, 0, 1, '2025-09-10 07:21:56', '2026-10-10 06:39:59'),
(20, 24, '1142', 'Barang Dalam Proses', 1, 0, 1, 1, 0, 1, '2025-09-10 07:21:56', '2025-09-16 23:11:51'),
(21, 6, '1120', 'Piutang Usaha', 1, 0, 1, 1, 1, 1, '2025-09-10 07:21:56', '2026-10-10 06:35:26'),
(22, 6, '1130', 'Piutang lain-lain', 1, 0, 1, 1, 1, 2, '2025-09-10 07:21:56', '2026-10-10 06:36:09'),
(23, 24, '1141', 'Bahan Baku', 1, 0, 1, 1, 0, 0, '2025-09-10 07:21:56', '2025-09-16 23:11:45'),
(24, 6, '1140', 'Persediaan Barang', 1, 0, 1, 1, 0, 3, '2025-09-10 07:21:56', '2026-10-10 06:35:26'),
(25, 6, '1160', 'Piutang Pendapatan', 1, 0, 1, 1, 1, 5, '2025-09-10 07:21:56', '2026-10-10 06:35:26'),
(26, 6, '1170', 'Cadangan Kerugian Piutang', 1, 0, 1, 1, 1, 6, '2025-09-10 07:21:56', '2026-10-10 06:35:26'),
(27, 6, '1192', 'Pajak Dibayar Dimuka', 1, 0, 1, 1, 0, 7, '2025-09-10 07:21:56', '2026-10-10 06:35:26'),
(28, 28, '1131', 'Pendapatan Yang Akan Diterima', 1, 0, 1, 1, 0, 0, '2025-09-10 07:21:56', '2025-09-11 18:30:18'),
(29, 7, '1210', 'Investasi Jangka Panjang', 1, 0, 1, 1, 0, 1, '2025-09-10 07:21:56', '2025-09-16 22:40:47'),
(30, 7, '1220', 'Harta Tetap', 1, 0, 1, 1, 1, 2, '2025-09-10 07:21:56', '2025-09-16 22:33:07'),
(31, 7, '1240', 'Akumulasi Penyusutan Harta Tetap', 1, 0, 1, 1, 0, 4, '2025-09-10 07:21:56', '2025-09-16 23:30:12'),
(32, 8, '2110', 'Utang Usaha', 2, 0, 1, 1, 0, 0, '2025-09-10 07:21:56', '2025-09-18 17:42:29'),
(33, 8, '2120', 'Utang Lain', 2, 0, 1, 1, 0, 1, '2025-09-10 07:21:56', '2025-09-18 17:42:29'),
(34, 8, '2140', 'Utang Bank Jangka Pendek', 2, 0, 1, 1, 0, 3, '2025-09-10 07:21:56', '2025-09-18 17:42:29'),
(35, 8, '2150', 'Biaya Masih Harus Dibayar / Beban Akrual', 2, 0, 1, 1, 1, 4, '2025-09-10 07:21:56', '2025-09-18 17:42:29'),
(36, 9, '2210', 'Pinjaman Jangka Panjang', 2, 0, 1, 1, 0, 0, '2025-09-10 07:21:56', '2025-09-18 17:43:24'),
(37, 10, '3110', 'Modal Disetor', 3, 0, 1, 1, 0, 0, '2025-09-10 07:21:56', '2025-09-14 22:25:35'),
(38, 11, '3210', 'Laba Tahun Berjalan', 3, 0, 1, 1, 0, 0, '2025-09-10 07:21:56', '2025-09-14 22:25:42'),
(39, 12, '4110', 'Pendapatan Penjualan', 4, 0, 1, 1, 0, 0, '2025-09-10 07:21:56', '2025-09-16 23:42:32'),
(40, 12, '4120', 'Penjualan Jasa', 4, 0, 1, 1, 0, 1, '2025-09-10 07:21:56', '2025-09-16 23:42:45'),
(41, 13, '4210', 'Pendapatan Bunga', 4, 0, 1, 1, 0, 0, '2025-09-10 07:21:56', '2025-09-16 23:43:01'),
(42, 13, '4220', 'Pendapatan Usaha Lain', 4, 0, 1, 1, 0, 1, '2025-09-10 07:21:56', '2025-09-16 23:43:13'),
(43, 14, '5110', 'Beban Pembelian', 5, 0, 1, 1, 0, 99, '2025-09-10 07:21:56', '2025-09-24 01:28:11'),
(44, 44, '5120', 'Diskon Pembelian', 5, 0, 1, 1, 0, 1, '2025-09-10 07:21:56', '2025-09-11 18:08:35'),
(45, 14, '5120', 'Retur Pembelian', 5, 0, 1, 1, 0, 1, '2025-09-10 07:21:56', '2025-09-16 23:49:18'),
(46, 15, '5260', 'Beban Atas Pendapatan Lain', 5, 0, 1, 1, 0, 5, '2025-09-10 07:21:56', '2025-09-16 23:45:10'),
(47, 15, '5250', 'Beban Administrasi & Umum', 5, 0, 1, 1, 0, 4, '2025-09-10 07:21:56', '2025-09-16 23:45:10'),
(48, 15, '5240', 'Beban Iklan & Promosi', 5, 0, 1, 1, 1, 3, '2025-09-10 07:21:56', '2025-09-16 23:45:10'),
(49, 15, '5280', 'Beban Penyusutan', 5, 0, 1, 1, 1, 7, '2025-09-10 07:21:56', '2025-09-16 23:45:15'),
(50, 16, '5330', 'Beban Piutang Tak Tertagih', 5, 0, 1, 1, 1, 2, '2025-09-10 07:21:56', '2025-09-16 23:49:08'),
(51, 16, '5320', 'Beban Bunga', 5, 0, 1, 1, 0, 1, '2025-09-10 07:21:56', '2025-09-16 23:49:03'),
(52, 16, '5310', 'Beban Pajak', 5, 0, 1, 1, 1, 0, '2025-09-10 07:21:56', '2025-09-16 23:48:59'),
(94, 94, 'CC', 'CC', 0, 0, 1, 1, 0, 2, '2025-09-11 08:16:02', '2025-09-11 18:17:36'),
(95, NULL, '6000', 'BEBAN OPERASIONAL', 5, 0, 0, 1, 0, 5, '2025-09-10 07:21:56', '2026-10-14 16:10:58'),
(96, NULL, '7000', 'BEBAN NON OPERASIONAL', 5, 0, 0, 1, 0, 6, '2025-09-10 07:21:56', '2025-09-15 01:30:28'),
(97, NULL, '1-900', 'SALDO AWAL', 5, 0, 0, 1, 0, 7, '2025-09-10 07:21:56', '2025-09-15 18:18:34'),
(98, 17, '1111', 'Kas Tunai', 1, 1, 1, 1, 0, 0, '2025-09-10 07:21:56', '2026-10-10 06:39:59'),
(99, 6, '1150', 'Beban Dibayar Dimuka / Uang Muka', 0, 0, 1, 1, 1, 4, '2025-09-14 22:11:27', '2026-10-10 06:35:26'),
(100, 7, '1230', 'Aset Tidak Lancar Lainnya', 1, 0, 1, 1, 0, 3, '2025-09-14 22:11:27', '2025-09-20 08:46:59'),
(101, 8, '2130', 'Pendapatan Diterima Dimuka', 2, 0, 1, 1, 1, 2, '2025-09-14 22:11:27', '2025-09-18 17:42:29'),
(102, 15, '5220', 'Beban Listrik/Telepon', 5, 0, 1, 1, 1, 1, '2025-09-10 07:21:56', '2025-09-16 23:45:10'),
(103, 15, '5210', 'Beban Gaji', 5, 0, 1, 1, 1, 0, '2025-09-10 07:21:56', '2025-09-16 23:45:10'),
(104, 15, '5230', 'Beban Sewa', 5, 0, 1, 1, 1, 2, '2025-09-10 07:21:56', '2025-09-16 23:45:10'),
(105, 15, '5270', 'Beban Asuransi', 5, 0, 1, 1, 1, 6, '2025-09-10 07:21:56', '2025-09-16 23:45:10'),
(106, 97, '1110100', 'Ekuitas Saldo Awal', 3, 0, 1, 0, 0, 0, '2025-09-10 07:21:56', '2025-09-15 18:23:26'),
(107, 97, '1110200', 'Laba Ditahan', 3, 0, 1, 0, 0, 1, '2025-09-10 07:21:56', '2025-09-15 18:23:32'),
(108, 97, '1110300', 'Laba/Rugi Periode Berjalan', 3, 0, 1, 0, 0, 2, '2025-09-10 07:21:56', '2025-09-15 18:23:35'),
(110, 30, '1221', 'Tanah', 1, 0, 1, 1, 0, 0, '2025-09-16 23:11:04', '2025-09-16 23:37:56'),
(111, 30, '1222', 'Bangunan dan Gedung', 1, 0, 1, 1, 0, 1, '2025-09-16 23:20:43', '2025-09-19 02:11:31'),
(112, 30, '1223', 'Kendaraan', 1, 0, 1, 1, 0, 2, '2025-09-16 23:29:27', '2025-09-16 23:37:56'),
(113, 30, '1224', 'Mesin dan Peralatan', 1, 0, 1, 1, 0, 3, '2025-09-16 23:29:41', '2025-09-19 02:11:45'),
(114, 31, '1241', 'Akumulasi Penyusutan Bangunan', 1, 0, 1, 1, 0, 0, '2025-09-16 23:30:20', '2025-09-16 23:38:04'),
(115, 31, '1242', 'Akumulasi Penyusutan Kendaraan', 1, 0, 1, 1, 0, 1, '2025-09-16 23:30:39', '2025-09-16 23:38:04'),
(116, 31, '1243', 'Akumulasi Penyusutan Peralatan', 1, 0, 1, 1, 0, 2, '2025-09-16 23:37:40', '2025-09-16 23:38:04'),
(117, 8, '2160', 'Utang Pajak', 2, 0, 1, 1, 0, 5, '2025-09-16 23:40:13', '2025-09-20 08:46:43'),
(118, 10, '3120', 'Prive / Pengambilan Pribadi', 3, 0, 1, 1, 0, 0, '2025-09-16 23:41:03', '2025-09-16 23:41:03'),
(119, 11, '3220', 'Saldo Laba Ditahan', 3, 0, 1, 1, 0, 0, '2025-09-16 23:41:58', '2025-09-16 23:41:58'),
(120, 8, '2170', 'Pinjaman jangka pendek', 2, 0, 1, 1, 0, 6, '2025-09-18 17:30:41', '2025-09-18 17:42:29'),
(121, 8, '2180', 'Liabilitas lancar lain-lain', 2, 0, 1, 1, 0, 7, '2025-09-18 17:36:55', '2025-09-18 17:42:29'),
(122, 9, '2220', 'Utang sewa guna usaha', 2, 0, 1, 1, 0, 1, '2025-09-18 17:42:59', '2025-09-18 17:43:24'),
(123, 100, '1231', 'Aset Tak Berwujud', 1, 0, 1, 1, 0, 99, '2025-09-19 02:22:31', '2025-09-20 08:47:19'),
(124, 8, '2190', 'Barang Diterima Belum Ditagihkan (GRNI)', 2, 0, 1, 1, 0, 99, '2025-09-21 11:06:24', '2025-09-21 11:06:24');

-- --------------------------------------------------------

--
-- Table structure for table `finance_account_coa`
--

CREATE TABLE `finance_account_coa` (
  `id` int UNSIGNED NOT NULL,
  `code_id` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `type_id` int UNSIGNED NOT NULL,
  `subtype_id` int UNSIGNED DEFAULT NULL,
  `is_cash` tinyint(1) DEFAULT '0',
  `parent_id` int UNSIGNED DEFAULT NULL,
  `is_full` tinyint(1) DEFAULT '1',
  `detail_flag` tinyint(1) DEFAULT '0',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci,
  `is_general` tinyint(1) NOT NULL DEFAULT '1',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` tinyint NOT NULL DEFAULT '0',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `finance_account_coa`
--

INSERT INTO `finance_account_coa` (`id`, `code_id`, `code`, `name`, `type_id`, `subtype_id`, `is_cash`, `parent_id`, `is_full`, `detail_flag`, `description`, `is_general`, `is_active`, `sort_order`, `created_at`, `updated_at`) VALUES
(1, '10000', '1', 'ASET', 1, 1, 0, NULL, 1, 0, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 10:59:21'),
(2, '11000', '1.1', 'HARTA LANCAR', 1, 1, 0, 1, 1, 0, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 10:59:27'),
(3, '11100', '1.1.1', 'Kas', 1, 1, 0, 2, 1, 0, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 10:59:37'),
(4, '11000', '100', 'Kas Kecil', 1, 1, 0, 3, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 11:02:00'),
(5, '1119', '1.1.1.2', 'Kas Utama Toko A', 1, 1, 0, 3, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(6, '1113', '1.1.1.3', 'Kas Kecil Toko C', 1, 1, 0, 3, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(7, '1112', '200', 'Kas Utama', 1, 1, 0, 3, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 10:59:57'),
(8, '1120', '1.1.2', 'Bank', 1, 1, 0, 2, 1, 0, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(9, '1121', '1.1.2.1', 'Bank', 1, 1, 0, 8, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(10, '1122', '1.1.2.2', 'Bank Lainnya', 1, 1, 0, 8, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(11, '1123', '1.1.2.3', 'Gopay', 1, 1, 0, 179, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(12, '1124', '1.1.2.4', 'Ovo', 1, 1, 0, 179, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(13, '1125', '1.1.2.5', 'ShopeePay', 1, 1, 0, 179, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(14, '1126', '1.1.2.6', 'Dompet Digital Lainnya', 1, 1, 0, 179, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(15, '1130', '1.1.3', 'Piutang Usaha', 1, 1, 0, 2, 1, 0, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(16, '1131', '1.1.3.1', 'Piutang Retail', 1, 1, 0, 15, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(17, '1132', '1.1.3.2', 'Piutang Wholesale', 1, 1, 0, 15, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(18, '1133', '1.1.3.3', 'Piutang Online', 1, 1, 0, 15, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(19, '1134', '1.1.3.4', 'Piutang Lain-lain', 1, 1, 0, 15, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(20, '1140', '1.1.4', 'Persediaan', 1, 1, 0, 2, 1, 0, NULL, 1, 1, 4, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(21, '1141', '1.1.4.1', 'Persediaan Barang Dagang', 1, 1, 0, 20, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(22, '1142', '1.1.4.2', 'Persediaan Bahan Baku', 1, 1, 0, 20, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(23, '1143', '1.1.4.3', 'Persediaan Barang Proses', 1, 1, 0, 20, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(24, '1150', '1.1.5', 'Biaya Dibayar Dimuka', 1, 1, 0, 2, 1, 0, NULL, 1, 1, 5, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(25, '1160', '1.1.6', 'Uang Muka ', 1, 1, 0, 2, 1, 0, NULL, 1, 1, 6, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(26, '1200', '1.2', 'HARTA TETAP', 1, 2, 0, 1, 1, 0, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(27, '1210', '1.2.1', 'Tanah', 1, 2, 0, 26, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(28, '1220', '1.2.2', 'Bangunan', 1, 2, 0, 26, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(29, '1230', '1.2.3', 'Akumulasi Penyusutan Bangunan', 1, 2, 0, 180, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(30, '1240', '1.2.4', 'Kendaraan', 1, 2, 0, 26, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(31, '1250', '1.2.5', 'Akumulasi Penyusutan Kendaraan', 1, 2, 0, 180, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(32, '1260', '1.2.6', 'Peralatan Kantor', 1, 2, 0, 26, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(33, '1270', '1.2.7', 'Akumulasi Penyusutan Peralatan Kantor', 1, 2, 0, 180, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(34, '1280', '1.2.8', 'Peralatan Produksi', 1, 2, 0, 26, 1, 1, NULL, 1, 1, 4, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(35, '1290', '1.2.9', 'Akumulasi Penyusutan Peralatan Produksi', 1, 2, 0, 180, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(36, '1300', '1.3', 'Investasi Jangka Panjang', 1, 3, 0, 1, 1, 0, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(37, '1310', '1.3.1', 'Investasi Saham', 1, 3, 0, 36, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(38, '1320', '1.3.2', 'Investasi Obligasi', 1, 3, 0, 36, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(39, '1330', '1.3.3', 'Deposito Berjangka', 1, 3, 0, 36, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(40, '2000', '2', 'KEWAJIBAN', 2, 4, 0, NULL, 1, 0, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(41, '2110', '2.1.1', 'Utang Usaha', 2, 4, 0, 158, 1, 0, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(42, '2111', '2.1.1', 'Hutang Supplier A', 2, 4, 0, 41, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(43, '2112', '2.1.2', 'Hutang Supplier B', 2, 4, 0, 41, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(44, '2113', '2.1.3', 'Hutang Supplier C', 2, 4, 0, 41, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(45, '2114', '2.1.1.4', 'Hutang Supplier Lainnya', 2, 4, 0, 41, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(46, '2120', '2.1.2', 'Utang Bank Jangka Pendek', 2, 4, 0, 158, 1, 0, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(47, '2290', '2.2.9', 'Kewajiban Jangka Panjang Lainnya', 2, 5, 0, 160, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(48, '2221', '2.2.2.1', 'Utang Bank Jangka Panjang', 2, 4, 0, 160, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(49, '2130', '2.3', 'Hutang Pajak', 2, 4, 0, 158, 1, 0, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(50, '2140', '2.4', 'Hutang Gaji', 2, 4, 0, 158, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(51, '2222', '2.2.2.2', 'Pinjaman Leasing', 2, 4, 0, 160, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(52, '2160', '2.6', 'Pendapatan Diterima Dimuka', 2, 4, 0, 158, 1, 1, NULL, 1, 1, 4, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(53, '2170', '2.7', 'Beban yang Masih Harus Dibayar', 2, 4, 0, 158, 1, 1, NULL, 1, 1, 5, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(54, '2180', '2.8', 'Utang Lain-lain', 2, 4, 0, 158, 1, 1, NULL, 1, 1, 6, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(55, '2223', '2.2.2.3', 'Liabilitas Jangka Panjang', 2, 5, 0, 160, 1, 1, '', 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(56, '2134', '2.10', 'Utang Pajak Penghasilan', 2, 5, 0, 49, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(60, '3000', '3', 'EKUITAS', 3, NULL, 0, NULL, 1, 0, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(61, '3100', '3.1', 'Modal Pemilik', 3, NULL, 0, 60, 1, 0, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(62, '3110', '3.1.1', 'Modal Disetor', 3, 0, 0, 61, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(63, '3120', '3.1.2', 'Tambahan Modal Disetor', 3, 0, 0, 61, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(64, '3130', '3.1.3', 'Modal Disetor Belum Ditempatkan', 3, 0, 0, 61, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(65, '3140', '3.1.4', 'Prive / Penarikan Pemilik', 3, 0, 0, 61, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(66, '3200', '3.2', 'Laba Ditahan', 3, NULL, 0, 60, 1, 0, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(67, '3201', '3.2.1', 'Laba Ditahan Periode Lalu', 3, NULL, 0, 66, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(68, '3202', '3.2.2', 'Laba Ditahan Tahun Berjalan', 3, NULL, 0, 66, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(69, '3203', '3.2.3', 'Penyesuaian Laba Ditahan', 3, NULL, 0, 66, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(70, '3300', '3.3', 'Cadangan', 3, NULL, 0, 60, 1, 0, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(71, '3310', '3.3.1', 'Cadangan Umum', 3, 0, 0, 70, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(72, '3320', '3.3.2', 'Cadangan Khusus', 3, 0, 0, 70, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(73, '3330', '3.3.3', 'Cadangan Legal', 3, 0, 0, 70, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(74, '3400', '3.4', 'Ekuitas Lainnya', 3, NULL, 0, 60, 1, 0, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(75, '3410', '3.4.1', 'Selisih Kurs', 3, 0, 0, 74, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(76, '3420', '3.4.2', 'Revaluasi Aset', 3, 0, 0, 74, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(77, '3430', '3.4.3', 'Surplus / Defisit Lainnya', 3, 0, 0, 74, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(78, '3500', '3.5', 'Ekuitas Non-Kontrol', 3, NULL, 0, 60, 1, 0, NULL, 1, 1, 4, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(79, '3510', '3.5.1', 'Modal Non-Kontrol', 3, 0, 0, 78, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(80, '3520', '3.5.2', 'Laba Ditahan Non-Kontrol', 3, 0, 0, 78, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(81, '4000', '4', 'PENDAPATAN', 4, 6, 0, NULL, 1, 0, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(82, '4110', '4.1', 'Pendapatan Penjualan Produk', 4, 6, 0, 164, 1, 0, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(83, '4111', '4.1.1.1', 'Penjualan Produk Toko A', 4, 6, 0, 82, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(84, '4112', '4.1.1.2', 'Penjualan Produk Toko B', 4, 6, 0, 82, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(85, '4113', '4.1.1.3', 'Penjualan Produk Toko C', 4, 6, 0, 82, 1, 1, NULL, 1, 0, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(86, '4114', '4.1.1.4', 'Penjualan Produk Toko D', 4, 6, 0, 82, 1, 1, NULL, 1, 0, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(87, '4115', '4.1.1.5', 'Penjualan Online - Website', 4, 6, 0, 82, 1, 1, NULL, 1, 1, 4, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(88, '4116', '4.1.1.6', 'Penjualan Online - Marketplace', 4, 6, 0, 82, 1, 1, NULL, 1, 1, 5, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(89, '4117', '4.1.1.7', 'Penjualan Ekspor', 4, 6, 0, 82, 1, 1, NULL, 1, 1, 6, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(90, '4200', '4.2', 'Pendapatan Jasa / Konsultasi', 4, 7, 0, 81, 1, 0, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(91, '4201', '4.2.1', 'Pendapatan Jasa Konsultasi', 4, 7, 0, 90, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(92, '4202', '4.2.2', 'Pendapatan Jasa Lainnya', 4, 7, 0, 90, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(93, '4300', '4.3', 'Pendapatan Non-Operasional', 4, 7, 0, 81, 1, 0, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(94, '4301', '4.3.1', 'Pendapatan Bunga', 4, 7, 0, 93, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(95, '4302', '4.3.2', 'Pendapatan Sewa', 4, 7, 0, 93, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(96, '4303', '4.3.3', 'Pendapatan Royalti', 4, 7, 0, 93, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(97, '4304', '4.3.4', 'Pendapatan Komisi', 4, 7, 0, 93, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(98, '4305', '4.3.5', 'Pendapatan Diskon Pembayaran', 4, 7, 0, 93, 1, 1, NULL, 1, 1, 4, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(99, '4306', '4.3.6', 'Pendapatan Lain-lain', 4, 7, 0, 93, 1, 1, NULL, 1, 1, 5, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(100, '4400', '4.4', 'Pendapatan Contra', 4, NULL, 0, 81, 1, 0, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(101, '4401', '4.4.1', 'Diskon Penjualan (Contra)', 4, NULL, 0, 100, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(102, '4402', '4.4.2', 'Retur Penjualan (Contra)', 4, NULL, 0, 100, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(103, '4403', '4.4.3', 'Potongan Penjualan Lain', 4, NULL, 0, 100, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(104, '9000', '100', 'BEBAN', 5, 8, 0, NULL, 1, 0, NULL, 1, 1, 5, '2025-09-06 05:27:59', '2025-09-10 10:55:14'),
(105, '5100', '5.1', 'Harga Pokok Penjualan Toko Ai', 5, 8, 0, 166, 1, 0, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(106, '5101', '5.1.1', 'Pembelian Barang Dagang Toko A', 5, 8, 0, 105, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(107, '5102', '5.1.2', 'Retur Pembelian Toko A', 5, 8, 0, 105, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(108, '5103', '5.1.3', 'Potongan Pembelian Toko A', 5, 8, 0, 105, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(109, '5104', '5.1.4', 'Biaya Angkut Pembelian Toko A', 5, 8, 0, 105, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(110, '5105', '5.2', 'Harga Pokok Penjualan Toko B', 5, 8, 0, 166, 1, 0, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(111, '5106', '5.2.1', 'Pembelian Barang Dagang Toko B', 5, 8, 0, 110, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(112, '5107', '5.2.2', 'Retur Pembelian Toko B', 5, 8, 0, 110, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(113, '5108', '5.2.3', 'Potongan Pembelian Toko B', 5, 8, 0, 110, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(114, '5109', '5.2.4', 'Biaya Angkut Pembelian Toko B', 5, 8, 0, 110, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(115, '5110', '5.3', 'Harga Pokok Penjualan Online', 5, 8, 0, 166, 1, 0, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(116, '5111', '5.3.1', 'Pembelian Barang Dagang Online', 5, 8, 0, 115, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(117, '5112', '5.3.2', 'Retur Pembelian Online', 5, 8, 0, 115, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(118, '5113', '5.3.3', 'Potongan Pembelian Online', 5, 8, 0, 115, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(119, '5114', '5.3.4', 'Biaya Angkut Pembelian Online', 5, 8, 0, 115, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(120, '5120', '5.4', 'Harga Pokok Penjualan Ekspor', 5, 8, 0, 166, 1, 0, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(121, '5121', '5.4.1', 'Pembelian Barang Dagang Ekspor', 5, 8, 0, 120, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(122, '5122', '5.4.2', 'Retur Pembelian Ekspor', 5, 8, 0, 120, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(123, '5123', '5.4.3', 'Potongan Pembelian Ekspor', 5, 8, 0, 120, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(124, '5124', '5.4.4', 'Biaya Angkut Pembelian Ekspor', 5, 8, 0, 120, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(125, '9100', '6.1', 'Beban Operasional', 5, 8, 0, 104, 1, 0, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 10:56:09'),
(126, '6130', '6.1.3', 'Beban Gaji dan Administrasi', 5, 8, 0, 125, 1, 0, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(127, '6131', '6.1.3.1', 'Gaji Karyawan Tetap', 5, 8, 0, 126, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(128, '6132', '6.1.3.2', 'Upah Harian', 5, 8, 0, 126, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(129, '6140', '6.1.4', 'Beban Sewa & Utilitas', 5, 8, 0, 125, 1, 0, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(130, '6241', '6.2.4.1', 'Sewa Gedung', 5, 8, 0, 129, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(131, '6142', '6.1.4.2', 'Sewa Tanah', 5, 8, 0, 129, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(132, '6143', '6.1.4.3', 'Sewa Kendaraan', 5, 8, 0, 129, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(133, '6121', '6.1.2.1', 'Beban Telepon & Internet', 5, 8, 0, 168, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(134, '6124', '6.1.2.4', 'Beban ATK & Perlengkapan', 5, 8, 0, 168, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(135, '6111', '6.1.1.1', 'Beban Promosi & Marketing', 5, 8, 0, 169, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(136, '6112', '6.1.1.2', 'Beban Transportasi & Perjalanan Dinas', 5, 8, 0, 169, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(137, '6220', '6.2.2', 'Beban Konsultan & Jasa Profesional', 5, 9, 0, 167, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(138, '6230', '6.2.3', 'Beban Asuransi', 5, 9, 0, 167, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(139, '6211', '6.2.1.1', 'Beban Penyusutans', 5, 9, 0, 175, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(140, '6125', '6.1.2.5', 'Beban Administrasi Bank', 5, 9, 0, 168, 1, 1, NULL, 1, 1, 4, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(141, '6240', '6.2.4', 'Beban Pajak & Lain-lain', 5, 9, 0, 167, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(142, '9999', '3', 'Ekuitas Saldo Awal', 3, NULL, 0, 60, 1, 0, NULL, 0, 1, 1, '2025-09-06 05:27:59', '2025-09-09 05:27:07'),
(143, '3211', '3', 'Laba Ditahan', 3, NULL, 0, 60, 1, 0, NULL, 0, 1, 2, '2025-09-06 05:27:59', '2025-09-09 05:27:07'),
(144, '3212', '3', 'Laba/Rugi Periode Berjalan', 3, NULL, 0, 60, 1, 0, NULL, 0, 1, 3, '2025-09-06 05:27:59', '2025-09-09 05:27:07'),
(147, '1151', '1.1.5.1', ' Sewa Dibayar Dimuka', 1, 1, 0, 24, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(149, '1152', '1.1.5.2', 'Asuransi Dibayar Dimuka', 1, 1, 0, 24, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(150, '1161', '1.1.6.1', 'Uang Muka Pembelian', 1, 1, 0, 25, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(151, '1162', '1.1.6.2', 'Uang Muka Proyek', 1, 1, 0, 25, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(152, '1163', '1.1.6.3', 'Uang Muka Lain-lain', 1, 1, 0, 25, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(153, '1400', '1.4', 'Aset Tidak Berwujud (Intangible Assets)', 1, 10, 0, 1, 1, 0, NULL, 1, 1, 4, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(154, '1410', '1.4.1', 'Hak Paten', 1, 10, 0, 153, 1, 1, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(155, '1420', '1.4.2', 'Lisensi / Software', 1, 10, 0, 153, 1, 1, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(156, '1430', '1.4.3', 'Merek Dagang', 1, 10, 0, 153, 1, 1, NULL, 1, 1, 2, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(157, '1434', '1.4.4', 'Goodwill', 1, 10, 0, 153, 1, 1, NULL, 1, 1, 3, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(158, '2100', '2.1', 'Kewajiban Jangka Pendek', 2, 4, 0, 40, 1, 0, NULL, 1, 1, 0, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(160, '2200', '2', 'Kewajiban Jangka Panjang', 2, 4, 0, 40, 1, 0, NULL, 1, 1, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:22'),
(163, '2131', '2.1.3.1', 'Utang PPN', 2, 5, 0, 49, 1, 1, NULL, 1, 1, 0, '2025-09-09 04:40:22', '2025-09-10 09:47:22'),
(164, '4100', '4.1', 'Pendapatan Usaha', 4, 6, 0, 81, 1, 0, NULL, 1, 1, 0, '2025-09-09 05:50:57', '2025-09-10 09:47:23'),
(166, '5000', '5', 'HARGA POKOK PENJUALAN', 4, 0, 0, NULL, 1, 0, NULL, 1, 1, 4, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(167, '6200', '6.2', 'Beban Non Operasional', 5, 8, 0, 104, 1, 0, NULL, 1, 0, 1, '2025-09-06 05:27:59', '2025-09-10 09:47:23'),
(168, '6120', '6.1.2', 'Beban Administrasi Dan Umum', 5, 8, 0, 125, 1, 0, NULL, 1, 1, 1, '2025-09-09 07:05:55', '2025-09-10 09:47:23'),
(169, '6110', '6.1.1', 'Beban Penjualan dan Pemasaran', 5, 8, 0, 125, 1, 0, NULL, 1, 1, 0, '2025-09-09 07:09:53', '2025-09-10 09:47:23'),
(170, '6113', '6.1.1.3', 'Beban Kemasan', 5, 8, 0, 169, 1, 1, NULL, 1, 1, 3, '2025-09-09 07:25:42', '2025-09-10 09:47:23'),
(171, '6114', '6.1.1.4', 'Beban Pengiriman', 5, 8, 0, 169, 1, 1, NULL, 1, 1, 4, '2025-09-09 07:26:25', '2025-09-10 09:47:23'),
(172, '6115', '6.1.1.5', 'Beban Penjualan Lain-lain', 5, 8, 0, 169, 1, 1, NULL, 1, 1, 5, '2025-09-09 07:27:05', '2025-09-10 09:47:23'),
(173, '6122', '6.1.2.2', 'Beban Air', 5, 8, 0, 168, 1, 1, NULL, 1, 1, 1, '2025-09-09 07:39:04', '2025-09-10 09:47:23'),
(174, '6123', '6.1.2.3', 'Beban Listrik', 5, 0, 0, 168, 1, 1, NULL, 1, 1, 2, '2025-09-09 07:40:58', '2025-09-10 09:47:23'),
(175, '6210', '6.2.1', 'Beban Penyusutan & Amortisasi', 5, 8, 0, 125, 1, 1, NULL, 1, 0, 4, '2025-09-09 07:43:10', '2025-09-10 09:47:23'),
(176, '6126', '6.1.2.6', 'Beban Piutang Tak Tertagih', 5, 8, 0, 168, 1, 1, NULL, 1, 1, 5, '2025-09-09 07:45:43', '2025-09-10 09:47:23'),
(177, '6212', '6.2.1.2', 'Amortisasi Aset Tak Berwujud', 5, 9, 0, 175, 1, 1, NULL, 1, 1, 1, '2025-09-09 08:14:38', '2025-09-10 09:47:23'),
(178, '6116', '6.1.1.6', 'Biaya Bahan Baku', 5, 8, 0, 169, 1, 1, NULL, 1, 1, 1, '2025-09-09 08:23:05', '2025-09-10 09:47:23'),
(179, '1170', '1.1.7', 'Dompet Digital', 1, 1, 0, 2, 1, 0, NULL, 1, 1, 1, '2025-09-10 09:10:33', '2025-09-10 09:47:22'),
(180, '11111111111011', '2222', 'Akumulasi Penyusutan Harta Tetap', 1, 2, 0, 1, 1, 0, NULL, 1, 1, 2, '2025-09-10 09:17:46', '2025-09-10 09:47:22');

-- --------------------------------------------------------

--
-- Table structure for table `finance_account_entities`
--

CREATE TABLE `finance_account_entities` (
  `id` int NOT NULL,
  `entity_type_id` int NOT NULL,
  `ref_id` int DEFAULT NULL,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `finance_account_entities`
--

INSERT INTO `finance_account_entities` (`id`, `entity_type_id`, `ref_id`, `code`, `name`, `created_at`, `updated_at`) VALUES
(14, 3, 10, '002', 'Bank Mandiri - 5678901234 (PT Contoh)', '2025-09-11 18:17:02', '2025-09-22 06:41:22'),
(15, 1, NULL, '001', 'Kas Ditangan Entities', '2025-09-11 20:27:15', '2026-10-10 06:24:28'),
(16, 9, NULL, '1181', 'ppppppp', '2025-09-11 20:27:47', '2025-09-11 20:27:47'),
(17, 9, NULL, '3.1.1', 'Madu Hutans', '2025-09-11 20:29:40', '2025-09-11 20:29:40'),
(18, 9, NULL, '3.1.1', 'Madu Hutans', '2025-09-11 20:34:08', '2025-09-11 20:34:08'),
(19, 9, NULL, '3.1.1', 'Madu Hutans', '2025-09-11 20:43:26', '2025-09-11 20:43:26'),
(20, 9, NULL, '3.1.1', 'Madu Hutans', '2025-09-11 20:44:20', '2025-09-11 20:44:20'),
(21, 6, 1, '001', 'SUPLAYER', '2025-09-11 20:44:25', '2025-09-12 04:21:28'),
(22, 10, NULL, '001', 'Madu Hutans', '2025-09-11 20:46:14', '2025-09-11 20:46:14'),
(23, 9, NULL, '3.1.1', 'Madu Hutans', '2025-09-11 20:48:50', '2025-09-11 20:48:50'),
(24, 2, 7, '001', 'DANA - 081223344556 (PT Contoh)', '2025-09-11 20:52:01', '2025-09-22 06:40:44'),
(25, 3, 9, '003', '[Bank] Bank BCA - 1234567890 (PT Contoh)', '2025-09-12 00:54:44', '2025-09-12 06:56:31'),
(26, 2, 6, '002', 'GoPay - 081987654321 (PT Contoh)', '2025-09-12 05:43:31', '2025-09-12 05:43:31'),
(33, 6, 2, '1233', 'SUPLAYER 2', '2025-09-24 02:02:48', '2025-09-24 02:02:48');

-- --------------------------------------------------------

--
-- Table structure for table `finance_account_entity_map`
--

CREATE TABLE `finance_account_entity_map` (
  `id` int NOT NULL,
  `account_id` int NOT NULL,
  `entity_id` int NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `finance_account_entity_map`
--

INSERT INTO `finance_account_entity_map` (`id`, `account_id`, `entity_id`, `created_at`, `updated_at`) VALUES
(31, 18, 24, '2025-09-11 20:52:01', '2025-09-15 00:09:49'),
(32, 19, 25, '2025-09-12 00:54:44', '2026-10-10 06:32:32'),
(33, 123, 21, '2025-09-12 04:14:45', '2026-10-10 06:42:37'),
(34, 19, 14, '2025-09-12 05:43:09', '2026-10-10 06:31:14'),
(35, 18, 26, '2025-09-12 05:43:31', '2026-10-10 01:19:30'),
(38, 98, 15, '2025-09-22 05:44:38', '2026-10-10 06:20:32');

-- --------------------------------------------------------

--
-- Table structure for table `finance_account_mapping`
--

CREATE TABLE `finance_account_mapping` (
  `id` int NOT NULL,
  `account_id` int NOT NULL,
  `counter_account_id` int NOT NULL,
  `flow_type` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `description` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `finance_account_mapping`
--

INSERT INTO `finance_account_mapping` (`id`, `account_id`, `counter_account_id`, `flow_type`, `description`) VALUES
(1, 18, 98, 'IN', 'Dompet Digital diterima ke Kas Tunai'),
(2, 19, 98, 'IN', 'Bank diterima ke Kas Tunai'),
(3, 20, 23, 'OUT', 'Barang Dalam Proses dikurangi, diambil dari Bahan Baku'),
(4, 21, 32, 'IN', 'Piutang Usaha diterima dari Utang Usaha'),
(5, 22, 32, 'IN', 'Piutang Pendapatan Lain diterima dari Utang Usaha'),
(6, 23, 43, 'OUT', 'Bahan Baku digunakan untuk Beban Pembelian'),
(7, 24, 43, 'OUT', 'Persediaan Barang digunakan untuk Beban Pembelian'),
(8, 25, 39, 'IN', 'Piutang Pendapatan diterima dari Pendapatan Penjualan'),
(9, 26, 50, 'OUT', 'Cadangan Kerugian Piutang untuk Beban Piutang Tak Tertagih'),
(10, 27, 52, 'OUT', 'Pajak Dibayar Dimuka digunakan untuk Beban Pajak'),
(11, 28, 39, 'IN', 'Pendapatan Yang Akan Diterima diterima sebagai Pendapatan Penjualan'),
(12, 29, 98, 'OUT', 'Investasi Jangka Panjang dibeli menggunakan Kas Tunai'),
(13, 30, 98, 'OUT', 'Harta Tetap dibeli menggunakan Kas Tunai'),
(14, 31, 49, 'OUT', 'Akumulasi Penyusutan Harta Tetap untuk Beban Penyusutan'),
(15, 32, 98, 'OUT', 'Pembayaran Utang Usaha menggunakan Kas Tunai'),
(16, 33, 98, 'OUT', 'Pembayaran Utang Lain menggunakan Kas Tunai'),
(17, 34, 98, 'OUT', 'Pembayaran Utang Bank Jangka Pendek menggunakan Kas Tunai'),
(18, 35, 95, 'OUT', 'Beban Akrual dicatat sebagai Beban Operasional'),
(19, 36, 98, 'IN', 'Penerimaan Pinjaman Jangka Panjang masuk Kas Tunai'),
(20, 37, 98, 'IN', 'Setoran Modal masuk Kas Tunai'),
(21, 38, 119, 'OUT', 'Laba Tahun Berjalan dialihkan ke Saldo Laba Ditahan'),
(22, 39, 98, 'IN', 'Pendapatan Penjualan diterima melalui Kas Tunai'),
(23, 40, 98, 'IN', 'Penjualan Jasa diterima melalui Kas Tunai'),
(24, 41, 98, 'IN', 'Pendapatan Bunga masuk Kas Tunai'),
(25, 42, 98, 'IN', 'Pendapatan Usaha Lain masuk Kas Tunai'),
(26, 43, 98, 'OUT', 'Pembelian Barang dibayar melalui Kas Tunai'),
(27, 44, 98, 'IN', 'Diskon Pembelian dikembalikan ke Kas Tunai'),
(28, 45, 98, 'IN', 'Retur Pembelian dikembalikan ke Kas Tunai'),
(29, 46, 41, 'OUT', 'Beban atas Pendapatan Lain dikurangi dari Pendapatan Bunga'),
(30, 47, 98, 'OUT', 'Beban Administrasi & Umum dibayarkan melalui Kas Tunai'),
(31, 48, 98, 'OUT', 'Beban Iklan & Promosi dibayarkan melalui Kas Tunai'),
(32, 49, 31, 'OUT', 'Beban Penyusutan dicatat ke Akumulasi Penyusutan Harta Tetap'),
(33, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(34, 51, 34, 'OUT', 'Beban Bunga dibayarkan ke Utang Bank Jangka Pendek'),
(35, 52, 117, 'OUT', 'Beban Pajak dibayarkan ke Utang Pajak'),
(36, 18, 98, 'OUT', 'Transfer dari Dompet Digital ke Kas Tunai'),
(37, 19, 98, 'OUT', 'Transfer dari Bank ke Kas Tunai'),
(38, 20, 24, 'OUT', 'Barang Dalam Proses menjadi Persediaan Barang'),
(39, 21, 98, 'IN', 'Penerimaan Piutang Usaha masuk Kas Tunai'),
(40, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain masuk Kas Tunai'),
(41, 23, 98, 'OUT', 'Pembelian Bahan Baku dibayarkan melalui Kas Tunai'),
(42, 24, 98, 'OUT', 'Pembelian Persediaan Barang dibayarkan melalui Kas Tunai'),
(43, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan masuk Kas Tunai'),
(44, 26, 98, 'OUT', 'Pemulihan Cadangan Kerugian Piutang melalui Kas Tunai'),
(45, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka melalui Kas Tunai'),
(46, 28, 98, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima masuk Kas Tunai'),
(47, 29, 98, 'OUT', 'Investasi Jangka Panjang dibeli dengan Kas Tunai'),
(48, 30, 98, 'OUT', 'Pembelian Harta Tetap dibayarkan melalui Kas Tunai'),
(49, 31, 49, 'IN', 'Akumulasi Penyusutan Harta Tetap lawan Beban Penyusutan'),
(50, 32, 98, 'OUT', 'Pembayaran Utang Usaha melalui Kas Tunai'),
(51, 33, 98, 'OUT', 'Pembayaran Utang Lain melalui Kas Tunai'),
(52, 34, 98, 'OUT', 'Pembayaran Utang Bank Jangka Pendek melalui Kas Tunai'),
(53, 35, 98, 'OUT', 'Pelunasan Beban Akrual melalui Kas Tunai'),
(54, 36, 98, 'OUT', 'Pembayaran Pinjaman Jangka Panjang melalui Kas Tunai'),
(55, 37, 98, 'IN', 'Setoran Modal masuk Kas Tunai'),
(56, 38, 98, 'IN', 'Laba Tahun Berjalan masuk Kas Tunai'),
(57, 39, 98, 'IN', 'Pendapatan Penjualan masuk Kas Tunai'),
(58, 40, 98, 'IN', 'Pendapatan Penjualan Jasa masuk Kas Tunai'),
(59, 41, 98, 'IN', 'Pendapatan Bunga masuk Kas Tunai'),
(60, 42, 98, 'IN', 'Pendapatan Usaha Lain masuk Kas Tunai'),
(61, 43, 98, 'OUT', 'Pembayaran Beban Pembelian melalui Kas Tunai'),
(62, 44, 98, 'OUT', 'Diskon Pembelian dibayarkan melalui Kas Tunai'),
(63, 45, 98, 'OUT', 'Retur Pembelian dibayarkan melalui Kas Tunai'),
(64, 46, 98, 'OUT', 'Beban atas Pendapatan Lain dibayarkan melalui Kas Tunai'),
(65, 47, 98, 'OUT', 'Beban Administrasi & Umum dibayarkan melalui Kas Tunai'),
(66, 48, 98, 'OUT', 'Beban Iklan & Promosi dibayarkan melalui Kas Tunai'),
(67, 49, 98, 'OUT', 'Beban Penyusutan dibayarkan melalui Kas Tunai'),
(68, 50, 98, 'OUT', 'Beban Piutang Tak Tertagih dibayarkan melalui Kas Tunai'),
(69, 51, 98, 'OUT', 'Beban Bunga dibayarkan melalui Kas Tunai'),
(70, 52, 98, 'OUT', 'Beban Pajak dibayarkan melalui Kas Tunai'),
(71, 39, 98, 'IN', 'Pendapatan Penjualan diterima melalui Kas Tunai'),
(72, 40, 98, 'IN', 'Pendapatan Penjualan Jasa diterima melalui Kas Tunai'),
(73, 41, 98, 'IN', 'Pendapatan Bunga diterima melalui Kas Tunai'),
(74, 42, 98, 'IN', 'Pendapatan Usaha Lain diterima melalui Kas Tunai'),
(75, 18, 98, 'OUT', 'Transfer Dompet Digital ke Kas Tunai'),
(76, 19, 98, 'OUT', 'Transfer Bank ke Kas Tunai'),
(77, 21, 98, 'IN', 'Penerimaan Piutang Usaha melalui Kas Tunai'),
(78, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain melalui Kas Tunai'),
(79, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan melalui Kas Tunai'),
(80, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka melalui Kas Tunai'),
(81, 20, 98, 'OUT', 'Pembelian Barang Dalam Proses dibayar melalui Kas Tunai'),
(82, 23, 98, 'OUT', 'Pembelian Bahan Baku dibayar melalui Kas Tunai'),
(83, 24, 98, 'OUT', 'Pembelian Persediaan Barang dibayar melalui Kas Tunai'),
(84, 26, 50, 'OUT', 'Cadangan Kerugian Piutang lawan Beban Piutang Tak Tertagih'),
(85, 43, 98, 'OUT', 'Pembayaran Beban Pembelian melalui Kas Tunai'),
(86, 44, 98, 'OUT', 'Pembayaran Diskon Pembelian melalui Kas Tunai'),
(87, 45, 98, 'IN', 'Penerimaan Retur Pembelian melalui Kas Tunai'),
(88, 46, 41, 'OUT', 'Beban atas Pendapatan Lain lawan Pendapatan Bunga'),
(89, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum melalui Kas Tunai'),
(90, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi melalui Kas Tunai'),
(91, 49, 31, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Harta Tetap'),
(92, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(93, 51, 34, 'OUT', 'Beban Bunga lawan Utang Bank Jangka Pendek'),
(94, 52, 117, 'OUT', 'Beban Pajak lawan Utang Pajak'),
(95, 110, 98, 'OUT', 'Pembelian Tanah dibayar melalui Kas Tunai'),
(96, 111, 98, 'OUT', 'Pembelian Bangunan dibayar melalui Kas Tunai'),
(97, 112, 98, 'OUT', 'Pembelian Kendaraan dibayar melalui Kas Tunai'),
(98, 113, 98, 'OUT', 'Pembelian Peralatan dibayar melalui Kas Tunai'),
(99, 114, 49, 'IN', 'Akumulasi Penyusutan Bangunan lawan Beban Penyusutan'),
(100, 115, 49, 'IN', 'Akumulasi Penyusutan Kendaraan lawan Beban Penyusutan'),
(101, 116, 49, 'IN', 'Akumulasi Penyusutan Peralatan lawan Beban Penyusutan'),
(102, 117, 52, 'IN', 'Utang Pajak lawan Beban Pajak'),
(103, 21, 98, 'IN', 'Penerimaan Piutang Usaha melalui Kas Tunai'),
(104, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain melalui Kas Tunai'),
(105, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan melalui Kas Tunai'),
(106, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka melalui Kas Tunai'),
(107, 28, 98, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima melalui Kas Tunai'),
(108, 29, 98, 'OUT', 'Pembelian Investasi Jangka Panjang dibayar melalui Kas Tunai'),
(109, 30, 98, 'OUT', 'Pembelian Harta Tetap dibayar melalui Kas Tunai'),
(110, 31, 49, 'IN', 'Akumulasi Penyusutan Harta Tetap lawan Beban Penyusutan'),
(111, 32, 98, 'IN', 'Pelunasan Utang Usaha melalui Kas Tunai'),
(112, 33, 98, 'IN', 'Pelunasan Utang Lain melalui Kas Tunai'),
(113, 34, 98, 'IN', 'Pelunasan Utang Bank Jangka Pendek melalui Kas Tunai'),
(114, 35, 98, 'IN', 'Pembayaran Beban Akrual melalui Kas Tunai'),
(115, 36, 98, 'IN', 'Pelunasan Pinjaman Jangka Panjang melalui Kas Tunai'),
(116, 37, 98, 'IN', 'Setoran Modal melalui Kas Tunai'),
(117, 38, 98, 'IN', 'Penerimaan Laba Tahun Berjalan melalui Kas Tunai'),
(118, 39, 98, 'IN', 'Pendapatan Penjualan diterima melalui Kas Tunai'),
(119, 40, 98, 'IN', 'Pendapatan Penjualan Jasa diterima melalui Kas Tunai'),
(120, 41, 98, 'IN', 'Pendapatan Bunga diterima melalui Kas Tunai'),
(121, 42, 98, 'IN', 'Pendapatan Usaha Lain diterima melalui Kas Tunai'),
(122, 43, 32, 'OUT', 'Beban Pembelian dibayar melalui Utang Usaha'),
(123, 44, 32, 'IN', 'Diskon Pembelian lawan Utang Usaha'),
(124, 45, 32, 'IN', 'Retur Pembelian lawan Utang Usaha'),
(125, 46, 41, 'OUT', 'Beban Atas Pendapatan Lain lawan Pendapatan Bunga'),
(126, 47, 98, 'OUT', 'Beban Administrasi & Umum dibayar melalui Kas Tunai'),
(127, 48, 98, 'OUT', 'Beban Iklan & Promosi dibayar melalui Kas Tunai'),
(128, 49, 31, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Harta Tetap'),
(129, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(130, 51, 34, 'OUT', 'Beban Bunga lawan Utang Bank Jangka Pendek'),
(131, 52, 117, 'OUT', 'Beban Pajak lawan Utang Pajak'),
(132, 18, 98, 'OUT', 'Transfer Dompet Digital ke Kas Tunai'),
(133, 19, 98, 'OUT', 'Transfer Bank ke Kas Tunai'),
(134, 20, 24, 'OUT', 'Barang Dalam Proses dipindahkan ke Persediaan Barang'),
(135, 21, 98, 'IN', 'Penerimaan Piutang Usaha melalui Kas Tunai'),
(136, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain melalui Kas Tunai'),
(137, 23, 24, 'OUT', 'Bahan Baku digunakan untuk Persediaan Barang'),
(138, 24, 43, 'OUT', 'Persediaan Barang dikurangi untuk Beban Pembelian'),
(139, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan melalui Kas Tunai'),
(140, 26, 50, 'IN', 'Cadangan Kerugian Piutang lawan Beban Piutang Tak Tertagih'),
(141, 27, 98, 'OUT', 'Pajak Dibayar Dimuka dibayar melalui Kas Tunai'),
(142, 28, 98, 'IN', 'Pendapatan Yang Akan Diterima diterima melalui Kas Tunai'),
(143, 29, 98, 'OUT', 'Investasi Jangka Panjang dibeli menggunakan Kas Tunai'),
(144, 30, 98, 'OUT', 'Pembelian Harta Tetap dibayar melalui Kas Tunai'),
(145, 31, 49, 'IN', 'Akumulasi Penyusutan Harta Tetap lawan Beban Penyusutan'),
(146, 32, 98, 'OUT', 'Pelunasan Utang Usaha melalui Kas Tunai'),
(147, 33, 98, 'OUT', 'Pelunasan Utang Lain melalui Kas Tunai'),
(148, 34, 98, 'OUT', 'Pelunasan Utang Bank Jangka Pendek melalui Kas Tunai'),
(149, 35, 98, 'OUT', 'Pembayaran Beban Akrual melalui Kas Tunai'),
(150, 36, 98, 'OUT', 'Pelunasan Pinjaman Jangka Panjang melalui Kas Tunai'),
(151, 37, 98, 'IN', 'Setoran Modal melalui Kas Tunai'),
(152, 38, 98, 'IN', 'Laba Tahun Berjalan dicairkan ke Kas Tunai'),
(153, 39, 98, 'IN', 'Pendapatan Penjualan diterima melalui Kas Tunai'),
(154, 40, 98, 'IN', 'Pendapatan Jasa diterima melalui Kas Tunai'),
(155, 41, 98, 'IN', 'Pendapatan Bunga diterima melalui Kas Tunai'),
(156, 42, 98, 'IN', 'Pendapatan Usaha Lain diterima melalui Kas Tunai'),
(157, 43, 32, 'OUT', 'Beban Pembelian dibayar melalui Utang Usaha'),
(158, 44, 32, 'IN', 'Diskon Pembelian lawan Utang Usaha'),
(159, 45, 32, 'IN', 'Retur Pembelian lawan Utang Usaha'),
(160, 46, 41, 'OUT', 'Beban Atas Pendapatan Lain lawan Pendapatan Bunga'),
(161, 46, 42, 'OUT', 'Beban Atas Pendapatan Lain lawan Pendapatan Usaha Lain'),
(162, 47, 98, 'OUT', 'Beban Administrasi & Umum dibayarkan melalui Kas Tunai'),
(163, 48, 98, 'OUT', 'Beban Iklan & Promosi dibayarkan melalui Kas Tunai'),
(164, 49, 31, 'OUT', 'Beban Penyusutan dicatat lawan Akumulasi Penyusutan Harta Tetap'),
(165, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih dicatat lawan Cadangan Kerugian Piutang'),
(166, 51, 34, 'OUT', 'Beban Bunga dibayarkan melalui Utang Bank Jangka Pendek'),
(167, 52, 117, 'OUT', 'Beban Pajak dicatat lawan Utang Pajak'),
(168, 94, 98, 'IN', 'Transaksi CC masuk ke Kas Tunai'),
(169, 98, 94, 'OUT', 'Kas Tunai dipindahkan ke CC'),
(170, 102, 98, 'OUT', 'Beban Listrik/Telepon dibayarkan melalui Kas Tunai'),
(171, 103, 98, 'OUT', 'Beban Gaji dibayarkan melalui Kas Tunai'),
(172, 104, 98, 'OUT', 'Beban Sewa dibayarkan melalui Kas Tunai'),
(173, 105, 98, 'OUT', 'Beban Asuransi dibayarkan melalui Kas Tunai'),
(174, 110, 98, 'OUT', 'Pembelian Tanah dibayar melalui Kas Tunai'),
(175, 111, 98, 'OUT', 'Pembelian Bangunan dibayar melalui Kas Tunai'),
(176, 112, 98, 'OUT', 'Pembelian Kendaraan dibayar melalui Kas Tunai'),
(177, 113, 98, 'OUT', 'Pembelian Peralatan dibayar melalui Kas Tunai'),
(178, 114, 49, 'IN', 'Akumulasi Penyusutan Bangunan lawan Beban Penyusutan'),
(179, 115, 49, 'IN', 'Akumulasi Penyusutan Kendaraan lawan Beban Penyusutan'),
(180, 116, 49, 'IN', 'Akumulasi Penyusutan Peralatan lawan Beban Penyusutan'),
(181, 18, 98, 'IN', 'Setoran Dompet Digital masuk ke Kas Tunai'),
(182, 19, 98, 'IN', 'Transfer Bank masuk ke Kas Tunai'),
(183, 20, 98, 'OUT', 'Pembelian Barang Dalam Proses dibayar melalui Kas Tunai'),
(184, 21, 98, 'IN', 'Penerimaan Piutang Usaha masuk ke Kas Tunai'),
(185, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain masuk ke Kas Tunai'),
(186, 23, 98, 'OUT', 'Pembelian Bahan Baku dibayar melalui Kas Tunai'),
(187, 24, 98, 'OUT', 'Pembelian Persediaan Barang dibayar melalui Kas Tunai'),
(188, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan masuk ke Kas Tunai'),
(189, 26, 50, 'IN', 'Cadangan Kerugian Piutang lawan Beban Piutang Tak Tertagih'),
(190, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka melalui Kas Tunai'),
(191, 28, 98, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima masuk ke Kas Tunai'),
(192, 29, 98, 'OUT', 'Pembelian Investasi Jangka Panjang dibayar melalui Kas Tunai'),
(193, 30, 98, 'OUT', 'Pembelian Harta Tetap dibayar melalui Kas Tunai'),
(194, 31, 49, 'IN', 'Akumulasi Penyusutan Harta Tetap lawan Beban Penyusutan'),
(195, 32, 98, 'OUT', 'Pembayaran Utang Usaha melalui Kas Tunai'),
(196, 33, 98, 'OUT', 'Pembayaran Utang Lain melalui Kas Tunai'),
(197, 34, 98, 'OUT', 'Pembayaran Utang Bank Jangka Pendek melalui Kas Tunai'),
(198, 35, 98, 'OUT', 'Pembayaran Biaya Masih Harus Dibayar melalui Kas Tunai'),
(199, 36, 98, 'IN', 'Penerimaan Pinjaman Jangka Panjang masuk ke Kas Tunai'),
(200, 37, 98, 'IN', 'Setoran Modal Disetor masuk ke Kas Tunai'),
(201, 38, 98, 'IN', 'Penerimaan Laba Tahun Berjalan masuk ke Kas Tunai'),
(202, 39, 98, 'IN', 'Penerimaan Pendapatan Penjualan masuk ke Kas Tunai'),
(203, 40, 98, 'IN', 'Penerimaan Penjualan Jasa masuk ke Kas Tunai'),
(204, 41, 98, 'IN', 'Penerimaan Pendapatan Bunga masuk ke Kas Tunai'),
(205, 42, 98, 'IN', 'Penerimaan Pendapatan Usaha Lain masuk ke Kas Tunai'),
(206, 43, 98, 'OUT', 'Pembayaran Beban Pembelian melalui Kas Tunai'),
(207, 44, 98, 'IN', 'Diskon Pembelian masuk ke Kas Tunai'),
(208, 45, 98, 'IN', 'Retur Pembelian masuk ke Kas Tunai'),
(209, 46, 41, 'OUT', 'Beban atas Pendapatan Lain lawan Pendapatan Bunga'),
(210, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum melalui Kas Tunai'),
(211, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi melalui Kas Tunai'),
(212, 49, 31, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Harta Tetap'),
(213, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(214, 51, 34, 'OUT', 'Beban Bunga lawan Utang Bank Jangka Pendek'),
(215, 52, 117, 'OUT', 'Beban Pajak lawan Utang Pajak'),
(216, 94, 98, 'OUT', 'CC keluar dari Kas Tunai'),
(217, 98, 18, 'OUT', 'Transfer Kas Tunai ke Dompet Digital'),
(218, 98, 19, 'OUT', 'Transfer Kas Tunai ke Bank'),
(219, 110, 98, 'OUT', 'Pembelian Tanah dibayar melalui Kas Tunai'),
(220, 111, 98, 'OUT', 'Pembelian Bangunan dibayar melalui Kas Tunai'),
(221, 112, 98, 'OUT', 'Pembelian Kendaraan dibayar melalui Kas Tunai'),
(222, 113, 98, 'OUT', 'Pembelian Peralatan dibayar melalui Kas Tunai'),
(223, 114, 49, 'IN', 'Akumulasi Penyusutan Bangunan bertambah akibat Beban Penyusutan'),
(224, 115, 49, 'IN', 'Akumulasi Penyusutan Kendaraan bertambah akibat Beban Penyusutan'),
(225, 116, 49, 'IN', 'Akumulasi Penyusutan Peralatan bertambah akibat Beban Penyusutan'),
(226, 117, 98, 'OUT', 'Pembayaran Utang Pajak melalui Kas Tunai'),
(227, 118, 98, 'OUT', 'Pengambilan Pribadi melalui Kas Tunai'),
(228, 119, 98, 'IN', 'Penempatan laba ditahan ke Kas Tunai'),
(229, 18, 98, 'IN', 'Transfer Dompet Digital kembali ke Kas Tunai'),
(230, 19, 98, 'IN', 'Transfer Bank kembali ke Kas Tunai'),
(231, 20, 98, 'OUT', 'Pembelian Barang Dalam Proses melalui Kas Tunai'),
(232, 21, 98, 'IN', 'Penerimaan Piutang Usaha masuk ke Kas Tunai'),
(233, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain masuk ke Kas Tunai'),
(234, 23, 98, 'OUT', 'Pembelian Bahan Baku melalui Kas Tunai'),
(235, 24, 98, 'OUT', 'Pembelian Persediaan Barang melalui Kas Tunai'),
(236, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan masuk ke Kas Tunai'),
(237, 26, 50, 'IN', 'Cadangan Kerugian Piutang meningkat akibat Beban Piutang Tak Tertagih'),
(238, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka melalui Kas Tunai'),
(239, 28, 98, 'IN', 'Pendapatan yang akan diterima masuk ke Kas Tunai'),
(240, 29, 98, 'OUT', 'Pembelian Investasi Jangka Panjang melalui Kas Tunai'),
(241, 30, 98, 'OUT', 'Pembelian Harta Tetap melalui Kas Tunai'),
(242, 31, 49, 'IN', 'Akumulasi Penyusutan Harta Tetap bertambah akibat Beban Penyusutan'),
(243, 32, 98, 'OUT', 'Pembayaran Utang Usaha melalui Kas Tunai'),
(244, 33, 98, 'OUT', 'Pembayaran Utang Lain melalui Kas Tunai'),
(245, 34, 98, 'OUT', 'Pembayaran Utang Bank Jangka Pendek melalui Kas Tunai'),
(246, 35, 98, 'OUT', 'Pembayaran Beban Akrual melalui Kas Tunai'),
(247, 36, 98, 'OUT', 'Pembayaran Pinjaman Jangka Panjang melalui Kas Tunai'),
(248, 37, 98, 'IN', 'Setoran Modal masuk ke Kas Tunai'),
(249, 38, 98, 'IN', 'Laba Tahun Berjalan masuk ke Kas Tunai'),
(250, 39, 98, 'IN', 'Pendapatan Penjualan diterima melalui Kas Tunai'),
(251, 40, 98, 'IN', 'Pendapatan Jasa diterima melalui Kas Tunai'),
(252, 41, 98, 'IN', 'Pendapatan Bunga diterima melalui Kas Tunai'),
(253, 42, 98, 'IN', 'Pendapatan Usaha Lain diterima melalui Kas Tunai'),
(254, 43, 98, 'OUT', 'Pembayaran Beban Pembelian melalui Kas Tunai'),
(255, 44, 98, 'OUT', 'Diskon Pembelian dikurangkan dari Kas Tunai'),
(256, 45, 98, 'IN', 'Retur Pembelian masuk ke Kas Tunai'),
(257, 46, 98, 'OUT', 'Pembayaran Beban Atas Pendapatan Lain melalui Kas Tunai'),
(258, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum melalui Kas Tunai'),
(259, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi melalui Kas Tunai'),
(260, 49, 31, 'OUT', 'Beban Penyusutan dialokasikan ke Akumulasi Penyusutan Harta Tetap'),
(261, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih dialokasikan ke Cadangan Kerugian Piutang'),
(262, 51, 34, 'OUT', 'Beban Bunga dibayarkan ke Utang Bank Jangka Pendek'),
(263, 52, 117, 'OUT', 'Beban Pajak dibayarkan ke Utang Pajak'),
(264, 18, 98, 'OUT', 'Pengeluaran Dompet Digital melalui Kas Tunai'),
(265, 19, 98, 'OUT', 'Pengeluaran Bank melalui Kas Tunai'),
(266, 20, 98, 'OUT', 'Pembelian Barang Dalam Proses melalui Kas Tunai'),
(267, 21, 98, 'IN', 'Penerimaan Piutang Usaha ke Kas Tunai'),
(268, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain ke Kas Tunai'),
(269, 23, 98, 'OUT', 'Pembelian Bahan Baku melalui Kas Tunai'),
(270, 24, 98, 'OUT', 'Pembelian Persediaan Barang melalui Kas Tunai'),
(271, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan ke Kas Tunai'),
(272, 26, 50, 'IN', 'Penghapusan Piutang Tak Tertagih dari Cadangan Kerugian Piutang'),
(273, 27, 98, 'OUT', 'Pembayaran Pajak Dimuka melalui Kas Tunai'),
(274, 28, 98, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima ke Kas Tunai'),
(275, 29, 98, 'OUT', 'Pembelian Investasi Jangka Panjang melalui Kas Tunai'),
(276, 30, 19, 'OUT', 'Pembelian Harta Tetap melalui Bank'),
(277, 31, 49, 'IN', 'Akumulasi Penyusutan Harta Tetap bertambah akibat Beban Penyusutan'),
(278, 32, 19, 'OUT', 'Pembayaran Utang Usaha melalui Bank'),
(279, 33, 19, 'OUT', 'Pembayaran Utang Lain melalui Bank'),
(280, 34, 19, 'OUT', 'Pembayaran Utang Bank Jangka Pendek melalui Bank'),
(281, 35, 98, 'OUT', 'Pembayaran Biaya Masih Harus Dibayar melalui Kas Tunai'),
(282, 36, 19, 'OUT', 'Pembayaran Pinjaman Jangka Panjang melalui Bank'),
(283, 37, 19, 'IN', 'Setoran Modal diterima ke Bank'),
(284, 38, 119, 'IN', 'Laba Tahun Berjalan dipindahkan ke Saldo Laba Ditahan'),
(285, 39, 98, 'IN', 'Pendapatan Penjualan diterima ke Kas Tunai'),
(286, 40, 98, 'IN', 'Pendapatan Jasa diterima ke Kas Tunai'),
(287, 41, 98, 'IN', 'Pendapatan Bunga diterima ke Kas Tunai'),
(288, 42, 98, 'IN', 'Pendapatan Usaha Lain diterima ke Kas Tunai'),
(289, 43, 98, 'OUT', 'Beban Pembelian dibayarkan melalui Kas Tunai'),
(290, 44, 98, 'IN', 'Diskon Pembelian diterima kembali ke Kas Tunai'),
(291, 45, 98, 'IN', 'Retur Pembelian diterima kembali ke Kas Tunai'),
(292, 46, 98, 'OUT', 'Beban atas Pendapatan Lain dibayarkan melalui Kas Tunai'),
(293, 47, 98, 'OUT', 'Beban Administrasi & Umum dibayarkan melalui Kas Tunai'),
(294, 48, 98, 'OUT', 'Beban Iklan & Promosi dibayarkan melalui Kas Tunai'),
(295, 49, 31, 'OUT', 'Beban Penyusutan dicatat ke Akumulasi Penyusutan Harta Tetap'),
(296, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih dialokasikan ke Cadangan Kerugian Piutang'),
(297, 51, 34, 'OUT', 'Beban Bunga dibayarkan ke Utang Bank Jangka Pendek'),
(298, 52, 117, 'OUT', 'Beban Pajak dibayarkan ke Utang Pajak'),
(299, 98, 102, 'OUT', 'Pembayaran Beban Listrik/Telepon dari Kas Tunai'),
(300, 98, 103, 'OUT', 'Pembayaran Beban Gaji dari Kas Tunai'),
(301, 98, 104, 'OUT', 'Pembayaran Beban Sewa dari Kas Tunai'),
(302, 98, 105, 'OUT', 'Pembayaran Beban Asuransi dari Kas Tunai'),
(303, 98, 118, 'OUT', 'Pengambilan Pribadi (Prive) melalui Kas Tunai'),
(304, 18, 39, 'IN', 'Pendapatan Penjualan diterima ke Dompet Digital'),
(305, 19, 39, 'IN', 'Pendapatan Penjualan diterima ke Bank'),
(306, 21, 39, 'IN', 'Pelunasan Piutang Usaha terhadap Pendapatan Penjualan'),
(307, 22, 42, 'IN', 'Pelunasan Piutang Pendapatan Lain terhadap Pendapatan Usaha Lain'),
(308, 24, 43, 'OUT', 'Persediaan Barang digunakan untuk Beban Pembelian'),
(309, 23, 43, 'OUT', 'Bahan Baku digunakan untuk Beban Pembelian'),
(310, 20, 43, 'OUT', 'Barang Dalam Proses digunakan untuk Beban Pembelian'),
(311, 25, 39, 'IN', 'Pelunasan Piutang Pendapatan terhadap Pendapatan Penjualan'),
(312, 26, 50, 'IN', 'Cadangan Kerugian Piutang digunakan untuk menutup Beban Piutang Tak Tertagih'),
(313, 27, 52, 'OUT', 'Pajak Dibayar Dimuka dialokasikan ke Beban Pajak'),
(314, 28, 39, 'IN', 'Pendapatan Yang Akan Diterima direalisasikan ke Pendapatan Penjualan'),
(315, 29, 98, 'OUT', 'Penjualan Investasi Jangka Panjang diterima ke Kas Tunai'),
(316, 30, 98, 'OUT', 'Pembelian Harta Tetap dibayarkan melalui Kas Tunai'),
(317, 31, 49, 'IN', 'Akumulasi Penyusutan Harta Tetap terkait Beban Penyusutan'),
(318, 32, 98, 'OUT', 'Pelunasan Utang Usaha melalui Kas Tunai'),
(319, 33, 98, 'OUT', 'Pelunasan Utang Lain melalui Kas Tunai'),
(320, 34, 98, 'OUT', 'Pelunasan Utang Bank Jangka Pendek melalui Kas Tunai'),
(321, 35, 98, 'OUT', 'Pembayaran Beban Akrual melalui Kas Tunai'),
(322, 36, 98, 'OUT', 'Penerimaan Pinjaman Jangka Panjang masuk ke Kas Tunai'),
(323, 37, 98, 'IN', 'Setoran Modal masuk ke Kas Tunai'),
(324, 38, 98, 'IN', 'Laba Tahun Berjalan ditransfer ke Kas Tunai'),
(325, 39, 98, 'IN', 'Pendapatan Penjualan diterima ke Kas Tunai'),
(326, 40, 98, 'IN', 'Pendapatan Jasa diterima ke Kas Tunai'),
(327, 41, 98, 'IN', 'Pendapatan Bunga diterima ke Kas Tunai'),
(328, 42, 98, 'IN', 'Pendapatan Usaha Lain diterima ke Kas Tunai'),
(329, 43, 98, 'OUT', 'Pembayaran Beban Pembelian melalui Kas Tunai'),
(330, 44, 98, 'OUT', 'Diskon Pembelian mengurangi Kas Tunai'),
(331, 45, 98, 'IN', 'Retur Pembelian menambah Kas Tunai'),
(332, 46, 98, 'OUT', 'Pembayaran Beban atas Pendapatan Lain melalui Kas Tunai'),
(333, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum melalui Kas Tunai'),
(334, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi melalui Kas Tunai'),
(335, 49, 31, 'OUT', 'Beban Penyusutan dialokasikan ke Akumulasi Penyusutan Harta Tetap'),
(336, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih dialokasikan ke Cadangan Kerugian Piutang'),
(337, 51, 34, 'OUT', 'Pembayaran Beban Bunga melalui Utang Bank Jangka Pendek'),
(338, 52, 117, 'OUT', 'Pembayaran Beban Pajak melalui Utang Pajak'),
(339, 98, 118, 'OUT', 'Pengambilan Pribadi melalui Kas Tunai'),
(340, 98, 106, 'IN', 'Saldo Awal Kas Tunai masuk ke Ekuitas Saldo Awal'),
(341, 119, 98, 'IN', 'Transfer Laba Ditahan ke Kas Tunai'),
(342, 101, 98, 'IN', 'Pendapatan Diterima Dimuka masuk ke Kas Tunai'),
(343, 102, 98, 'OUT', 'Pembayaran Beban Listrik/Telepon melalui Kas Tunai'),
(344, 103, 98, 'OUT', 'Pembayaran Beban Gaji melalui Kas Tunai'),
(345, 104, 98, 'OUT', 'Pembayaran Beban Sewa melalui Kas Tunai'),
(346, 105, 98, 'OUT', 'Pembayaran Beban Asuransi melalui Kas Tunai'),
(347, 110, 98, 'OUT', 'Pembelian Tanah melalui Kas Tunai'),
(348, 111, 98, 'OUT', 'Pembelian Bangunan melalui Kas Tunai'),
(349, 112, 98, 'OUT', 'Pembelian Kendaraan melalui Kas Tunai'),
(350, 113, 98, 'OUT', 'Pembelian Peralatan melalui Kas Tunai'),
(351, 114, 49, 'IN', 'Akumulasi Penyusutan Bangunan dialokasikan dari Beban Penyusutan'),
(352, 115, 49, 'IN', 'Akumulasi Penyusutan Kendaraan dialokasikan dari Beban Penyusutan'),
(353, 116, 49, 'IN', 'Akumulasi Penyusutan Peralatan dialokasikan dari Beban Penyusutan'),
(354, 117, 98, 'OUT', 'Pembayaran Utang Pajak melalui Kas Tunai'),
(355, 118, 98, 'OUT', 'Prive / Pengambilan Pribadi melalui Kas Tunai'),
(356, 18, 98, 'IN', 'Transfer Dompet Digital masuk ke Kas Tunai'),
(357, 19, 98, 'IN', 'Transfer Bank masuk ke Kas Tunai'),
(358, 20, 24, 'IN', 'Barang Dalam Proses dialokasikan ke Persediaan Barang'),
(359, 21, 98, 'IN', 'Penerimaan Piutang Usaha melalui Kas Tunai'),
(360, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain melalui Kas Tunai'),
(361, 23, 98, 'OUT', 'Pembelian Bahan Baku melalui Kas Tunai'),
(362, 24, 98, 'OUT', 'Pembelian Persediaan Barang melalui Kas Tunai'),
(363, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan melalui Kas Tunai'),
(364, 26, 21, 'OUT', 'Cadangan Kerugian Piutang dikompensasikan dengan Piutang Usaha'),
(365, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka melalui Kas Tunai'),
(366, 28, 98, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima melalui Kas Tunai'),
(367, 29, 98, 'OUT', 'Pembelian Investasi Jangka Panjang melalui Kas Tunai'),
(368, 30, 98, 'OUT', 'Pembelian Harta Tetap melalui Kas Tunai'),
(369, 31, 49, 'IN', 'Akumulasi Penyusutan Harta Tetap dialokasikan dari Beban Penyusutan'),
(370, 32, 98, 'OUT', 'Pembayaran Utang Usaha melalui Kas Tunai'),
(371, 33, 98, 'OUT', 'Pembayaran Utang Lain melalui Kas Tunai'),
(372, 34, 98, 'OUT', 'Pembayaran Utang Bank Jangka Pendek melalui Kas Tunai'),
(373, 35, 98, 'OUT', 'Pembayaran Beban Akrual melalui Kas Tunai'),
(374, 36, 98, 'OUT', 'Pembayaran Pinjaman Jangka Panjang melalui Kas Tunai'),
(375, 37, 98, 'IN', 'Setoran Modal masuk ke Kas Tunai'),
(376, 38, 98, 'IN', 'Transfer Laba Tahun Berjalan ke Kas Tunai'),
(377, 39, 98, 'IN', 'Penerimaan Pendapatan Penjualan melalui Kas Tunai'),
(378, 40, 98, 'IN', 'Penerimaan Penjualan Jasa melalui Kas Tunai'),
(379, 41, 98, 'IN', 'Penerimaan Pendapatan Bunga melalui Kas Tunai'),
(380, 42, 98, 'IN', 'Penerimaan Pendapatan Usaha Lain melalui Kas Tunai'),
(381, 43, 98, 'OUT', 'Pembayaran Beban Pembelian melalui Kas Tunai'),
(382, 44, 98, 'IN', 'Diskon Pembelian diterima melalui Kas Tunai'),
(383, 45, 98, 'IN', 'Retur Pembelian diterima melalui Kas Tunai'),
(384, 46, 98, 'OUT', 'Pembayaran Beban Atas Pendapatan Lain melalui Kas Tunai'),
(385, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum melalui Kas Tunai'),
(386, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi melalui Kas Tunai'),
(387, 49, 31, 'OUT', 'Beban Penyusutan dialokasikan ke Akumulasi Penyusutan Harta Tetap'),
(388, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih dialokasikan ke Cadangan Kerugian Piutang'),
(389, 51, 34, 'OUT', 'Beban Bunga dibayar ke Utang Bank Jangka Pendek'),
(390, 52, 117, 'OUT', 'Beban Pajak dibayarkan ke Utang Pajak'),
(391, 94, 98, 'OUT', 'Pengeluaran CC melalui Kas Tunai'),
(392, 98, 18, 'OUT', 'Transfer Kas Tunai ke Dompet Digital'),
(393, 98, 19, 'OUT', 'Transfer Kas Tunai ke Bank'),
(394, 110, 98, 'OUT', 'Pembelian Tanah melalui Kas Tunai'),
(395, 111, 98, 'OUT', 'Pembelian Bangunan melalui Kas Tunai'),
(396, 112, 98, 'OUT', 'Pembelian Kendaraan melalui Kas Tunai'),
(397, 113, 98, 'OUT', 'Pembelian Peralatan melalui Kas Tunai'),
(398, 114, 49, 'IN', 'Akumulasi Penyusutan Bangunan dialokasikan dari Beban Penyusutan'),
(399, 115, 49, 'IN', 'Akumulasi Penyusutan Kendaraan dialokasikan dari Beban Penyusutan'),
(400, 116, 49, 'IN', 'Akumulasi Penyusutan Peralatan dialokasikan dari Beban Penyusutan'),
(401, 117, 98, 'OUT', 'Pembayaran Utang Pajak melalui Kas Tunai'),
(402, 118, 98, 'OUT', 'Prive/penarikan pribadi dibayarkan dari Kas Tunai'),
(403, 119, 38, 'IN', 'Penyesuaian Saldo Laba Ditahan ke Laba Tahun Berjalan'),
(404, 18, 98, 'IN', 'Penarikan Dompet Digital ke Kas Tunai'),
(405, 19, 98, 'IN', 'Penarikan Bank ke Kas Tunai'),
(406, 20, 98, 'OUT', 'Pembelian Barang Dalam Proses melalui Kas Tunai'),
(407, 21, 98, 'IN', 'Penerimaan Piutang Usaha melalui Kas Tunai'),
(408, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain melalui Kas Tunai'),
(409, 23, 98, 'OUT', 'Pembelian Bahan Baku melalui Kas Tunai'),
(410, 24, 98, 'OUT', 'Pembelian Persediaan Barang melalui Kas Tunai'),
(411, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan melalui Kas Tunai'),
(412, 26, 50, 'IN', 'Cadangan Kerugian Piutang dialokasikan ke Beban Piutang Tak Tertagih'),
(413, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka melalui Kas Tunai'),
(414, 28, 98, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima melalui Kas Tunai'),
(415, 29, 98, 'OUT', 'Pembelian Investasi Jangka Panjang melalui Kas Tunai'),
(416, 30, 98, 'OUT', 'Pembelian Harta Tetap melalui Kas Tunai'),
(417, 31, 49, 'IN', 'Akumulasi Penyusutan Harta Tetap dialokasikan dari Beban Penyusutan'),
(418, 32, 98, 'OUT', 'Pembayaran Utang Usaha melalui Kas Tunai'),
(419, 33, 98, 'OUT', 'Pembayaran Utang Lain melalui Kas Tunai'),
(420, 34, 98, 'OUT', 'Pembayaran Utang Bank Jangka Pendek melalui Kas Tunai'),
(421, 35, 98, 'OUT', 'Pembayaran Biaya Masih Harus Dibayar/Beban Akrual melalui Kas Tunai'),
(422, 36, 98, 'IN', 'Penerimaan Pinjaman Jangka Panjang ke Kas Tunai'),
(423, 37, 98, 'IN', 'Setoran Modal Disetor ke Kas Tunai'),
(424, 38, 98, 'IN', 'Distribusi Laba Tahun Berjalan ke Kas Tunai'),
(425, 39, 98, 'IN', 'Penerimaan Pendapatan Penjualan melalui Kas Tunai'),
(426, 40, 98, 'IN', 'Penerimaan Penjualan Jasa melalui Kas Tunai'),
(427, 41, 98, 'IN', 'Penerimaan Pendapatan Bunga melalui Kas Tunai'),
(428, 42, 98, 'IN', 'Penerimaan Pendapatan Usaha Lain melalui Kas Tunai'),
(429, 43, 98, 'OUT', 'Pembayaran Beban Pembelian melalui Kas Tunai'),
(430, 44, 98, 'IN', 'Diskon Pembelian diterima ke Kas Tunai'),
(431, 45, 98, 'IN', 'Retur Pembelian diterima ke Kas Tunai'),
(432, 46, 98, 'OUT', 'Pembayaran Beban Atas Pendapatan Lain melalui Kas Tunai'),
(433, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum melalui Kas Tunai'),
(434, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi melalui Kas Tunai'),
(435, 49, 98, 'OUT', 'Pembayaran Beban Penyusutan melalui Kas Tunai'),
(436, 50, 98, 'OUT', 'Pembayaran Beban Piutang Tak Tertagih melalui Kas Tunai'),
(437, 51, 98, 'OUT', 'Pembayaran Beban Bunga melalui Kas Tunai'),
(438, 52, 98, 'OUT', 'Pembayaran Beban Pajak melalui Kas Tunai'),
(439, 94, 98, 'OUT', 'Transfer CC ke Kas Tunai'),
(440, 98, 18, 'OUT', 'Transfer Kas Tunai ke Dompet Digital'),
(441, 98, 19, 'OUT', 'Transfer Kas Tunai ke Bank'),
(442, 18, 98, 'IN', 'Transfer Dompet Digital ke Kas Tunai'),
(443, 19, 98, 'IN', 'Transfer Bank ke Kas Tunai'),
(444, 20, 98, 'OUT', 'Pembelian Barang Dalam Proses dibayar melalui Kas Tunai'),
(445, 21, 98, 'IN', 'Penerimaan Piutang Usaha ke Kas Tunai'),
(446, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain ke Kas Tunai'),
(447, 23, 98, 'OUT', 'Pembelian Bahan Baku dibayar melalui Kas Tunai'),
(448, 24, 98, 'OUT', 'Pembelian Persediaan Barang dibayar melalui Kas Tunai'),
(449, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan ke Kas Tunai'),
(450, 26, 50, 'OUT', 'Cadangan Kerugian Piutang dikompensasikan dengan Beban Piutang Tak Tertagih'),
(451, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka melalui Kas Tunai'),
(452, 28, 98, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima ke Kas Tunai'),
(453, 29, 98, 'OUT', 'Pembelian Investasi Jangka Panjang dibayar melalui Kas Tunai'),
(454, 30, 98, 'OUT', 'Pembelian Harta Tetap dibayar melalui Kas Tunai'),
(455, 31, 98, 'IN', 'Penyusutan Harta Tetap dicatat ke Kas Tunai'),
(456, 32, 98, 'OUT', 'Pelunasan Utang Usaha melalui Kas Tunai'),
(457, 33, 98, 'OUT', 'Pelunasan Utang Lain melalui Kas Tunai'),
(458, 34, 98, 'OUT', 'Pelunasan Utang Bank Jangka Pendek melalui Kas Tunai'),
(459, 118, 98, 'OUT', 'Prive / Pengambilan Pribadi dibayarkan melalui Kas Tunai'),
(460, 119, 98, 'IN', 'Distribusi Saldo Laba Ditahan ke Kas Tunai'),
(461, 39, 98, 'IN', 'Penerimaan Pendapatan Penjualan ke Kas Tunai'),
(462, 40, 98, 'IN', 'Penerimaan Penjualan Jasa ke Kas Tunai'),
(463, 41, 98, 'IN', 'Penerimaan Pendapatan Bunga ke Kas Tunai'),
(464, 42, 98, 'IN', 'Penerimaan Pendapatan Usaha Lain ke Kas Tunai'),
(465, 43, 98, 'OUT', 'Pembayaran Beban Pembelian melalui Kas Tunai'),
(466, 44, 98, 'IN', 'Diskon Pembelian diterima ke Kas Tunai'),
(467, 45, 98, 'IN', 'Retur Pembelian diterima ke Kas Tunai'),
(468, 46, 98, 'OUT', 'Pembayaran Beban Atas Pendapatan Lain melalui Kas Tunai'),
(469, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum melalui Kas Tunai'),
(470, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi melalui Kas Tunai'),
(471, 49, 31, 'OUT', 'Beban Penyusutan dicatat ke Akumulasi Penyusutan Harta Tetap'),
(472, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(473, 51, 34, 'OUT', 'Beban Bunga lawan Utang Bank Jangka Pendek'),
(474, 52, 117, 'OUT', 'Beban Pajak lawan Utang Pajak'),
(475, 110, 98, 'OUT', 'Pembelian Tanah dibayar melalui Kas Tunai'),
(476, 111, 98, 'OUT', 'Pembelian Bangunan dibayar melalui Kas Tunai'),
(477, 112, 98, 'OUT', 'Pembelian Kendaraan dibayar melalui Kas Tunai'),
(478, 113, 98, 'OUT', 'Pembelian Peralatan dibayar melalui Kas Tunai'),
(479, 114, 49, 'IN', 'Penyusutan Bangunan dikompensasikan ke Beban Penyusutan'),
(480, 115, 49, 'IN', 'Penyusutan Kendaraan dikompensasikan ke Beban Penyusutan'),
(481, 116, 49, 'IN', 'Penyusutan Peralatan dikompensasikan ke Beban Penyusutan'),
(482, 117, 98, 'OUT', 'Pembayaran Utang Pajak melalui Kas Tunai'),
(483, 118, 98, 'OUT', 'Prive / Pengambilan Pribadi dicairkan melalui Kas Tunai'),
(484, 119, 98, 'IN', 'Penambahan Saldo Laba Ditahan ke Kas Tunai'),
(485, 18, 98, 'IN', 'Setoran Dompet Digital ke Kas Tunai'),
(486, 19, 98, 'IN', 'Setoran Bank ke Kas Tunai'),
(487, 20, 98, 'OUT', 'Pembelian Barang Dalam Proses dibayar via Kas Tunai'),
(488, 21, 98, 'IN', 'Penerimaan Piutang Usaha ke Kas Tunai'),
(489, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain ke Kas Tunai'),
(490, 23, 98, 'OUT', 'Pembelian Bahan Baku dibayar via Kas Tunai'),
(491, 24, 98, 'OUT', 'Pembelian Persediaan Barang dibayar via Kas Tunai'),
(492, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan ke Kas Tunai'),
(493, 26, 98, 'IN', 'Pemulihan Cadangan Kerugian Piutang masuk Kas Tunai'),
(494, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka melalui Kas Tunai'),
(495, 28, 98, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima ke Kas Tunai'),
(496, 29, 98, 'OUT', 'Pembelian Investasi Jangka Panjang dibayar via Kas Tunai'),
(497, 30, 98, 'OUT', 'Pembelian Harta Tetap dibayar via Kas Tunai'),
(498, 31, 49, 'IN', 'Penyusutan Harta Tetap dikompensasikan ke Beban Penyusutan'),
(499, 32, 98, 'OUT', 'Pembayaran Utang Usaha melalui Kas Tunai'),
(500, 33, 98, 'OUT', 'Pembayaran Utang Lain melalui Kas Tunai'),
(501, 34, 98, 'OUT', 'Pembayaran Utang Bank Jangka Pendek melalui Kas Tunai'),
(502, 35, 98, 'OUT', 'Pembayaran Beban Akrual melalui Kas Tunai'),
(503, 36, 98, 'OUT', 'Pembayaran Pinjaman Jangka Panjang melalui Kas Tunai'),
(504, 37, 98, 'IN', 'Setoran Modal Disetor masuk Kas Tunai'),
(505, 38, 98, 'IN', 'Penambahan Laba Tahun Berjalan ke Kas Tunai'),
(506, 39, 98, 'IN', 'Penerimaan Pendapatan Penjualan ke Kas Tunai'),
(507, 40, 98, 'IN', 'Penerimaan Penjualan Jasa ke Kas Tunai'),
(508, 41, 98, 'IN', 'Penerimaan Pendapatan Bunga ke Kas Tunai'),
(509, 42, 98, 'IN', 'Penerimaan Pendapatan Usaha Lain ke Kas Tunai'),
(510, 43, 98, 'OUT', 'Pembayaran Beban Pembelian melalui Kas Tunai'),
(511, 44, 98, 'IN', 'Diskon Pembelian diterima ke Kas Tunai'),
(512, 45, 98, 'IN', 'Retur Pembelian masuk Kas Tunai'),
(513, 46, 98, 'OUT', 'Pembayaran Beban atas Pendapatan Lain melalui Kas Tunai'),
(514, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum melalui Kas Tunai'),
(515, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi melalui Kas Tunai'),
(516, 49, 98, 'OUT', 'Pembayaran Beban Penyusutan melalui Kas Tunai'),
(517, 50, 98, 'OUT', 'Pembayaran Beban Piutang Tak Tertagih melalui Kas Tunai'),
(518, 51, 98, 'OUT', 'Pembayaran Beban Bunga melalui Kas Tunai'),
(519, 52, 98, 'OUT', 'Pembayaran Beban Pajak melalui Kas Tunai'),
(520, 98, 18, 'OUT', 'Transfer Kas Tunai ke Dompet Digital'),
(521, 98, 19, 'OUT', 'Transfer Kas Tunai ke Bank'),
(522, 98, 21, 'IN', 'Penerimaan Piutang Usaha ke Kas Tunai'),
(523, 98, 22, 'IN', 'Penerimaan Piutang Pendapatan Lain ke Kas Tunai'),
(524, 98, 24, 'OUT', 'Pembelian Persediaan Barang melalui Kas Tunai'),
(525, 98, 20, 'OUT', 'Pembelian Barang Dalam Proses melalui Kas Tunai'),
(526, 98, 23, 'OUT', 'Pembelian Bahan Baku melalui Kas Tunai'),
(527, 98, 25, 'IN', 'Penerimaan Piutang Pendapatan ke Kas Tunai'),
(528, 98, 26, 'OUT', 'Penyisihan Cadangan Kerugian Piutang melalui Kas Tunai'),
(529, 98, 27, 'OUT', 'Pembayaran Pajak Dibayar Dimuka melalui Kas Tunai'),
(530, 98, 28, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima ke Kas Tunai'),
(531, 98, 29, 'OUT', 'Investasi Jangka Panjang dibayar melalui Kas Tunai'),
(532, 98, 30, 'OUT', 'Pembelian Harta Tetap melalui Kas Tunai'),
(533, 98, 31, 'OUT', 'Akumulasi Penyusutan Harta Tetap dicatat via Kas Tunai'),
(534, 98, 32, 'OUT', 'Pembayaran Utang Usaha melalui Kas Tunai'),
(535, 98, 33, 'OUT', 'Pembayaran Utang Lain melalui Kas Tunai'),
(536, 98, 34, 'OUT', 'Pembayaran Utang Bank Jangka Pendek via Kas Tunai'),
(537, 98, 35, 'OUT', 'Pembayaran Beban Akrual via Kas Tunai'),
(538, 98, 36, 'OUT', 'Pembayaran Pinjaman Jangka Panjang melalui Kas Tunai'),
(539, 98, 37, 'IN', 'Setoran Modal Disetor masuk Kas Tunai'),
(540, 98, 38, 'IN', 'Penambahan Laba Tahun Berjalan ke Kas Tunai'),
(541, 98, 39, 'IN', 'Penerimaan Pendapatan Penjualan ke Kas Tunai'),
(542, 98, 40, 'IN', 'Penerimaan Penjualan Jasa ke Kas Tunai'),
(543, 98, 41, 'IN', 'Penerimaan Pendapatan Bunga ke Kas Tunai'),
(544, 98, 42, 'IN', 'Penerimaan Pendapatan Usaha Lain ke Kas Tunai'),
(545, 98, 43, 'OUT', 'Pembayaran Beban Pembelian melalui Kas Tunai'),
(546, 98, 44, 'OUT', 'Pembayaran Diskon Pembelian melalui Kas Tunai'),
(547, 98, 45, 'OUT', 'Pembayaran Retur Pembelian melalui Kas Tunai'),
(548, 98, 46, 'OUT', 'Pembayaran Beban Atas Pendapatan Lain via Kas Tunai'),
(549, 98, 47, 'OUT', 'Pembayaran Beban Administrasi & Umum via Kas Tunai'),
(550, 98, 48, 'OUT', 'Pembayaran Beban Iklan & Promosi via Kas Tunai'),
(551, 98, 49, 'OUT', 'Pembayaran Beban Penyusutan via Kas Tunai'),
(552, 98, 50, 'OUT', 'Pembayaran Beban Piutang Tak Tertagih via Kas Tunai'),
(553, 98, 51, 'OUT', 'Pembayaran Beban Bunga via Kas Tunai'),
(554, 98, 52, 'OUT', 'Pembayaran Beban Pajak via Kas Tunai'),
(555, 18, 21, 'IN', 'Penerimaan Piutang Usaha ke Dompet Digital'),
(556, 18, 22, 'IN', 'Penerimaan Piutang Pendapatan Lain ke Dompet Digital'),
(557, 18, 24, 'OUT', 'Pembelian Persediaan Barang via Dompet Digital'),
(558, 18, 20, 'OUT', 'Pembelian Barang Dalam Proses via Dompet Digital'),
(559, 18, 23, 'OUT', 'Pembelian Bahan Baku via Dompet Digital'),
(560, 18, 25, 'IN', 'Penerimaan Piutang Pendapatan ke Dompet Digital'),
(561, 18, 26, 'OUT', 'Pembayaran Cadangan Kerugian Piutang via Dompet Digital'),
(562, 18, 27, 'OUT', 'Pembayaran Pajak Dibayar Dimuka via Dompet Digital'),
(563, 18, 28, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima ke Dompet Digital'),
(564, 18, 29, 'OUT', 'Pembelian Investasi Jangka Panjang via Dompet Digital'),
(565, 18, 30, 'OUT', 'Pembelian Harta Tetap via Dompet Digital'),
(566, 18, 31, 'OUT', 'Penyusutan Harta Tetap via Dompet Digital'),
(567, 19, 21, 'IN', 'Penerimaan Piutang Usaha ke Bank'),
(568, 19, 22, 'IN', 'Penerimaan Piutang Pendapatan Lain ke Bank'),
(569, 19, 24, 'OUT', 'Pembelian Persediaan Barang via Bank'),
(570, 19, 20, 'OUT', 'Pembelian Barang Dalam Proses via Bank'),
(571, 19, 23, 'OUT', 'Pembelian Bahan Baku via Bank'),
(572, 19, 25, 'IN', 'Penerimaan Piutang Pendapatan ke Bank'),
(573, 19, 26, 'OUT', 'Pembayaran Cadangan Kerugian Piutang via Bank'),
(574, 19, 27, 'OUT', 'Pembayaran Pajak Dibayar Dimuka via Bank'),
(575, 19, 28, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima ke Bank'),
(576, 19, 29, 'OUT', 'Pembelian Investasi Jangka Panjang via Bank'),
(577, 19, 30, 'OUT', 'Pembelian Harta Tetap via Bank'),
(578, 19, 31, 'OUT', 'Penyusutan Harta Tetap via Bank'),
(579, 21, 98, 'IN', 'Penerimaan Piutang Usaha ke Kas Tunai'),
(580, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain ke Kas Tunai'),
(581, 24, 98, 'OUT', 'Pembelian Persediaan Barang via Kas Tunai'),
(582, 20, 98, 'OUT', 'Pembelian Barang Dalam Proses via Kas Tunai'),
(583, 23, 98, 'OUT', 'Pembelian Bahan Baku via Kas Tunai'),
(584, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan ke Kas Tunai'),
(585, 26, 98, 'OUT', 'Pembayaran Cadangan Kerugian Piutang via Kas Tunai'),
(586, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka via Kas Tunai'),
(587, 28, 98, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima ke Kas Tunai'),
(588, 29, 98, 'OUT', 'Pembelian Investasi Jangka Panjang via Kas Tunai'),
(589, 30, 98, 'OUT', 'Pembelian Harta Tetap via Kas Tunai'),
(590, 31, 98, 'OUT', 'Penyusutan Harta Tetap via Kas Tunai'),
(591, 32, 98, 'OUT', 'Pembayaran Utang Usaha via Kas Tunai'),
(592, 33, 98, 'OUT', 'Pembayaran Utang Lain via Kas Tunai'),
(593, 34, 98, 'OUT', 'Pembayaran Utang Bank Jangka Pendek via Kas Tunai'),
(594, 35, 98, 'OUT', 'Pembayaran Beban Akrual via Kas Tunai'),
(595, 36, 98, 'OUT', 'Pembayaran Pinjaman Jangka Panjang via Kas Tunai'),
(596, 37, 98, 'IN', 'Setoran Modal ke Kas Tunai'),
(597, 38, 98, 'IN', 'Laba Tahun Berjalan masuk Kas Tunai'),
(598, 39, 98, 'IN', 'Penerimaan Pendapatan Penjualan ke Kas Tunai'),
(599, 40, 98, 'IN', 'Penerimaan Penjualan Jasa ke Kas Tunai'),
(600, 41, 98, 'IN', 'Penerimaan Pendapatan Bunga ke Kas Tunai'),
(601, 42, 98, 'IN', 'Penerimaan Pendapatan Usaha Lain ke Kas Tunai'),
(602, 43, 98, 'OUT', 'Pembayaran Beban Pembelian via Kas Tunai'),
(603, 44, 98, 'IN', 'Penerimaan Diskon Pembelian ke Kas Tunai'),
(604, 45, 98, 'IN', 'Penerimaan Retur Pembelian ke Kas Tunai'),
(605, 46, 98, 'OUT', 'Pembayaran Beban Atas Pendapatan Lain via Kas Tunai'),
(606, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum via Kas Tunai'),
(607, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi via Kas Tunai'),
(608, 49, 31, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Harta Tetap'),
(609, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(610, 51, 34, 'OUT', 'Beban Bunga lawan Utang Bank Jangka Pendek'),
(611, 52, 117, 'OUT', 'Beban Pajak lawan Utang Pajak'),
(612, 98, 43, 'OUT', 'Kas Tunai dibayarkan untuk Beban Pembelian'),
(613, 18, 43, 'OUT', 'Dompet Digital dibayarkan untuk Beban Pembelian'),
(614, 19, 43, 'OUT', 'Bank dibayarkan untuk Beban Pembelian'),
(615, 21, 39, 'IN', 'Piutang Usaha diterima dari Pendapatan Penjualan'),
(616, 22, 42, 'IN', 'Piutang Pendapatan Lain diterima dari Pendapatan Usaha Lain'),
(617, 24, 43, 'IN', 'Persediaan Barang bertambah dari Beban Pembelian'),
(618, 20, 43, 'IN', 'Barang Dalam Proses bertambah dari Beban Pembelian'),
(619, 23, 43, 'IN', 'Bahan Baku bertambah dari Beban Pembelian'),
(620, 30, 98, 'OUT', 'Pembelian Harta Tetap via Kas Tunai'),
(621, 110, 98, 'OUT', 'Pembelian Tanah via Kas Tunai'),
(622, 111, 98, 'OUT', 'Pembelian Bangunan via Kas Tunai'),
(623, 112, 98, 'OUT', 'Pembelian Kendaraan via Kas Tunai'),
(624, 113, 98, 'OUT', 'Pembelian Peralatan via Kas Tunai'),
(625, 114, 49, 'IN', 'Akumulasi Penyusutan Bangunan dikredit dari Beban Penyusutan'),
(626, 115, 49, 'IN', 'Akumulasi Penyusutan Kendaraan dikredit dari Beban Penyusutan'),
(627, 116, 49, 'IN', 'Akumulasi Penyusutan Peralatan dikredit dari Beban Penyusutan'),
(628, 117, 52, 'IN', 'Utang Pajak dikredit dari Beban Pajak'),
(629, 118, 37, 'OUT', 'Prive / Pengambilan Pribadi lawan Modal Disetor'),
(630, 119, 38, 'OUT', 'Saldo Laba Ditahan lawan Laba Tahun Berjalan'),
(631, 39, 98, 'IN', 'Pendapatan Penjualan diterima ke Kas Tunai'),
(632, 40, 98, 'IN', 'Penjualan Jasa diterima ke Kas Tunai'),
(633, 41, 98, 'IN', 'Pendapatan Bunga diterima ke Kas Tunai'),
(634, 42, 98, 'IN', 'Pendapatan Usaha Lain diterima ke Kas Tunai'),
(635, 102, 98, 'OUT', 'Pembayaran Beban Listrik/Telepon via Kas Tunai'),
(636, 103, 98, 'OUT', 'Pembayaran Beban Gaji via Kas Tunai'),
(637, 104, 98, 'OUT', 'Pembayaran Beban Sewa via Kas Tunai'),
(638, 105, 98, 'OUT', 'Pembayaran Beban Asuransi via Kas Tunai'),
(639, 18, 102, 'OUT', 'Dompet Digital dibayarkan untuk Beban Listrik/Telepon'),
(640, 19, 103, 'OUT', 'Bank dibayarkan untuk Beban Gaji'),
(641, 19, 104, 'OUT', 'Bank dibayarkan untuk Beban Sewa'),
(642, 19, 105, 'OUT', 'Bank dibayarkan untuk Beban Asuransi'),
(643, 98, 43, 'OUT', 'Pembelian Barang dibayarkan via Kas Tunai'),
(644, 98, 44, 'IN', 'Diskon Pembelian diterima ke Kas Tunai'),
(645, 98, 45, 'IN', 'Retur Pembelian diterima ke Kas Tunai'),
(646, 98, 46, 'OUT', 'Pembayaran Beban atas Pendapatan Lain via Kas Tunai'),
(647, 98, 47, 'OUT', 'Pembayaran Beban Administrasi & Umum via Kas Tunai'),
(648, 98, 48, 'OUT', 'Pembayaran Beban Iklan & Promosi via Kas Tunai'),
(649, 98, 49, 'OUT', 'Pembayaran Beban Penyusutan via Kas Tunai'),
(650, 98, 50, 'OUT', 'Pembayaran Beban Piutang Tak Tertagih via Kas Tunai'),
(651, 98, 51, 'OUT', 'Pembayaran Beban Bunga via Kas Tunai'),
(652, 98, 52, 'OUT', 'Pembayaran Beban Pajak via Kas Tunai'),
(653, 98, 21, 'IN', 'Penerimaan Piutang Usaha via Kas Tunai'),
(654, 98, 22, 'IN', 'Penerimaan Piutang Pendapatan Lain via Kas Tunai'),
(655, 98, 25, 'IN', 'Penerimaan Piutang Pendapatan via Kas Tunai'),
(656, 98, 27, 'OUT', 'Pembayaran Pajak Dibayar Dimuka via Kas Tunai'),
(657, 98, 28, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima via Kas Tunai'),
(658, 98, 29, 'OUT', 'Pembelian Investasi Jangka Panjang via Kas Tunai'),
(659, 98, 30, 'OUT', 'Pembelian Harta Tetap via Kas Tunai'),
(660, 98, 31, 'IN', 'Akumulasi Penyusutan Harta Tetap dikredit via Kas Tunai'),
(661, 18, 104, 'OUT', 'Pembayaran Beban Sewa via Dompet Digital'),
(662, 18, 105, 'OUT', 'Pembayaran Beban Asuransi via Dompet Digital'),
(663, 18, 103, 'OUT', 'Pembayaran Beban Gaji via Dompet Digital'),
(664, 18, 102, 'OUT', 'Pembayaran Beban Listrik/Telepon via Dompet Digital'),
(665, 18, 47, 'OUT', 'Pembayaran Beban Administrasi & Umum via Dompet Digital'),
(666, 18, 48, 'OUT', 'Pembayaran Beban Iklan & Promosi via Dompet Digital'),
(667, 18, 49, 'OUT', 'Pembayaran Beban Penyusutan via Dompet Digital'),
(668, 18, 50, 'OUT', 'Pembayaran Beban Piutang Tak Tertagih via Dompet Digital'),
(669, 18, 51, 'OUT', 'Pembayaran Beban Bunga via Dompet Digital'),
(670, 18, 52, 'OUT', 'Pembayaran Beban Pajak via Dompet Digital'),
(671, 19, 49, 'OUT', 'Pembayaran Beban Penyusutan via Bank'),
(672, 19, 50, 'OUT', 'Pembayaran Beban Piutang Tak Tertagih via Bank'),
(673, 19, 51, 'OUT', 'Pembayaran Beban Bunga via Bank'),
(674, 19, 52, 'OUT', 'Pembayaran Beban Pajak via Bank'),
(675, 19, 21, 'IN', 'Penerimaan Piutang Usaha via Bank'),
(676, 19, 22, 'IN', 'Penerimaan Piutang Pendapatan Lain via Bank'),
(677, 19, 25, 'IN', 'Penerimaan Piutang Pendapatan via Bank'),
(678, 19, 27, 'OUT', 'Pembayaran Pajak Dibayar Dimuka via Bank'),
(679, 19, 28, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima via Bank'),
(680, 19, 29, 'OUT', 'Pembelian Investasi Jangka Panjang via Bank'),
(681, 19, 30, 'OUT', 'Pembelian Harta Tetap via Bank'),
(682, 19, 31, 'OUT', 'Penambahan Akumulasi Penyusutan Harta Tetap via Bank'),
(683, 19, 32, 'IN', 'Pembayaran Utang Usaha via Bank'),
(684, 19, 33, 'IN', 'Pembayaran Utang Lain via Bank'),
(685, 19, 34, 'IN', 'Pembayaran Utang Bank Jangka Pendek via Bank'),
(686, 19, 35, 'OUT', 'Pembayaran Beban Akrual via Bank'),
(687, 19, 36, 'OUT', 'Pembayaran Pinjaman Jangka Panjang via Bank'),
(688, 19, 39, 'IN', 'Penerimaan Pendapatan Penjualan via Bank'),
(689, 19, 40, 'IN', 'Penerimaan Penjualan Jasa via Bank'),
(690, 19, 41, 'IN', 'Penerimaan Pendapatan Bunga via Bank'),
(691, 19, 42, 'IN', 'Penerimaan Pendapatan Usaha Lain via Bank'),
(692, 98, 43, 'OUT', 'Pembayaran Beban Pembelian via Kas Tunai'),
(693, 98, 44, 'OUT', 'Pembayaran Diskon Pembelian via Kas Tunai'),
(694, 98, 45, 'OUT', 'Pembayaran Retur Pembelian via Kas Tunai'),
(695, 98, 46, 'OUT', 'Pembayaran Beban Atas Pendapatan Lain via Kas Tunai'),
(696, 98, 47, 'OUT', 'Pembayaran Beban Administrasi & Umum via Kas Tunai'),
(697, 98, 48, 'OUT', 'Pembayaran Beban Iklan & Promosi via Kas Tunai'),
(698, 98, 49, 'OUT', 'Pembayaran Beban Penyusutan via Kas Tunai'),
(699, 98, 50, 'OUT', 'Pembayaran Beban Piutang Tak Tertagih via Kas Tunai'),
(700, 98, 51, 'OUT', 'Pembayaran Beban Bunga via Kas Tunai'),
(701, 98, 52, 'OUT', 'Pembayaran Beban Pajak via Kas Tunai'),
(702, 98, 18, 'OUT', 'Transfer Kas Tunai ke Dompet Digital'),
(703, 98, 19, 'OUT', 'Transfer Kas Tunai ke Bank'),
(704, 18, 98, 'IN', 'Penerimaan Dompet Digital ke Kas Tunai'),
(705, 18, 19, 'OUT', 'Transfer Dompet Digital ke Bank'),
(706, 19, 18, 'IN', 'Penerimaan Bank ke Dompet Digital'),
(707, 19, 98, 'IN', 'Penerimaan Bank ke Kas Tunai'),
(708, 21, 19, 'IN', 'Penerimaan Piutang Usaha via Bank'),
(709, 22, 19, 'IN', 'Penerimaan Piutang Pendapatan Lain via Bank'),
(710, 25, 19, 'IN', 'Penerimaan Piutang Pendapatan via Bank'),
(711, 28, 19, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima via Bank'),
(712, 29, 19, 'OUT', 'Investasi Jangka Panjang dibayar via Bank'),
(713, 20, 19, 'OUT', 'Pembelian Barang Dalam Proses via Bank'),
(714, 23, 19, 'OUT', 'Pembelian Bahan Baku via Bank'),
(715, 24, 19, 'OUT', 'Pembelian Persediaan Barang via Bank'),
(716, 30, 19, 'OUT', 'Pembelian Harta Tetap via Bank'),
(717, 31, 19, 'OUT', 'Penambahan Akumulasi Penyusutan via Bank'),
(718, 32, 98, 'OUT', 'Pembayaran Utang Usaha via Kas Tunai'),
(719, 33, 98, 'OUT', 'Pembayaran Utang Lain via Kas Tunai'),
(720, 34, 98, 'OUT', 'Pembayaran Utang Bank Jangka Pendek via Kas Tunai'),
(721, 35, 98, 'OUT', 'Pembayaran Beban Masih Harus Dibayar via Kas Tunai'),
(722, 36, 19, 'OUT', 'Pembayaran Pinjaman Jangka Panjang via Bank'),
(723, 37, 19, 'IN', 'Setoran Modal Disetor via Bank'),
(724, 38, 19, 'IN', 'Penerimaan Laba Tahun Berjalan via Bank'),
(725, 39, 98, 'IN', 'Penerimaan Pendapatan Penjualan via Kas Tunai'),
(726, 40, 98, 'IN', 'Penerimaan Penjualan Jasa via Kas Tunai'),
(727, 41, 19, 'IN', 'Penerimaan Pendapatan Bunga via Bank');
INSERT INTO `finance_account_mapping` (`id`, `account_id`, `counter_account_id`, `flow_type`, `description`) VALUES
(728, 42, 19, 'IN', 'Penerimaan Pendapatan Usaha Lain via Bank'),
(729, 43, 19, 'OUT', 'Pembayaran Beban Pembelian via Bank'),
(730, 44, 19, 'IN', 'Diskon Pembelian diterima via Bank'),
(731, 45, 19, 'IN', 'Retur Pembelian diterima via Bank'),
(732, 46, 19, 'OUT', 'Pembayaran Beban atas Pendapatan Lain via Bank'),
(733, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum via Kas Tunai'),
(734, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi via Kas Tunai'),
(735, 49, 31, 'OUT', 'Beban Penyusutan dibukukan ke Akumulasi Penyusutan Harta Tetap'),
(736, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(737, 51, 34, 'OUT', 'Beban Bunga dibayarkan via Utang Bank Jangka Pendek'),
(738, 52, 117, 'OUT', 'Beban Pajak dibayarkan via Utang Pajak'),
(739, 110, 19, 'OUT', 'Pembelian Tanah via Bank'),
(740, 111, 19, 'OUT', 'Pembelian Bangunan via Bank'),
(741, 112, 19, 'OUT', 'Pembelian Kendaraan via Bank'),
(742, 113, 19, 'OUT', 'Pembelian Peralatan via Bank'),
(743, 114, 49, 'IN', 'Akumulasi Penyusutan Bangunan dibukukan dari Beban Penyusutan'),
(744, 115, 49, 'IN', 'Akumulasi Penyusutan Kendaraan dibukukan dari Beban Penyusutan'),
(745, 116, 49, 'IN', 'Akumulasi Penyusutan Peralatan dibukukan dari Beban Penyusutan'),
(746, 117, 98, 'OUT', 'Pembayaran Utang Pajak via Kas Tunai'),
(747, 118, 98, 'OUT', 'Prive / Pengambilan Pribadi via Kas Tunai'),
(748, 119, 19, 'IN', 'Transfer Saldo Laba Ditahan ke Bank'),
(749, 18, 98, 'OUT', 'Transfer Dompet Digital ke Kas Tunai'),
(750, 19, 98, 'OUT', 'Transfer Bank ke Kas Tunai'),
(751, 20, 24, 'OUT', 'Barang Dalam Proses dipindahkan ke Persediaan Barang'),
(752, 21, 98, 'IN', 'Penerimaan Piutang Usaha via Kas Tunai'),
(753, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain via Kas Tunai'),
(754, 23, 98, 'OUT', 'Pembelian Bahan Baku via Kas Tunai'),
(755, 24, 98, 'OUT', 'Pembelian Persediaan Barang via Kas Tunai'),
(756, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan via Kas Tunai'),
(757, 26, 50, 'OUT', 'Cadangan Kerugian Piutang untuk Beban Piutang Tak Tertagih'),
(758, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka via Kas Tunai'),
(759, 28, 98, 'IN', 'Pendapatan Yang Akan Diterima diterima via Kas Tunai'),
(760, 29, 19, 'OUT', 'Pembelian Investasi Jangka Panjang via Bank'),
(761, 30, 19, 'OUT', 'Pembelian Harta Tetap via Bank'),
(762, 31, 49, 'IN', 'Akumulasi Penyusutan Harta Tetap dibukukan dari Beban Penyusutan'),
(763, 32, 98, 'OUT', 'Pembayaran Utang Usaha via Kas Tunai'),
(764, 33, 98, 'OUT', 'Pembayaran Utang Lain via Kas Tunai'),
(765, 34, 98, 'OUT', 'Pembayaran Utang Bank Jangka Pendek via Kas Tunai'),
(766, 35, 98, 'OUT', 'Pembayaran Beban Akrual via Kas Tunai'),
(767, 36, 19, 'OUT', 'Pembayaran Pinjaman Jangka Panjang via Bank'),
(768, 37, 19, 'IN', 'Setoran Modal via Bank'),
(769, 38, 119, 'IN', 'Transfer Laba Tahun Berjalan ke Saldo Laba Ditahan'),
(770, 39, 98, 'IN', 'Penerimaan Pendapatan Penjualan via Kas Tunai'),
(771, 40, 98, 'IN', 'Penerimaan Penjualan Jasa via Kas Tunai'),
(772, 41, 98, 'IN', 'Penerimaan Pendapatan Bunga via Kas Tunai'),
(773, 42, 98, 'IN', 'Penerimaan Pendapatan Usaha Lain via Kas Tunai'),
(774, 43, 98, 'OUT', 'Pembayaran Beban Pembelian via Kas Tunai'),
(775, 44, 98, 'IN', 'Diskon Pembelian diterima ke Kas Tunai'),
(776, 45, 98, 'IN', 'Retur Pembelian diterima ke Kas Tunai'),
(777, 46, 98, 'OUT', 'Pembayaran Beban atas Pendapatan Lain via Kas Tunai'),
(778, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum via Kas Tunai'),
(779, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi via Kas Tunai'),
(780, 49, 31, 'OUT', 'Beban Penyusutan dialokasikan ke Akumulasi Penyusutan Harta Tetap'),
(781, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih dibukukan lawan Cadangan Kerugian Piutang'),
(782, 51, 34, 'OUT', 'Beban Bunga dibayarkan via Utang Bank Jangka Pendek'),
(783, 52, 117, 'OUT', 'Beban Pajak dibayarkan ke Utang Pajak'),
(784, 18, 98, 'IN', 'Penerimaan Dompet Digital masuk ke Kas Tunai'),
(785, 19, 98, 'IN', 'Transfer Bank ke Kas Tunai'),
(786, 20, 24, 'OUT', 'Barang Dalam Proses dialihkan ke Persediaan Barang'),
(787, 21, 98, 'IN', 'Penerimaan Piutang Usaha ke Kas Tunai'),
(788, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain ke Kas Tunai'),
(789, 23, 98, 'OUT', 'Pembelian Bahan Baku via Kas Tunai'),
(790, 24, 98, 'OUT', 'Pembelian Persediaan Barang via Kas Tunai'),
(791, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan ke Kas Tunai'),
(792, 26, 50, 'IN', 'Cadangan Kerugian Piutang dikurangi sesuai Beban Piutang Tak Tertagih'),
(793, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka via Kas Tunai'),
(794, 28, 98, 'IN', 'Pendapatan Yang Akan Diterima diterima ke Kas Tunai'),
(795, 29, 19, 'OUT', 'Investasi Jangka Panjang dibayar via Bank'),
(796, 110, 98, 'OUT', 'Pembelian Tanah via Kas Tunai'),
(797, 111, 98, 'OUT', 'Pembelian Bangunan via Kas Tunai'),
(798, 112, 98, 'OUT', 'Pembelian Kendaraan via Kas Tunai'),
(799, 113, 98, 'OUT', 'Pembelian Peralatan via Kas Tunai'),
(800, 114, 49, 'IN', 'Akumulasi Penyusutan Bangunan dibukukan dari Beban Penyusutan'),
(801, 115, 49, 'IN', 'Akumulasi Penyusutan Kendaraan dibukukan dari Beban Penyusutan'),
(802, 116, 49, 'IN', 'Akumulasi Penyusutan Peralatan dibukukan dari Beban Penyusutan'),
(803, 117, 98, 'OUT', 'Pembayaran Utang Pajak via Kas Tunai'),
(804, 118, 98, 'OUT', 'Pengambilan Pribadi via Kas Tunai'),
(805, 119, 98, 'IN', 'Distribusi Laba Ditahan ke Kas Tunai'),
(806, 43, 98, 'OUT', 'Pembayaran Beban Pembelian via Kas Tunai'),
(807, 44, 98, 'IN', 'Diskon Pembelian dikredit ke Kas Tunai'),
(808, 45, 98, 'IN', 'Retur Pembelian dikembalikan ke Kas Tunai'),
(809, 46, 98, 'OUT', 'Beban atas Pendapatan Lain dibayarkan via Kas Tunai'),
(810, 47, 98, 'OUT', 'Beban Administrasi & Umum dibayarkan via Kas Tunai'),
(811, 48, 98, 'OUT', 'Beban Iklan & Promosi dibayarkan via Kas Tunai'),
(812, 49, 31, 'OUT', 'Beban Penyusutan dibukukan ke Akumulasi Penyusutan Harta Tetap'),
(813, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih dibukukan lawan Cadangan Kerugian Piutang'),
(814, 51, 34, 'OUT', 'Beban Bunga dibayarkan via Utang Bank Jangka Pendek'),
(815, 52, 117, 'OUT', 'Beban Pajak dibayarkan ke Utang Pajak'),
(816, 39, 98, 'IN', 'Pendapatan Penjualan diterima ke Kas Tunai'),
(817, 40, 98, 'IN', 'Penjualan Jasa diterima ke Kas Tunai'),
(818, 41, 98, 'IN', 'Pendapatan Bunga diterima ke Kas Tunai'),
(819, 42, 98, 'IN', 'Pendapatan Usaha Lain diterima ke Kas Tunai'),
(820, 98, 43, 'OUT', 'Pembayaran semua beban via Kas Tunai'),
(821, 18, 95, 'OUT', 'Pembayaran Beban Operasional via Dompet Digital'),
(822, 19, 95, 'OUT', 'Pembayaran Beban Operasional via Bank'),
(823, 20, 95, 'OUT', 'Barang Dalam Proses dibukukan ke Beban Operasional'),
(824, 21, 98, 'IN', 'Penerimaan Piutang Usaha ke Kas Tunai'),
(825, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain ke Kas Tunai'),
(826, 23, 43, 'OUT', 'Bahan Baku dibukukan ke Beban Pembelian'),
(827, 24, 95, 'OUT', 'Persediaan Barang dibukukan ke Beban Operasional'),
(828, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan ke Kas Tunai'),
(829, 26, 50, 'IN', 'Cadangan Kerugian Piutang dikredit ke Beban Piutang Tak Tertagih'),
(830, 27, 52, 'OUT', 'Pajak Dibayar Dimuka dibukukan ke Beban Pajak'),
(831, 28, 39, 'IN', 'Pendapatan Yang Akan Diterima dikredit ke Pendapatan Penjualan'),
(832, 29, 98, 'OUT', 'Investasi Jangka Panjang dibayarkan via Kas Tunai'),
(833, 30, 98, 'OUT', 'Pembelian Harta Tetap via Kas Tunai'),
(834, 31, 49, 'IN', 'Akumulasi Penyusutan Harta Tetap dikredit ke Beban Penyusutan'),
(835, 32, 98, 'OUT', 'Pelunasan Utang Usaha via Kas Tunai'),
(836, 33, 98, 'OUT', 'Pelunasan Utang Lain via Kas Tunai'),
(837, 34, 98, 'OUT', 'Pelunasan Utang Bank Jangka Pendek via Kas Tunai'),
(838, 35, 98, 'OUT', 'Pelunasan Beban Akrual via Kas Tunai'),
(839, 36, 98, 'OUT', 'Pelunasan Pinjaman Jangka Panjang via Kas Tunai'),
(840, 37, 98, 'IN', 'Setoran Modal ke Kas Tunai'),
(841, 38, 98, 'OUT', 'Distribusi Laba Tahun Berjalan ke Kas Tunai'),
(842, 39, 98, 'IN', 'Penerimaan Penjualan ke Kas Tunai'),
(843, 40, 98, 'IN', 'Penerimaan Penjualan Jasa ke Kas Tunai'),
(844, 41, 98, 'IN', 'Penerimaan Pendapatan Bunga ke Kas Tunai'),
(845, 42, 98, 'IN', 'Penerimaan Pendapatan Usaha Lain ke Kas Tunai'),
(846, 43, 98, 'OUT', 'Pembayaran Beban Pembelian via Kas Tunai'),
(847, 44, 98, 'OUT', 'Diskon Pembelian via Kas Tunai'),
(848, 45, 98, 'IN', 'Retur Pembelian diterima ke Kas Tunai'),
(849, 46, 98, 'OUT', 'Pembayaran Beban Atas Pendapatan Lain via Kas Tunai'),
(850, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum via Kas Tunai'),
(851, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi via Kas Tunai'),
(852, 49, 31, 'OUT', 'Beban Penyusutan dibukukan ke Akumulasi Penyusutan Harta Tetap'),
(853, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih dibukukan ke Cadangan Kerugian Piutang'),
(854, 51, 34, 'OUT', 'Beban Bunga dibayarkan via Utang Bank Jangka Pendek'),
(855, 52, 117, 'OUT', 'Beban Pajak dibayarkan via Utang Pajak'),
(856, 94, 98, 'IN', 'Penerimaan dari CC ke Kas Tunai'),
(857, 18, 98, 'OUT', 'Transfer dari Dompet Digital ke Kas Tunai'),
(858, 19, 98, 'OUT', 'Transfer dari Bank ke Kas Tunai'),
(859, 20, 24, 'OUT', 'Barang Dalam Proses dipindah ke Persediaan Barang'),
(860, 21, 98, 'IN', 'Penerimaan Piutang Usaha ke Kas Tunai'),
(861, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain ke Kas Tunai'),
(862, 23, 24, 'OUT', 'Pemakaian Bahan Baku ke Persediaan Barang'),
(863, 24, 98, 'OUT', 'Pembelian Persediaan Barang via Kas Tunai'),
(864, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan ke Kas Tunai'),
(865, 26, 50, 'OUT', 'Pemulihan Cadangan Kerugian Piutang ke Beban Piutang Tak Tertagih'),
(866, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka via Kas Tunai'),
(867, 28, 98, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima ke Kas Tunai'),
(868, 29, 98, 'OUT', 'Pembelian Investasi Jangka Panjang via Kas Tunai'),
(869, 30, 98, 'OUT', 'Pembelian Harta Tetap via Kas Tunai'),
(870, 31, 49, 'IN', 'Akumulasi Penyusutan Harta Tetap terkait Beban Penyusutan'),
(871, 32, 98, 'OUT', 'Pembayaran Utang Usaha via Kas Tunai'),
(872, 33, 98, 'OUT', 'Pembayaran Utang Lain via Kas Tunai'),
(873, 34, 98, 'OUT', 'Pembayaran Utang Bank Jangka Pendek via Kas Tunai'),
(874, 35, 98, 'OUT', 'Pembayaran Biaya Masih Harus Dibayar via Kas Tunai'),
(875, 36, 98, 'OUT', 'Pembayaran Pinjaman Jangka Panjang via Kas Tunai'),
(876, 37, 98, 'IN', 'Setoran Modal ke Kas Tunai'),
(877, 38, 98, 'IN', 'Penerimaan Laba Tahun Berjalan ke Kas Tunai'),
(878, 39, 98, 'IN', 'Penerimaan Pendapatan Penjualan ke Kas Tunai'),
(879, 40, 98, 'IN', 'Penerimaan Penjualan Jasa ke Kas Tunai'),
(880, 41, 98, 'IN', 'Penerimaan Pendapatan Bunga ke Kas Tunai'),
(881, 42, 98, 'IN', 'Penerimaan Pendapatan Usaha Lain ke Kas Tunai'),
(882, 43, 98, 'OUT', 'Pembayaran Beban Pembelian via Kas Tunai'),
(883, 44, 98, 'OUT', 'Pembayaran Diskon Pembelian via Kas Tunai'),
(884, 45, 98, 'OUT', 'Retur Pembelian ke Kas Tunai'),
(885, 46, 98, 'OUT', 'Pembayaran Beban Atas Pendapatan Lain via Kas Tunai'),
(886, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum via Kas Tunai'),
(887, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi via Kas Tunai'),
(888, 49, 31, 'OUT', 'Beban Penyusutan terkait Akumulasi Penyusutan Harta Tetap'),
(889, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(890, 51, 34, 'OUT', 'Beban Bunga lawan Utang Bank Jangka Pendek'),
(891, 52, 117, 'OUT', 'Beban Pajak lawan Utang Pajak'),
(892, 94, 98, 'OUT', 'Transfer CC ke Kas Tunai'),
(893, 18, 98, 'IN', 'Transfer Dompet Digital ke Kas Tunai'),
(894, 19, 98, 'IN', 'Transfer Bank ke Kas Tunai'),
(895, 20, 98, 'OUT', 'Pembelian Barang Dalam Proses via Kas Tunai'),
(896, 21, 98, 'IN', 'Penerimaan Piutang Usaha ke Kas Tunai'),
(897, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain ke Kas Tunai'),
(898, 23, 98, 'OUT', 'Pembelian Bahan Baku via Kas Tunai'),
(899, 24, 98, 'OUT', 'Pembelian Persediaan Barang via Kas Tunai'),
(900, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan ke Kas Tunai'),
(901, 26, 98, 'OUT', 'Penyisihan Cadangan Kerugian Piutang ke Kas Tunai'),
(902, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka via Kas Tunai'),
(903, 28, 98, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima ke Kas Tunai'),
(904, 29, 98, 'OUT', 'Pembelian Investasi Jangka Panjang via Kas Tunai'),
(905, 30, 98, 'OUT', 'Pembelian Harta Tetap via Kas Tunai'),
(906, 31, 49, 'IN', 'Penyesuaian Akumulasi Penyusutan Harta Tetap ke Beban Penyusutan'),
(907, 32, 98, 'OUT', 'Pembayaran Utang Usaha via Kas Tunai'),
(908, 33, 98, 'OUT', 'Pembayaran Utang Lain via Kas Tunai'),
(909, 34, 98, 'OUT', 'Pembayaran Utang Bank Jangka Pendek via Kas Tunai'),
(910, 35, 98, 'OUT', 'Pembayaran Beban Akrual via Kas Tunai'),
(911, 36, 98, 'IN', 'Penerimaan Pinjaman Jangka Panjang ke Kas Tunai'),
(912, 37, 98, 'IN', 'Setoran Modal ke Kas Tunai'),
(913, 38, 98, 'IN', 'Penambahan Laba Tahun Berjalan ke Kas Tunai'),
(914, 39, 98, 'IN', 'Penerimaan Pendapatan Penjualan ke Kas Tunai'),
(915, 40, 98, 'IN', 'Penerimaan Penjualan Jasa ke Kas Tunai'),
(916, 41, 98, 'IN', 'Penerimaan Pendapatan Bunga ke Kas Tunai'),
(917, 42, 98, 'IN', 'Penerimaan Pendapatan Usaha Lain ke Kas Tunai'),
(918, 43, 98, 'OUT', 'Pembayaran Beban Pembelian via Kas Tunai'),
(919, 44, 98, 'IN', 'Penerimaan Diskon Pembelian ke Kas Tunai'),
(920, 45, 98, 'IN', 'Penerimaan Retur Pembelian ke Kas Tunai'),
(921, 46, 98, 'OUT', 'Pembayaran Beban Atas Pendapatan Lain via Kas Tunai'),
(922, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum via Kas Tunai'),
(923, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi via Kas Tunai'),
(924, 49, 31, 'OUT', 'Beban Penyusutan dialokasikan ke Akumulasi Penyusutan Harta Tetap'),
(925, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih dialokasikan ke Cadangan Kerugian Piutang'),
(926, 51, 34, 'OUT', 'Beban Bunga dialokasikan ke Utang Bank Jangka Pendek'),
(927, 52, 117, 'OUT', 'Beban Pajak dialokasikan ke Utang Pajak'),
(928, 18, 98, 'IN', 'Setoran Dompet Digital ke Kas Tunai'),
(929, 19, 98, 'IN', 'Setoran Bank ke Kas Tunai'),
(930, 20, 24, 'OUT', 'Konversi Barang Dalam Proses ke Persediaan Barang'),
(931, 21, 98, 'IN', 'Penerimaan Piutang Usaha ke Kas Tunai'),
(932, 22, 98, 'IN', 'Penerimaan Piutang Pendapatan Lain ke Kas Tunai'),
(933, 23, 98, 'OUT', 'Pembelian Bahan Baku via Kas Tunai'),
(934, 24, 98, 'OUT', 'Pembelian Persediaan Barang via Kas Tunai'),
(935, 25, 98, 'IN', 'Penerimaan Piutang Pendapatan ke Kas Tunai'),
(936, 26, 98, 'OUT', 'Pemulihan Cadangan Kerugian Piutang ke Kas Tunai'),
(937, 27, 98, 'OUT', 'Pembayaran Pajak Dibayar Dimuka via Kas Tunai'),
(938, 28, 98, 'IN', 'Penerimaan Pendapatan Yang Akan Diterima ke Kas Tunai'),
(939, 29, 98, 'OUT', 'Investasi Jangka Panjang via Kas Tunai'),
(940, 30, 98, 'OUT', 'Pembelian Harta Tetap via Kas Tunai'),
(941, 31, 98, 'IN', 'Penyusutan Harta Tetap dikonversi ke Kas Tunai'),
(942, 32, 98, 'OUT', 'Pembayaran Utang Usaha via Kas Tunai'),
(943, 33, 98, 'OUT', 'Pembayaran Utang Lain via Kas Tunai'),
(944, 34, 98, 'OUT', 'Pembayaran Utang Bank Jangka Pendek via Kas Tunai'),
(945, 35, 98, 'OUT', 'Pembayaran Beban Akrual via Kas Tunai'),
(946, 36, 98, 'IN', 'Penerimaan Pinjaman Jangka Panjang ke Kas Tunai'),
(947, 37, 98, 'IN', 'Setoran Modal Disetor ke Kas Tunai'),
(948, 38, 98, 'IN', 'Transfer Laba Tahun Berjalan ke Kas Tunai'),
(949, 39, 98, 'IN', 'Penerimaan Pendapatan Penjualan ke Kas Tunai'),
(950, 40, 98, 'IN', 'Penerimaan Penjualan Jasa ke Kas Tunai'),
(951, 41, 98, 'IN', 'Penerimaan Pendapatan Bunga ke Kas Tunai'),
(952, 42, 98, 'IN', 'Penerimaan Pendapatan Usaha Lain ke Kas Tunai'),
(953, 43, 98, 'OUT', 'Pembayaran Beban Pembelian via Kas Tunai'),
(954, 44, 98, 'IN', 'Penerimaan Diskon Pembelian ke Kas Tunai'),
(955, 45, 98, 'IN', 'Penerimaan Retur Pembelian ke Kas Tunai'),
(956, 46, 98, 'OUT', 'Pembayaran Beban Atas Pendapatan Lain via Kas Tunai'),
(957, 47, 98, 'OUT', 'Pembayaran Beban Administrasi & Umum via Kas Tunai'),
(958, 48, 98, 'OUT', 'Pembayaran Beban Iklan & Promosi via Kas Tunai'),
(959, 49, 31, 'OUT', 'Beban Penyusutan dialokasikan ke Akumulasi Penyusutan Harta Tetap'),
(960, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih dialokasikan ke Cadangan Kerugian Piutang'),
(961, 51, 34, 'OUT', 'Beban Bunga dialokasikan ke Utang Bank Jangka Pendek'),
(962, 52, 117, 'OUT', 'Beban Pajak dialokasikan ke Utang Pajak'),
(963, 98, 18, 'OUT', 'Pengeluaran Kas Tunai ke Dompet Digital'),
(964, 98, 19, 'OUT', 'Pengeluaran Kas Tunai ke Bank'),
(965, 102, 98, 'OUT', 'Pembayaran Beban Listrik/Telepon via Kas Tunai'),
(966, 103, 98, 'OUT', 'Pembayaran Beban Gaji via Kas Tunai'),
(967, 104, 98, 'OUT', 'Pembayaran Beban Sewa via Kas Tunai'),
(968, 105, 98, 'OUT', 'Pembayaran Beban Asuransi via Kas Tunai'),
(969, 110, 98, 'OUT', 'Pembelian Tanah via Kas Tunai'),
(970, 111, 98, 'OUT', 'Pembelian Bangunan via Kas Tunai'),
(971, 112, 98, 'OUT', 'Pembelian Kendaraan via Kas Tunai'),
(972, 113, 98, 'OUT', 'Pembelian Peralatan via Kas Tunai'),
(973, 114, 49, 'IN', 'Akumulasi Penyusutan Bangunan dialokasikan ke Beban Penyusutan'),
(974, 115, 49, 'IN', 'Akumulasi Penyusutan Kendaraan dialokasikan ke Beban Penyusutan'),
(975, 116, 49, 'IN', 'Akumulasi Penyusutan Peralatan dialokasikan ke Beban Penyusutan'),
(976, 117, 98, 'OUT', 'Pembayaran Utang Pajak via Kas Tunai'),
(977, 118, 98, 'OUT', 'Pengambilan Prive oleh Pemilik via Kas Tunai'),
(978, 119, 98, 'IN', 'Transfer Saldo Laba Ditahan ke Kas Tunai'),
(979, 18, 98, 'OUT', 'Pengembalian Dompet Digital ke Kas Tunai'),
(980, 19, 98, 'OUT', 'Pengembalian Bank ke Kas Tunai'),
(981, 20, 24, 'OUT', 'Penyesuaian Barang Dalam Proses ke Persediaan Barang'),
(982, 21, 98, 'IN', 'Penyesuaian Piutang Usaha ke Kas Tunai'),
(983, 22, 98, 'IN', 'Penyesuaian Piutang Pendapatan Lain ke Kas Tunai'),
(984, 23, 98, 'OUT', 'Penyesuaian Bahan Baku via Kas Tunai'),
(985, 24, 98, 'OUT', 'Penyesuaian Persediaan Barang via Kas Tunai'),
(986, 25, 98, 'IN', 'Penyesuaian Piutang Pendapatan ke Kas Tunai'),
(987, 26, 98, 'OUT', 'Penyesuaian Cadangan Kerugian Piutang ke Kas Tunai'),
(988, 27, 98, 'OUT', 'Penyesuaian Pajak Dibayar Dimuka via Kas Tunai'),
(989, 28, 98, 'IN', 'Penyesuaian Pendapatan Yang Akan Diterima ke Kas Tunai'),
(990, 29, 98, 'OUT', 'Penyesuaian Investasi Jangka Panjang via Kas Tunai'),
(991, 30, 98, 'OUT', 'Penyesuaian Harta Tetap via Kas Tunai'),
(992, 31, 98, 'IN', 'Penyesuaian Akumulasi Penyusutan Harta Tetap ke Kas Tunai'),
(993, 32, 98, 'OUT', 'Penyesuaian Utang Usaha via Kas Tunai'),
(994, 33, 98, 'OUT', 'Penyesuaian Utang Lain via Kas Tunai'),
(995, 34, 98, 'OUT', 'Penyesuaian Utang Bank Jangka Pendek via Kas Tunai'),
(996, 35, 98, 'OUT', 'Penyesuaian Biaya Masih Harus Dibayar via Kas Tunai'),
(997, 36, 98, 'IN', 'Penyesuaian Pinjaman Jangka Panjang ke Kas Tunai'),
(998, 37, 98, 'IN', 'Penyesuaian Modal Disetor ke Kas Tunai'),
(999, 38, 98, 'IN', 'Penyesuaian Laba Tahun Berjalan ke Kas Tunai'),
(1000, 39, 98, 'IN', 'Penyesuaian Pendapatan Penjualan ke Kas Tunai'),
(1001, 49, 114, 'OUT', 'Beban Penyusutan Bangunan'),
(1002, 49, 115, 'OUT', 'Beban Penyusutan Kendaraan'),
(1003, 49, 116, 'OUT', 'Beban Penyusutan Peralatan'),
(1004, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(1005, 51, 34, 'OUT', 'Beban Bunga lawan Utang Bank Jangka Pendek'),
(1006, 52, 117, 'OUT', 'Beban Pajak lawan Utang Pajak'),
(1007, 46, 41, 'OUT', 'Beban atas pendapatan lain lawan Pendapatan Bunga'),
(1008, 46, 42, 'OUT', 'Beban atas pendapatan lain lawan Pendapatan Usaha Lain'),
(1009, 103, 19, 'OUT', 'Beban Gaji lawan Bank'),
(1010, 103, 98, 'OUT', 'Beban Gaji lawan Kas Tunai'),
(1011, 102, 19, 'OUT', 'Beban Listrik/Telepon lawan Bank'),
(1012, 102, 98, 'OUT', 'Beban Listrik/Telepon lawan Kas Tunai'),
(1013, 104, 19, 'OUT', 'Beban Sewa lawan Bank'),
(1014, 104, 98, 'OUT', 'Beban Sewa lawan Kas Tunai'),
(1015, 105, 19, 'OUT', 'Beban Asuransi lawan Bank'),
(1016, 105, 98, 'OUT', 'Beban Asuransi lawan Kas Tunai'),
(1017, 43, 19, 'OUT', 'Beban Pembelian lawan Bank'),
(1018, 43, 98, 'OUT', 'Beban Pembelian lawan Kas Tunai'),
(1019, 39, 19, 'IN', 'Pendapatan Penjualan lawan Bank'),
(1020, 39, 98, 'IN', 'Pendapatan Penjualan lawan Kas Tunai'),
(1021, 40, 19, 'IN', 'Penjualan Jasa lawan Bank'),
(1022, 40, 98, 'IN', 'Penjualan Jasa lawan Kas Tunai'),
(1023, 41, 98, 'IN', 'Pendapatan Bunga lawan Kas Tunai'),
(1024, 42, 19, 'IN', 'Pendapatan Usaha Lain lawan Bank'),
(1025, 42, 98, 'IN', 'Pendapatan Usaha Lain lawan Kas Tunai'),
(1026, 21, 39, 'OUT', 'Piutang Usaha lawan Pendapatan Penjualan'),
(1027, 21, 40, 'OUT', 'Piutang Usaha lawan Penjualan Jasa'),
(1028, 25, 41, 'OUT', 'Piutang Pendapatan lawan Pendapatan Bunga'),
(1029, 22, 42, 'OUT', 'Piutang Pendapatan Lain lawan Pendapatan Usaha Lain'),
(1030, 23, 43, 'OUT', 'Bahan Baku lawan Beban Pembelian'),
(1031, 24, 43, 'OUT', 'Persediaan Barang lawan Beban Pembelian'),
(1032, 20, 43, 'OUT', 'Barang Dalam Proses lawan Beban Pembelian'),
(1033, 31, 49, 'OUT', 'Akumulasi Penyusutan Harta Tetap lawan Beban Penyusutan'),
(1034, 114, 49, 'OUT', 'Akumulasi Penyusutan Bangunan lawan Beban Penyusutan'),
(1035, 115, 49, 'OUT', 'Akumulasi Penyusutan Kendaraan lawan Beban Penyusutan'),
(1036, 116, 49, 'OUT', 'Akumulasi Penyusutan Peralatan lawan Beban Penyusutan'),
(1037, 27, 52, 'OUT', 'Pajak Dibayar Dimuka lawan Beban Pajak'),
(1038, 32, 43, 'IN', 'Utang Usaha lawan Beban Pembelian'),
(1039, 34, 51, 'IN', 'Utang Bank Jangka Pendek lawan Beban Bunga'),
(1040, 117, 52, 'IN', 'Utang Pajak lawan Beban Pajak'),
(1041, 35, 47, 'IN', 'Beban Akrual lawan Beban Administrasi & Umum'),
(1042, 35, 103, 'IN', 'Beban Akrual lawan Beban Gaji'),
(1043, 35, 102, 'IN', 'Beban Akrual lawan Beban Listrik/Telepon'),
(1044, 35, 104, 'IN', 'Beban Akrual lawan Beban Sewa'),
(1045, 35, 105, 'IN', 'Beban Akrual lawan Beban Asuransi'),
(1046, 33, 46, 'IN', 'Utang Lain lawan Beban Atas Pendapatan Lain'),
(1047, 39, 43, 'OUT', 'Pendapatan Penjualan lawan Beban Pembelian'),
(1048, 40, 47, 'OUT', 'Penjualan Jasa lawan Beban Administrasi & Umum'),
(1049, 41, 51, 'OUT', 'Pendapatan Bunga lawan Beban Bunga'),
(1050, 42, 46, 'OUT', 'Pendapatan Usaha Lain lawan Beban Atas Pendapatan Lain'),
(1051, 37, 38, 'IN', 'Modal Disetor lawan Laba Tahun Berjalan'),
(1052, 18, 19, 'IN', 'Dompet Digital lawan Bank'),
(1053, 19, 18, 'OUT', 'Bank lawan Dompet Digital'),
(1054, 20, 23, 'IN', 'Barang Dalam Proses lawan Bahan Baku'),
(1055, 23, 20, 'OUT', 'Bahan Baku lawan Barang Dalam Proses'),
(1056, 24, 25, 'IN', 'Persediaan Barang lawan Piutang Pendapatan'),
(1057, 25, 24, 'OUT', 'Piutang Pendapatan lawan Persediaan Barang'),
(1058, 31, 30, 'OUT', 'Akumulasi Penyusutan Harta Tetap lawan Harta Tetap'),
(1059, 110, 30, 'IN', 'Tanah lawan Harta Tetap'),
(1060, 111, 30, 'IN', 'Bangunan lawan Harta Tetap'),
(1061, 112, 30, 'IN', 'Kendaraan lawan Harta Tetap'),
(1062, 113, 30, 'IN', 'Peralatan lawan Harta Tetap'),
(1063, 32, 33, 'IN', 'Utang Usaha lawan Utang Lain'),
(1064, 33, 32, 'OUT', 'Utang Lain lawan Utang Usaha'),
(1065, 34, 35, 'IN', 'Utang Bank Jangka Pendek lawan Biaya Masih Harus Dibayar'),
(1066, 35, 34, 'OUT', 'Biaya Masih Harus Dibayar lawan Utang Bank Jangka Pendek'),
(1067, 36, 32, 'IN', 'Pinjaman Jangka Panjang lawan Utang Usaha'),
(1068, 117, 52, 'OUT', 'Utang Pajak lawan Beban Pajak'),
(1069, 102, 95, 'OUT', 'Beban Listrik/Telepon lawan Beban Operasional'),
(1070, 103, 95, 'OUT', 'Beban Gaji lawan Beban Operasional'),
(1071, 104, 95, 'OUT', 'Beban Sewa lawan Beban Operasional'),
(1072, 105, 95, 'OUT', 'Beban Asuransi lawan Beban Operasional'),
(1073, 49, 114, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Bangunan'),
(1074, 49, 115, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Kendaraan'),
(1075, 49, 116, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Peralatan'),
(1076, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(1077, 51, 34, 'OUT', 'Beban Bunga lawan Utang Bank Jangka Pendek'),
(1078, 52, 117, 'OUT', 'Beban Pajak lawan Utang Pajak'),
(1079, 46, 41, 'OUT', 'Beban Atas Pendapatan Lain lawan Pendapatan Bunga'),
(1080, 46, 42, 'OUT', 'Beban Atas Pendapatan Lain lawan Pendapatan Usaha Lain'),
(1081, 39, 17, 'IN', 'Pendapatan Penjualan lawan Kas / Bank / Dompet Digital'),
(1082, 40, 17, 'IN', 'Penjualan Jasa lawan Kas / Bank / Dompet Digital'),
(1083, 41, 17, 'IN', 'Pendapatan Bunga lawan Kas / Bank / Dompet Digital'),
(1084, 42, 17, 'IN', 'Pendapatan Usaha Lain lawan Kas / Bank / Dompet Digital'),
(1085, 28, 17, 'IN', 'Pendapatan Yang Akan Diterima lawan Kas / Bank / Dompet Digital'),
(1086, 43, 17, 'OUT', 'Beban Pembelian lawan Kas / Bank / Dompet Digital'),
(1087, 44, 17, 'OUT', 'Diskon Pembelian lawan Kas / Bank / Dompet Digital'),
(1088, 45, 17, 'OUT', 'Retur Pembelian lawan Kas / Bank / Dompet Digital'),
(1089, 46, 17, 'OUT', 'Beban Atas Pendapatan Lain lawan Kas / Bank / Dompet Digital'),
(1090, 47, 17, 'OUT', 'Beban Administrasi & Umum lawan Kas / Bank / Dompet Digital'),
(1091, 48, 17, 'OUT', 'Beban Iklan & Promosi lawan Kas / Bank / Dompet Digital'),
(1092, 49, 114, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Bangunan'),
(1093, 49, 115, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Kendaraan'),
(1094, 49, 116, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Peralatan'),
(1095, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(1096, 51, 34, 'OUT', 'Beban Bunga lawan Utang Bank Jangka Pendek'),
(1097, 52, 117, 'OUT', 'Beban Pajak lawan Utang Pajak'),
(1098, 46, 41, 'OUT', 'Beban atas Pendapatan Lain lawan Pendapatan Bunga'),
(1099, 46, 42, 'OUT', 'Beban atas Pendapatan Lain lawan Pendapatan Usaha Lain'),
(1100, 102, 17, 'OUT', 'Beban Listrik/Telepon lawan Kas dan Setara Kas'),
(1101, 103, 17, 'OUT', 'Beban Gaji lawan Kas dan Setara Kas'),
(1102, 104, 17, 'OUT', 'Beban Sewa lawan Kas dan Setara Kas'),
(1103, 105, 17, 'OUT', 'Beban Asuransi lawan Kas dan Setara Kas'),
(1104, 43, 19, 'OUT', 'Beban Pembelian lawan Bank'),
(1105, 43, 18, 'OUT', 'Beban Pembelian lawan Dompet Digital'),
(1106, 44, 19, 'IN', 'Diskon Pembelian lawan Bank'),
(1107, 44, 18, 'IN', 'Diskon Pembelian lawan Dompet Digital'),
(1108, 45, 19, 'IN', 'Retur Pembelian lawan Bank'),
(1109, 45, 18, 'IN', 'Retur Pembelian lawan Dompet Digital'),
(1110, 40, 18, 'IN', 'Penjualan Jasa lawan Dompet Digital'),
(1111, 41, 19, 'IN', 'Pendapatan Bunga lawan Bank'),
(1112, 41, 18, 'IN', 'Pendapatan Bunga lawan Dompet Digital'),
(1113, 42, 19, 'IN', 'Pendapatan Usaha Lain lawan Bank'),
(1114, 42, 18, 'IN', 'Pendapatan Usaha Lain lawan Dompet Digital'),
(1115, 46, 41, 'OUT', 'Beban atas Pendapatan Lain lawan Pendapatan Bunga'),
(1116, 46, 42, 'OUT', 'Beban atas Pendapatan Lain lawan Pendapatan Usaha Lain'),
(1117, 49, 114, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Bangunan'),
(1118, 49, 115, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Kendaraan'),
(1119, 49, 116, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Peralatan'),
(1120, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(1121, 51, 34, 'OUT', 'Beban Bunga lawan Utang Bank Jangka Pendek'),
(1122, 52, 117, 'OUT', 'Beban Pajak lawan Utang Pajak'),
(1123, 47, 32, 'OUT', 'Beban Administrasi & Umum lawan Utang Usaha'),
(1124, 47, 33, 'OUT', 'Beban Administrasi & Umum lawan Utang Lain'),
(1125, 48, 32, 'OUT', 'Beban Iklan & Promosi lawan Utang Usaha'),
(1126, 48, 33, 'OUT', 'Beban Iklan & Promosi lawan Utang Lain'),
(1127, 99, 17, 'OUT', 'Beban Dibayar Dimuka / Uang Muka lawan Kas dan Setara Kas'),
(1128, 102, 17, 'OUT', 'Beban Listrik/Telepon lawan Kas dan Setara Kas'),
(1129, 103, 17, 'OUT', 'Beban Gaji lawan Kas dan Setara Kas'),
(1130, 104, 17, 'OUT', 'Beban Sewa lawan Kas dan Setara Kas'),
(1131, 105, 17, 'OUT', 'Beban Asuransi lawan Kas dan Setara Kas'),
(1132, 49, 114, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Bangunan'),
(1133, 49, 115, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Kendaraan'),
(1134, 49, 116, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Peralatan'),
(1135, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(1136, 51, 34, 'OUT', 'Beban Bunga lawan Utang Bank Jangka Pendek'),
(1137, 52, 117, 'OUT', 'Beban Pajak lawan Utang Pajak'),
(1138, 46, 41, 'OUT', 'Beban atas Pendapatan Lain lawan Pendapatan Bunga'),
(1139, 46, 42, 'OUT', 'Beban atas Pendapatan Lain lawan Pendapatan Usaha Lain'),
(1140, 21, 19, 'IN', 'Piutang Usaha lawan Bank'),
(1141, 21, 18, 'IN', 'Piutang Usaha lawan Dompet Digital'),
(1142, 22, 19, 'IN', 'Piutang Pendapatan Lain lawan Bank'),
(1143, 22, 18, 'IN', 'Piutang Pendapatan Lain lawan Dompet Digital'),
(1144, 25, 19, 'IN', 'Piutang Pendapatan lawan Bank'),
(1145, 25, 18, 'IN', 'Piutang Pendapatan lawan Dompet Digital'),
(1146, 28, 19, 'IN', 'Pendapatan Yang Akan Diterima lawan Bank'),
(1147, 28, 18, 'IN', 'Pendapatan Yang Akan Diterima lawan Dompet Digital'),
(1148, 20, 19, 'OUT', 'Barang Dalam Proses lawan Bank'),
(1149, 20, 18, 'OUT', 'Barang Dalam Proses lawan Dompet Digital'),
(1150, 23, 19, 'OUT', 'Bahan Baku lawan Bank'),
(1151, 23, 18, 'OUT', 'Bahan Baku lawan Dompet Digital'),
(1152, 24, 19, 'OUT', 'Persediaan Barang lawan Bank'),
(1153, 24, 18, 'OUT', 'Persediaan Barang lawan Dompet Digital'),
(1154, 30, 19, 'OUT', 'Harta Tetap lawan Bank'),
(1155, 30, 18, 'OUT', 'Harta Tetap lawan Dompet Digital'),
(1156, 31, 30, 'OUT', 'Akumulasi Penyusutan Harta Tetap lawan Harta Tetap'),
(1157, 32, 19, 'OUT', 'Utang Usaha lawan Bank'),
(1158, 32, 18, 'OUT', 'Utang Usaha lawan Dompet Digital'),
(1159, 33, 19, 'OUT', 'Utang Lain lawan Bank'),
(1160, 33, 18, 'OUT', 'Utang Lain lawan Dompet Digital'),
(1161, 34, 19, 'OUT', 'Utang Bank Jangka Pendek lawan Bank'),
(1162, 34, 18, 'OUT', 'Utang Bank Jangka Pendek lawan Dompet Digital'),
(1163, 35, 19, 'OUT', 'Biaya Masih Harus Dibayar / Beban Akrual lawan Bank'),
(1164, 35, 18, 'OUT', 'Biaya Masih Harus Dibayar / Beban Akrual lawan Dompet Digital'),
(1165, 36, 19, 'OUT', 'Pinjaman Jangka Panjang lawan Bank'),
(1166, 36, 18, 'OUT', 'Pinjaman Jangka Panjang lawan Dompet Digital'),
(1167, 37, 19, 'IN', 'Modal Disetor masuk ke Bank'),
(1168, 37, 18, 'IN', 'Modal Disetor masuk ke Dompet Digital'),
(1169, 38, 39, 'IN', 'Laba Tahun Berjalan lawan Pendapatan Penjualan'),
(1170, 38, 40, 'IN', 'Laba Tahun Berjalan lawan Penjualan Jasa'),
(1171, 38, 41, 'IN', 'Laba Tahun Berjalan lawan Pendapatan Bunga'),
(1172, 38, 42, 'IN', 'Laba Tahun Berjalan lawan Pendapatan Usaha Lain'),
(1173, 118, 19, 'OUT', 'Prive / Pengambilan Pribadi lawan Bank'),
(1174, 118, 18, 'OUT', 'Prive / Pengambilan Pribadi lawan Dompet Digital'),
(1175, 39, 19, 'IN', 'Pendapatan Penjualan masuk Bank'),
(1176, 39, 18, 'IN', 'Pendapatan Penjualan masuk Dompet Digital'),
(1177, 40, 19, 'IN', 'Penjualan Jasa masuk Bank'),
(1178, 40, 18, 'IN', 'Penjualan Jasa masuk Dompet Digital'),
(1179, 41, 19, 'IN', 'Pendapatan Bunga masuk Bank'),
(1180, 41, 18, 'IN', 'Pendapatan Bunga masuk Dompet Digital'),
(1181, 42, 19, 'IN', 'Pendapatan Usaha Lain masuk Bank'),
(1182, 42, 18, 'IN', 'Pendapatan Usaha Lain masuk Dompet Digital'),
(1183, 43, 19, 'OUT', 'Beban Pembelian bayar Bank'),
(1184, 43, 18, 'OUT', 'Beban Pembelian bayar Dompet Digital'),
(1185, 44, 19, 'OUT', 'Diskon Pembelian bayar Bank'),
(1186, 44, 18, 'OUT', 'Diskon Pembelian bayar Dompet Digital'),
(1187, 45, 19, 'OUT', 'Retur Pembelian bayar Bank'),
(1188, 45, 18, 'OUT', 'Retur Pembelian bayar Dompet Digital'),
(1189, 47, 19, 'OUT', 'Beban Administrasi & Umum bayar Bank'),
(1190, 47, 18, 'OUT', 'Beban Administrasi & Umum bayar Dompet Digital'),
(1191, 48, 19, 'OUT', 'Beban Iklan & Promosi bayar Bank'),
(1192, 48, 18, 'OUT', 'Beban Iklan & Promosi bayar Dompet Digital'),
(1193, 102, 19, 'OUT', 'Beban Listrik/Telepon bayar Bank'),
(1194, 102, 18, 'OUT', 'Beban Listrik/Telepon bayar Dompet Digital'),
(1195, 103, 19, 'OUT', 'Beban Gaji bayar Bank'),
(1196, 103, 18, 'OUT', 'Beban Gaji bayar Dompet Digital'),
(1197, 104, 19, 'OUT', 'Beban Sewa bayar Bank'),
(1198, 104, 18, 'OUT', 'Beban Sewa bayar Dompet Digital'),
(1199, 105, 19, 'OUT', 'Beban Asuransi bayar Bank'),
(1200, 105, 18, 'OUT', 'Beban Asuransi bayar Dompet Digital'),
(1201, 49, 114, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Bangunan'),
(1202, 49, 115, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Kendaraan'),
(1203, 49, 116, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Peralatan'),
(1204, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(1205, 51, 34, 'OUT', 'Beban Bunga lawan Utang Bank Jangka Pendek'),
(1206, 52, 117, 'OUT', 'Beban Pajak lawan Utang Pajak'),
(1207, 46, 41, 'OUT', 'Beban atas Pendapatan Lain lawan Pendapatan Bunga'),
(1208, 46, 42, 'OUT', 'Beban atas Pendapatan Lain lawan Pendapatan Usaha Lain'),
(1209, 43, 19, 'OUT', 'Beban Pembelian lawan Bank'),
(1210, 43, 18, 'OUT', 'Beban Pembelian lawan Dompet Digital'),
(1211, 44, 19, 'OUT', 'Diskon Pembelian lawan Bank'),
(1212, 44, 18, 'OUT', 'Diskon Pembelian lawan Dompet Digital'),
(1213, 45, 19, 'OUT', 'Retur Pembelian lawan Bank'),
(1214, 45, 18, 'OUT', 'Retur Pembelian lawan Dompet Digital'),
(1215, 46, 19, 'OUT', 'Beban Atas Pendapatan Lain lawan Bank'),
(1216, 46, 18, 'OUT', 'Beban Atas Pendapatan Lain lawan Dompet Digital'),
(1217, 47, 19, 'OUT', 'Beban Administrasi & Umum lawan Bank'),
(1218, 47, 18, 'OUT', 'Beban Administrasi & Umum lawan Dompet Digital'),
(1219, 48, 19, 'OUT', 'Beban Iklan & Promosi lawan Bank'),
(1220, 48, 18, 'OUT', 'Beban Iklan & Promosi lawan Dompet Digital'),
(1221, 49, 114, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Bangunan'),
(1222, 49, 115, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Kendaraan'),
(1223, 49, 116, 'OUT', 'Beban Penyusutan lawan Akumulasi Penyusutan Peralatan'),
(1224, 50, 26, 'OUT', 'Beban Piutang Tak Tertagih lawan Cadangan Kerugian Piutang'),
(1225, 51, 34, 'OUT', 'Beban Bunga lawan Utang Bank Jangka Pendek'),
(1226, 52, 117, 'OUT', 'Beban Pajak lawan Utang Pajak'),
(1227, 46, 41, 'OUT', 'Beban atas Pendapatan Lain lawan Pendapatan Bunga'),
(1228, 46, 42, 'OUT', 'Beban atas Pendapatan Lain lawan Pendapatan Usaha Lain');

-- --------------------------------------------------------

--
-- Table structure for table `finance_account_subtypes`
--

CREATE TABLE `finance_account_subtypes` (
  `id` int UNSIGNED NOT NULL,
  `type_id` int UNSIGNED NOT NULL,
  `code` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `finance_account_subtypes`
--

INSERT INTO `finance_account_subtypes` (`id`, `type_id`, `code`, `name`) VALUES
(1, 1, 'current', 'Aset Lancar'),
(2, 1, 'fixed', 'Aset Tetap'),
(3, 1, 'investment', 'Investasi'),
(4, 2, 'short_term', 'Kewajiban Jangka Pendek'),
(5, 2, 'long_term', 'Kewajiban Jangka Panjang'),
(6, 4, 'operational', 'Pendapatan Operasional'),
(7, 4, 'non_operational', 'Pendapatan Non-Operasional'),
(8, 5, 'operational', 'Beban Operasional'),
(9, 5, 'non_operational', 'Beban Non-Operasional'),
(10, 1, 'intangible', 'Aset Tidak Berwujud'),
(11, 5, 'sales', 'Beban Penjualan');

-- --------------------------------------------------------

--
-- Table structure for table `finance_account_types`
--

CREATE TABLE `finance_account_types` (
  `id` int UNSIGNED NOT NULL,
  `code` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `finance_account_types`
--

INSERT INTO `finance_account_types` (`id`, `code`, `name`) VALUES
(1, 'asset', 'Aset'),
(2, 'liability', 'Kewajiban'),
(3, 'equity', 'Ekuitas'),
(4, 'revenue', 'Pendapatan'),
(5, 'expense', 'Beban');

-- --------------------------------------------------------

--
-- Table structure for table `finance_bank_accounts`
--

CREATE TABLE `finance_bank_accounts` (
  `id` int NOT NULL,
  `coa_id` int NOT NULL,
  `bank_code` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `bank_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `account_number` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `account_holder` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `bank_type` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `finance_bank_accounts`
--

INSERT INTO `finance_bank_accounts` (`id`, `coa_id`, `bank_code`, `bank_name`, `account_number`, `account_holder`, `bank_type`, `is_active`, `created_at`, `updated_at`) VALUES
(5, 18, '001', 'OVO', '081234567890', 'PT Contoh', 'wallet', 1, NULL, '2025-09-11 17:16:56'),
(6, 18, '002', 'GoPay', '081987654321', 'PT Contoh', 'wallet', 1, NULL, NULL),
(7, 18, '003', 'DANA', '081223344556', 'PT Contoh', 'wallet', 1, NULL, NULL),
(8, 19, '001', 'Bank BRI', '9876543210', 'PT Contoh', 'bank', 1, NULL, '2025-09-11 14:41:07'),
(9, 19, '002', 'Bank BCA', '1234567890', 'PT Contoh', 'bank', 1, NULL, NULL),
(10, 19, '003', 'Bank Mandiri', '5678901234', 'PT Contoh', 'bank', 1, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `finance_entity_types`
--

CREATE TABLE `finance_entity_types` (
  `id` int NOT NULL,
  `code` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `finance_entity_types`
--

INSERT INTO `finance_entity_types` (`id`, `code`, `name`) VALUES
(1, 'cash', 'Kas'),
(2, 'wallet', 'Dompet Digital'),
(3, 'bank', 'Bank'),
(4, 'employee', 'Karyawan'),
(5, 'tax', 'Otoritas pajak'),
(6, 'supplier', 'Pemasok / Supplier'),
(7, 'customer', 'Pelanggan / Customer'),
(8, 'distributor', 'Distributor'),
(9, 'product', 'Produk'),
(10, '900', 'Uang Muka'),
(11, '910', 'Biaya Dibayar Dimuka'),
(12, '920', 'Pajak'),
(13, '930', 'Proyek'),
(14, '940', 'Departemen'),
(15, '950', 'Produk'),
(16, '960', 'Jasa'),
(23, 'service', 'Jasa / Service'),
(24, 'project', 'Proyek'),
(25, 'department', 'Departemen');

-- --------------------------------------------------------

--
-- Table structure for table `goods_receipts`
--

CREATE TABLE `goods_receipts` (
  `id` bigint UNSIGNED NOT NULL,
  `receipt_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `purchase_order_id` bigint UNSIGNED DEFAULT NULL,
  `supplier_id` bigint UNSIGNED NOT NULL,
  `received_date` date NOT NULL,
  `supplier_delivery_number` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `location_id` bigint UNSIGNED NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` bigint UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `goods_receipts`
--

INSERT INTO `goods_receipts` (`id`, `receipt_number`, `purchase_order_id`, `supplier_id`, `received_date`, `supplier_delivery_number`, `status`, `notes`, `created_by`, `updated_by`, `created_at`, `updated_at`, `organization_id`, `organization_unit_id`, `location_id`, `deleted_at`, `deleted_by`) VALUES
(12, 'GR-CABMAJ-20261211-000001', 8, 3, '2026-12-11', 'SJ-001', 'posted', 'baru 10', 1, 1, '2026-12-11 03:39:41', '2026-12-11 03:40:05', 2, 3, 1, NULL, NULL),
(13, 'GR-CABMAJ-20261211-000002', 8, 3, '2026-12-11', 'SJ-0213', 'posted', NULL, 1, 1, '2026-12-11 04:04:18', '2026-12-11 04:04:44', 2, 3, 1, NULL, NULL),
(14, 'GR-CABMAJ-20261211-000003', 8, 3, '2026-12-11', 'SJ-0023', 'draft', NULL, 1, 1, '2026-12-11 04:05:07', '2026-12-11 04:05:07', 2, 3, 1, NULL, NULL),
(15, 'GR-CABMAJ-20261213-000001', 8, 3, '2026-12-13', 'AAasas', 'posted', NULL, 1, 1, '2026-12-13 00:48:52', '2026-12-13 00:57:05', 2, 3, 1, NULL, NULL),
(16, 'GR-CABMAJ-20261213-000002', 11, 2, '2026-12-13', NULL, 'posted', NULL, 1, 1, '2026-12-13 05:52:38', '2026-12-13 10:59:38', 2, 3, 1, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `goods_receipt_items`
--

CREATE TABLE `goods_receipt_items` (
  `id` bigint UNSIGNED NOT NULL,
  `goods_receipt_id` bigint UNSIGNED NOT NULL,
  `purchase_order_item_id` bigint UNSIGNED DEFAULT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `quantity_received` decimal(16,3) NOT NULL DEFAULT '0.000',
  `unit_id` bigint UNSIGNED NOT NULL,
  `conversion_factor` decimal(18,6) NOT NULL DEFAULT '1.000000',
  `quantity_base` decimal(18,3) GENERATED ALWAYS AS (round((`quantity_received` * `conversion_factor`),3)) STORED,
  `batch_number` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expired_at` date DEFAULT NULL,
  `unit_cost` decimal(16,2) NOT NULL DEFAULT '0.00',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

--
-- Dumping data for table `goods_receipt_items`
--

INSERT INTO `goods_receipt_items` (`id`, `goods_receipt_id`, `purchase_order_item_id`, `product_id`, `quantity_received`, `unit_id`, `conversion_factor`, `batch_number`, `expired_at`, `unit_cost`, `notes`, `created_at`, `updated_at`) VALUES
(30, 12, 30, 19, 10.000, 3, 1.000000, NULL, NULL, 700.00, NULL, '2026-12-11 03:39:41', '2026-12-11 03:39:41'),
(31, 13, 30, 19, 7.000, 3, 1.000000, NULL, NULL, 700.00, NULL, '2026-12-11 04:04:18', '2026-12-11 04:04:18'),
(32, 14, 30, 19, 2.000, 3, 1.000000, NULL, NULL, 700.00, NULL, '2026-12-11 04:05:07', '2026-12-11 04:05:07'),
(33, 15, 30, 19, 1.000, 3, 1.000000, NULL, NULL, 700.00, NULL, '2026-12-13 00:48:52', '2026-12-13 00:48:52'),
(34, 16, 33, 23, 2.000, 3, 1.000000, NULL, NULL, 800.00, NULL, '2026-12-13 05:52:38', '2026-12-13 05:52:38');

-- --------------------------------------------------------

--
-- Table structure for table `inventory_balances`
--

CREATE TABLE `inventory_balances` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `location_id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `batch_id` bigint UNSIGNED DEFAULT NULL,
  `batch_key` bigint UNSIGNED GENERATED ALWAYS AS (coalesce(`batch_id`,0)) STORED,
  `quantity_on_hand` decimal(18,3) NOT NULL DEFAULT '0.000',
  `quantity_reserved` decimal(18,3) NOT NULL DEFAULT '0.000',
  `quantity_available` decimal(18,3) NOT NULL DEFAULT '0.000',
  `unit_cost` decimal(18,6) NOT NULL DEFAULT '0.000000',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

--
-- Dumping data for table `inventory_balances`
--

INSERT INTO `inventory_balances` (`id`, `organization_id`, `organization_unit_id`, `location_id`, `product_id`, `batch_id`, `quantity_on_hand`, `quantity_reserved`, `quantity_available`, `unit_cost`, `created_at`, `updated_at`) VALUES
(1, 2, 3, 1, 19, 48, 10.000, 0.000, 10.000, 700.000000, '2026-12-11 03:40:05', '2026-12-11 03:40:05'),
(2, 2, 3, 1, 19, 49, 6.000, 0.000, 6.000, 700.000000, '2026-12-11 04:04:44', '2026-12-13 01:36:44'),
(3, 2, 3, 1, 19, 55, 0.000, 0.000, 0.000, 700.000000, '2026-12-13 00:57:05', '2026-12-13 01:16:23'),
(4, 2, 3, 2, 19, 55, 1.000, 0.000, 1.000, 700.000000, '2026-12-13 01:16:23', '2026-12-13 01:16:23'),
(5, 2, 3, 2, 19, 49, 1.000, 0.000, 1.000, 700.000000, '2026-12-13 01:36:44', '2026-12-13 01:36:44'),
(6, 2, 3, 1, 23, 56, 2.000, 0.000, 2.000, 800.000000, '2026-12-13 10:59:38', '2026-12-13 10:59:38');

--
-- Triggers `inventory_balances`
--
DELIMITER $$
CREATE TRIGGER `trg_ib_batch_scope` BEFORE INSERT ON `inventory_balances` FOR EACH ROW CALL sp_assert_batch_scope(NEW.batch_id, NEW.organization_id, NEW.organization_unit_id)
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_ib_batch_scope_upd` BEFORE UPDATE ON `inventory_balances` FOR EACH ROW BEGIN
  IF NOT (NEW.batch_id <=> OLD.batch_id) THEN
    CALL sp_assert_batch_scope(NEW.batch_id, NEW.organization_id, NEW.organization_unit_id);
  END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `inventory_layers`
--

CREATE TABLE `inventory_layers` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `location_id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `batch_id` bigint UNSIGNED DEFAULT NULL,
  `quantity_on_hand` decimal(18,3) NOT NULL DEFAULT '0.000',
  `unit_cost` decimal(18,6) NOT NULL,
  `received_at` datetime NOT NULL,
  `expired_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ;

--
-- Dumping data for table `inventory_layers`
--

INSERT INTO `inventory_layers` (`id`, `organization_id`, `organization_unit_id`, `location_id`, `product_id`, `batch_id`, `quantity_on_hand`, `unit_cost`, `received_at`, `expired_at`, `created_at`, `updated_at`) VALUES
(1, 2, 3, 1, 19, 48, 10.000, 700.000000, '2026-12-11 03:40:05', '2027-06-11 00:00:00', '2026-12-12 17:19:57', '2026-12-12 17:19:57'),
(2, 2, 3, 1, 19, 49, 6.000, 700.000000, '2026-12-11 04:04:44', '2027-05-14 00:00:00', '2026-12-12 17:19:57', '2026-12-13 01:36:44'),
(9, 2, 3, 1, 19, 55, 0.000, 700.000000, '2026-12-13 00:00:00', '2026-12-13 00:00:00', '2026-12-13 00:57:05', '2026-12-13 01:16:23'),
(10, 2, 3, 2, 19, 55, 1.000, 700.000000, '2026-12-13 00:00:00', '2026-12-13 00:00:00', '2026-12-13 01:16:23', '2026-12-13 01:16:23'),
(11, 2, 3, 2, 19, 49, 1.000, 700.000000, '2026-12-11 04:04:44', '2027-05-14 00:00:00', '2026-12-13 01:36:44', '2026-12-13 01:36:44'),
(12, 2, 3, 1, 23, 56, 2.000, 800.000000, '2026-12-13 00:00:00', NULL, '2026-12-13 10:59:38', '2026-12-13 10:59:38');

--
-- Triggers `inventory_layers`
--
DELIMITER $$
CREATE TRIGGER `trg_il_batch_scope` BEFORE INSERT ON `inventory_layers` FOR EACH ROW CALL sp_assert_batch_scope(NEW.batch_id, NEW.organization_id, NEW.organization_unit_id)
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_il_batch_scope_upd` BEFORE UPDATE ON `inventory_layers` FOR EACH ROW BEGIN
  IF NOT (NEW.batch_id <=> OLD.batch_id) THEN
    CALL sp_assert_batch_scope(NEW.batch_id, NEW.organization_id, NEW.organization_unit_id);
  END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `inventory_layer_consumptions`
--

CREATE TABLE `inventory_layer_consumptions` (
  `id` bigint UNSIGNED NOT NULL,
  `layer_id` bigint UNSIGNED NOT NULL,
  `stock_movement_id` bigint UNSIGNED NOT NULL,
  `quantity` decimal(18,3) NOT NULL,
  `unit_cost` decimal(18,6) NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `inventory_locations`
--

CREATE TABLE `inventory_locations` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `location_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `location_name` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `location_type` enum('warehouse','store','rack','transit','other') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'warehouse',
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `active_default_scope` tinyint GENERATED ALWAYS AS (if(((`is_default` = 1) and (`is_active` = 1)),1,NULL)) STORED
) ;

--
-- Dumping data for table `inventory_locations`
--

INSERT INTO `inventory_locations` (`id`, `organization_id`, `organization_unit_id`, `location_code`, `location_name`, `location_type`, `is_default`, `is_active`, `notes`, `created_at`, `updated_at`) VALUES
(1, 2, 3, 'WH-MAIN', 'Gudang Utama', 'warehouse', 1, 1, NULL, '2026-12-10 12:53:32', '2026-12-10 12:53:32'),
(2, 2, 3, 'WH-001', 'Gudang Urang', 'warehouse', 0, 1, NULL, '2026-12-13 01:15:53', '2026-12-13 01:15:53');

-- --------------------------------------------------------

--
-- Table structure for table `inventory_serials`
--

CREATE TABLE `inventory_serials` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `batch_id` bigint UNSIGNED DEFAULT NULL,
  `location_id` bigint UNSIGNED DEFAULT NULL,
  `serial_number` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('in_stock','reserved','sold','returned','defective','scrapped') COLLATE utf8mb4_unicode_ci NOT NULL,
  `warranty_until` date DEFAULT NULL,
  `unit_cost` decimal(18,6) NOT NULL DEFAULT '0.000000'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `inventory_transfers`
--

CREATE TABLE `inventory_transfers` (
  `id` bigint UNSIGNED NOT NULL,
  `transfer_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `from_location_id` bigint UNSIGNED NOT NULL,
  `to_location_id` bigint UNSIGNED NOT NULL,
  `to_organization_unit_id` bigint UNSIGNED NOT NULL,
  `transfer_date` datetime NOT NULL,
  `status` enum('draft','posted','in_transit','received','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `posted_by` bigint UNSIGNED DEFAULT NULL,
  `posted_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `received_by` bigint UNSIGNED DEFAULT NULL,
  `received_at` datetime DEFAULT NULL
) ;

--
-- Dumping data for table `inventory_transfers`
--

INSERT INTO `inventory_transfers` (`id`, `transfer_number`, `organization_id`, `organization_unit_id`, `from_location_id`, `to_location_id`, `to_organization_unit_id`, `transfer_date`, `status`, `notes`, `created_by`, `posted_by`, `posted_at`, `created_at`, `updated_at`, `received_by`, `received_at`) VALUES
(1, 'TRF-20261213-011614-561319', 2, 3, 1, 2, 3, '2026-12-13 01:16:14', 'posted', NULL, 1, 1, '2026-12-13 01:16:23', '2026-12-13 01:16:14', '2026-12-13 01:16:23', NULL, NULL),
(2, 'TRF-20261213-013643-6AD9C2', 2, 3, 1, 2, 3, '2026-12-13 01:36:43', 'posted', NULL, 1, 1, '2026-12-13 01:36:44', '2026-12-13 01:36:43', '2026-12-13 01:36:44', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `inventory_transfer_items`
--

CREATE TABLE `inventory_transfer_items` (
  `id` bigint UNSIGNED NOT NULL,
  `transfer_id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `batch_id` bigint UNSIGNED DEFAULT NULL,
  `quantity` decimal(18,3) NOT NULL,
  `unit_cost` decimal(18,6) NOT NULL DEFAULT '0.000000',
  `notes` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `batch_key` bigint UNSIGNED GENERATED ALWAYS AS (coalesce(`batch_id`,0)) STORED
) ;

--
-- Dumping data for table `inventory_transfer_items`
--

INSERT INTO `inventory_transfer_items` (`id`, `transfer_id`, `organization_id`, `organization_unit_id`, `product_id`, `batch_id`, `quantity`, `unit_cost`, `notes`, `created_at`, `updated_at`) VALUES
(1, 1, 2, 3, 19, 55, 1.000, 700.000000, NULL, '2026-12-13 01:16:14', '2026-12-13 01:16:14'),
(2, 2, 2, 3, 19, 49, 1.000, 700.000000, NULL, '2026-12-13 01:36:43', '2026-12-13 01:36:43');

-- --------------------------------------------------------

--
-- Table structure for table `inventory_transfer_item_layers`
--

CREATE TABLE `inventory_transfer_item_layers` (
  `id` bigint UNSIGNED NOT NULL,
  `transfer_item_id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `batch_id` bigint UNSIGNED DEFAULT NULL,
  `destination_batch_id` bigint UNSIGNED DEFAULT NULL COMMENT 'Diisi saat diterima; sama dengan batch_id bila batch bersama',
  `quantity` decimal(18,3) NOT NULL,
  `unit_cost` decimal(18,6) NOT NULL,
  `received_at` datetime NOT NULL,
  `expired_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL
) ;

-- --------------------------------------------------------

--
-- Table structure for table `master_code_counters`
--

CREATE TABLE `master_code_counters` (
  `entity_type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL DEFAULT '0',
  `last_number` bigint UNSIGNED NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `master_code_counters`
--

INSERT INTO `master_code_counters` (`entity_type`, `organization_id`, `last_number`, `created_at`, `updated_at`) VALUES
('customer', 2, 2, '2026-12-09 19:20:36', '2026-12-10 00:14:56'),
('supplier', 2, 2, '2026-12-09 19:20:48', '2026-12-09 23:57:32');

-- --------------------------------------------------------

--
-- Table structure for table `prescriptions`
--

CREATE TABLE `prescriptions` (
  `id` bigint UNSIGNED NOT NULL,
  `prescription_number` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `sale_id` bigint UNSIGNED DEFAULT NULL,
  `customer_id` bigint UNSIGNED DEFAULT NULL,
  `doctor_id` bigint UNSIGNED DEFAULT NULL,
  `doctor_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `doctor_sip_number` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `patient_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `patient_age` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `patient_gender` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `prescription_date` date NOT NULL,
  `status` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL
) ;

-- --------------------------------------------------------

--
-- Table structure for table `prescription_items`
--

CREATE TABLE `prescription_items` (
  `id` bigint UNSIGNED NOT NULL,
  `prescription_id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `unit_id` bigint UNSIGNED NOT NULL,
  `sale_item_id` bigint UNSIGNED DEFAULT NULL,
  `quantity` decimal(18,3) NOT NULL,
  `conversion_factor` decimal(18,6) NOT NULL DEFAULT '1.000000',
  `quantity_base` decimal(18,3) GENERATED ALWAYS AS (round((`quantity` * `conversion_factor`),3)) STORED,
  `dosage_instruction` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `usage_instruction` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `sort_order` smallint UNSIGNED NOT NULL DEFAULT '0',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

-- --------------------------------------------------------

--
-- Table structure for table `print_templates`
--

CREATE TABLE `print_templates` (
  `id` int UNSIGNED NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `paper_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `paper_config` json NOT NULL,
  `design_json` json NOT NULL,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `print_templates`
--

INSERT INTO `print_templates` (`id`, `name`, `type`, `paper_type`, `paper_config`, `design_json`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'test', 'kwitansi', '80mm', '{\"type\": \"80mm\", \"unit\": \"mm\", \"width\": 80, \"height\": 0, \"orientation\": \"portrait\"}', '{\"elements\": []}', 1, '2026-11-11 21:40:13', '2026-11-11 21:40:13');

-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED DEFAULT NULL,
  `sku` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `barcode` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category_id` bigint UNSIGNED NOT NULL,
  `unit_id` bigint UNSIGNED NOT NULL,
  `purchase_price` decimal(18,2) NOT NULL DEFAULT '0.00',
  `selling_price` decimal(18,2) NOT NULL DEFAULT '0.00',
  `description` text COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `org_scope_key` bigint UNSIGNED GENERATED ALWAYS AS (coalesce(`organization_id`,0)) STORED
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `organization_id`, `sku`, `barcode`, `name`, `category_id`, `unit_id`, `purchase_price`, `selling_price`, `description`, `is_active`, `created_by`, `updated_by`, `created_at`, `updated_at`, `deleted_at`) VALUES
(1, 2, '1234', '8889978657667', 'amsasn', 1, 3, 2000.00, 2500.00, 'anmsnas', 1, 1, 1, '2026-11-06 18:19:28', '2026-11-20 21:36:52', NULL),
(3, 2, '676766', '9090', 'Kombantrin', 1, 3, 2.00, 3.00, 'kklsd12345', 1, 1, 1, '2026-11-06 18:28:12', '2026-11-14 23:21:19', NULL),
(4, 2, '1221', '1221', 'Vitacimin', 2, 2, 4999.90, 7500.00, 'lalalalala', 1, 1, 1, '2026-11-14 23:15:50', '2026-11-14 23:21:46', NULL),
(5, 2, '122122', '122123', 'Vitacimin 2', 2, 2, 4999.90, 7500.00, 'lalalalala', 1, 1, 1, '2026-11-14 23:15:50', '2026-11-20 21:36:35', NULL),
(6, 2, '22222', '22222', 'Rokok', 5, 2, 10000.00, 12500.00, 'nmxz', 1, 1, 1, '2026-11-19 06:32:58', '2026-11-19 06:32:58', NULL),
(7, 2, 'PCT-500', '8991234567890', 'Paracetamol 500mg', 1, 2, 2000.00, 2500.00, NULL, 1, 1, NULL, '2026-11-20 19:12:10', NULL, NULL),
(8, 2, 'SKU-008', '8990000000008', 'Amoxicillin 500mg', 2, 3, 1500.00, 2000.00, 'Antibiotik', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(9, 2, 'SKU-009', '8990000000009', 'Ibuprofen 400mg', 1, 3, 1200.00, 1800.00, 'NSAID', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(10, 2, 'SKU-010', '8990000000010', 'Cetirizine 10mg', 5, 3, 800.00, 1200.00, 'Antihistamin', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(11, 2, 'SKU-011', '8990000000011', 'Omeprazole 20mg', 2, 3, 2000.00, 3000.00, 'PPI', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(12, 2, 'SKU-012', '8990000000012', 'Vitamin C 500mg', 4, 3, 500.00, 1000.00, 'Suplemen', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(13, 2, 'SKU-013', '8990000000013', 'Vitamin D3 1000IU', 4, 3, 1500.00, 2500.00, 'Suplemen', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(14, 2, 'SKU-014', '8990000000014', 'Antasida DOEN', 1, 3, 300.00, 500.00, 'Antasida', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(15, 2, 'SKU-015', '8990000000015', 'Dexamethasone 0.5mg', 2, 3, 400.00, 800.00, 'Kortikosteroid', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(16, 2, 'SKU-016', '8990000000016', 'Salbutamol Inhaler', 2, 2, 15000.00, 20000.00, 'Bronkodilator', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(17, 2, 'SKU-017', '8990000000017', 'Betadine Solution 30ml', 5, 2, 8000.00, 12000.00, 'Antiseptik', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(18, 2, 'SKU-018', '8990000000018', 'Paracetamol Sirup 60ml', 1, 2, 6000.00, 9000.00, 'Analgesik Sirup', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(19, 2, 'SKU-019', '8990000000019', 'Ambroxol 30mg', 2, 3, 700.00, 1200.00, 'Mukolitik', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(20, 2, 'SKU-020', '8990000000020', 'Loratadine 10mg', 5, 3, 900.00, 1500.00, 'Antihistamin', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(21, 2, 'SKU-021', '8990000000021', 'Metformin 500mg', 2, 3, 500.00, 1000.00, 'Antidiabetik', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(22, 2, 'SKU-022', '8990000000022', 'Amlodipine 5mg', 2, 3, 600.00, 1100.00, 'Antihipertensi', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(23, 2, 'SKU-OBT-001', '8990000000023', 'Simvastatin 20mg', 2, 3, 800.00, 1500.00, 'Statin', 1, 1, 1, '2026-11-20 23:50:42', '2026-12-02 04:05:34', NULL),
(24, 2, 'SKU-024', '8990000000024', 'Ranitidine 150mg', 2, 3, 700.00, 1300.00, 'H2 Blocker', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(25, 2, 'SKU-025', '8990000000025', 'Tolak Angin Cair', 4, 2, 2500.00, 4000.00, 'Herbal', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(26, 2, 'SKU-026', '8990000000026', 'Minyak Kayu Putih 30ml', 4, 2, 10000.00, 15000.00, 'Herbal', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(27, 2, 'SKU-027', '8990000000027', 'Hansaplast 10s', 5, 5, 5000.00, 8000.00, 'Plester', 1, 1, 1, '2026-11-20 23:50:42', '2026-11-20 23:50:42', NULL),
(28, 2, 'PHA-OBT-001', '123456789', 'OBH Combi', 1, 5, 0.00, 0.00, NULL, 1, 1, 1, '2026-12-02 07:52:45', '2026-12-02 07:52:45', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `product_attributes`
--

CREATE TABLE `product_attributes` (
  `id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `attr_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `attr_group` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `title` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `severity` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `value_num` decimal(18,3) DEFAULT NULL,
  `value_num_2` decimal(18,3) DEFAULT NULL,
  `value_json` json DEFAULT NULL,
  `ref_id` bigint UNSIGNED DEFAULT NULL,
  `ref_type` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` smallint UNSIGNED NOT NULL DEFAULT '0',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `product_attributes`
--

INSERT INTO `product_attributes` (`id`, `product_id`, `attr_type`, `attr_group`, `title`, `content`, `severity`, `value_num`, `value_num_2`, `value_json`, `ref_id`, `ref_type`, `is_primary`, `is_active`, `sort_order`, `created_by`, `created_at`, `updated_at`) VALUES
(12, 1, 'ingredient', NULL, '500 mg', NULL, NULL, NULL, NULL, NULL, 1, 'active_ingredients', 0, 1, 1, 1, '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(13, 1, 'interaction', NULL, 'Paracetamol + Warfarin', 'Risiko peningkatan INR dan perdarahan', 'major', NULL, NULL, '{\"management\": \"Monitor INR, sesuaikan dosis warfarin\"}', 3, 'active_ingredients', 0, 1, 1, 1, '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(14, 1, 'cert', 'halal', 'ID00110000234567', 'LPPOM MUI', NULL, NULL, NULL, '{\"doc_url\": \"/docs/halal-paracetamol.pdf\", \"issued_at\": \"2025-01-01\", \"expired_at\": \"2027-01-01\"}', NULL, NULL, 0, 1, 1, 1, '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(15, 1, 'cert', 'gmp', 'CPOB-2024-001', 'BPOM', NULL, NULL, NULL, '{\"issued_at\": \"2024-06-01\", \"expired_at\": \"2029-06-01\"}', NULL, NULL, 0, 1, 2, 1, '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(16, 1, 'recall', NULL, 'REC-2026-001', 'Kontaminasi mikroba pada batch tertentu', 'class_ii', NULL, NULL, '{\"status\": \"active\", \"batch_id\": 2, \"recalled_at\": \"2026-11-15\"}', NULL, NULL, 0, 1, 1, 1, '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(17, 1, 'distributor', NULL, 'DIST-PCT-001', NULL, NULL, NULL, NULL, NULL, 1, 'suppliers', 1, 1, 1, 1, '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(18, 3, 'unit', NULL, 'Tablet', NULL, NULL, 1.000, 3.000, NULL, 3, 'units', 1, 1, 1, 1, '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(19, 3, 'info', 'indication', NULL, 'Infeksi saluran kemih', NULL, NULL, NULL, NULL, NULL, NULL, 0, 1, 1, 1, '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(20, 3, 'info', 'dosage_rule', 'Dewasa', '1 tablet 2x sehari', NULL, NULL, NULL, NULL, NULL, NULL, 0, 1, 1, 1, '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(21, 3, 'info', 'side_effect', NULL, 'Mual, pusing', 'mild', NULL, NULL, NULL, NULL, NULL, 0, 1, 1, 1, '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(22, 3, 'ingredient', NULL, '1000 mg', NULL, NULL, NULL, NULL, NULL, 2, 'active_ingredients', 0, 1, 1, 1, '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(23, 3, 'cert', 'bpom', '123BPOM', 'BPOM', NULL, NULL, NULL, '{\"issued_at\": \"2024-01-01\", \"expired_at\": \"2029-01-01\"}', NULL, NULL, 0, 1, 1, 1, '2026-11-20 10:00:00', '2026-11-20 10:00:00'),
(24, 1, 'unit', NULL, 'tablet', NULL, NULL, 1.000, NULL, NULL, NULL, 'units', 1, 1, 1, 1, '2026-11-20 21:36:52', '2026-11-20 21:36:52'),
(25, 1, 'unit', NULL, 'strip', NULL, NULL, 10.000, NULL, NULL, NULL, 'units', 0, 1, 2, 1, '2026-11-20 21:36:52', '2026-11-20 21:36:52'),
(26, 1, 'unit', NULL, 'box', NULL, NULL, 100.000, NULL, NULL, NULL, 'units', 0, 1, 3, 1, '2026-11-20 21:36:52', '2026-11-20 21:36:52'),
(27, 1, 'image', NULL, NULL, NULL, NULL, NULL, NULL, '{\"url\": \"https://cakra.test\"}', NULL, NULL, 1, 1, 1, 1, '2026-11-20 21:36:52', '2026-11-20 21:36:52'),
(28, 1, 'info', 'indication', NULL, 'Demam, nyeri ringan hingga sedang', NULL, NULL, NULL, NULL, NULL, NULL, 0, 1, 1, 1, '2026-11-20 21:36:52', '2026-11-20 21:36:52'),
(29, 1, 'info', 'dosage_rule', 'Dewasa', '1 tablet 3x sehari setelah makan', NULL, NULL, NULL, NULL, NULL, NULL, 0, 1, 2, 1, '2026-11-20 21:36:52', '2026-11-20 21:36:52'),
(30, 1, 'info', 'side_effect', NULL, 'Mual, ruam kulit, gangguan hati (jarang)', NULL, NULL, NULL, NULL, NULL, NULL, 0, 1, 3, 1, '2026-11-20 21:36:52', '2026-11-20 21:36:52'),
(31, 1, 'info', 'contraindication', NULL, 'Gagal hati berat', NULL, NULL, NULL, NULL, NULL, NULL, 0, 1, 4, 1, '2026-11-20 21:36:52', '2026-11-20 21:36:52'),
(32, 1, 'info', 'warning', 'Kehamilan', 'Konsultasikan dengan dokter sebelum digunakan', NULL, NULL, NULL, NULL, NULL, NULL, 0, 1, 5, 1, '2026-11-20 21:36:52', '2026-11-20 21:36:52'),
(33, 1, 'info', 'storage', NULL, 'Simpan di suhu ruang, jauh dari cahaya dan kelembapan', NULL, NULL, NULL, NULL, NULL, NULL, 0, 1, 6, 1, '2026-11-20 21:36:52', '2026-11-20 21:36:52'),
(34, 1, 'info', 'dosage_rule', 'Anak 6-12 tahun', '1/2 tablet 3x sehari', NULL, NULL, NULL, NULL, NULL, NULL, 0, 1, 7, 1, '2026-11-20 21:36:52', '2026-11-20 21:36:52'),
(35, 23, 'pharmacy', 'profile', 'Profil Farmasi', NULL, NULL, NULL, NULL, '{\"strength\": \"ZAAAAA\", \"max_stock\": null, \"min_stock\": 0, \"drug_class\": null, \"bpom_number\": null, \"dosage_form\": \"Krim\", \"generic_name\": \"Gnerik\", \"manufacturer\": null, \"rack_location\": null, \"active_ingredient\": \"Zaaaa\", \"requires_prescription\": 0}', NULL, NULL, 0, 1, 1, 1, '2026-11-22 23:17:24', '2026-12-02 04:05:34'),
(36, 28, 'pharmacy', 'profile', 'Profil Farmasi', NULL, NULL, NULL, NULL, '{\"strength\": null, \"max_stock\": null, \"min_stock\": 0, \"drug_class\": null, \"bpom_number\": null, \"dosage_form\": \"Kapsul\", \"generic_name\": null, \"manufacturer\": null, \"rack_location\": null, \"active_ingredient\": null, \"requires_prescription\": 0}', NULL, NULL, 0, 1, 1, 1, '2026-12-02 07:52:45', '2026-12-02 07:52:45');

-- --------------------------------------------------------

--
-- Table structure for table `product_batches`
--

CREATE TABLE `product_batches` (
  `id` bigint UNSIGNED NOT NULL,
  `lot_code` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `goods_receipt_item_id` bigint UNSIGNED DEFAULT NULL,
  `source_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'goods_receipt',
  `source_id` bigint UNSIGNED DEFAULT NULL,
  `source_line_id` bigint UNSIGNED DEFAULT NULL,
  `source_batch_id` bigint UNSIGNED DEFAULT NULL,
  `batch_number` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `serial_number` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expired_at` date DEFAULT NULL,
  `received_quantity` decimal(18,3) NOT NULL DEFAULT '0.000',
  `quantity_remaining` decimal(18,3) NOT NULL DEFAULT '0.000',
  `unit_cost` decimal(18,6) NOT NULL DEFAULT '0.000000',
  `status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'available',
  `status_before_recall` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED DEFAULT NULL COMMENT 'NULL = batch bersama seluruh unit dalam organisasi',
  `expiry_sort` date GENERATED ALWAYS AS (coalesce(`expired_at`,_utf8mb4'9999-12-31')) STORED
) ;

--
-- Dumping data for table `product_batches`
--

INSERT INTO `product_batches` (`id`, `lot_code`, `product_id`, `goods_receipt_item_id`, `source_type`, `source_id`, `source_line_id`, `source_batch_id`, `batch_number`, `serial_number`, `expired_at`, `received_quantity`, `quantity_remaining`, `unit_cost`, `status`, `status_before_recall`, `created_at`, `updated_at`, `organization_id`, `organization_unit_id`) VALUES
(48, 'LOT-20261211-6374D82828', 19, 30, 'goods_receipt', 12, 30, NULL, 'BATCH-001', NULL, '2027-06-11', 10.000, 10.000, 700.000000, 'available', NULL, '2026-12-11 03:40:05', '2026-12-11 03:40:05', 2, 3),
(49, 'LOT-20261211-CF973863E9', 19, 31, 'goods_receipt', 13, 31, NULL, 'BATCH-001', NULL, '2027-05-14', 7.000, 7.000, 700.000000, 'available', NULL, '2026-12-11 04:04:44', '2026-12-11 04:04:44', 2, 3),
(55, 'LOT-20261213-8D70DB1B16', 19, 33, 'goods_receipt', 15, 33, NULL, '1211A', NULL, '2026-12-13', 1.000, 1.000, 700.000000, 'available', NULL, '2026-12-13 00:57:05', '2026-12-13 00:57:05', 2, 3),
(56, 'LOT-20261213-8271A84555', 23, 34, 'goods_receipt', 16, 34, NULL, NULL, NULL, NULL, 2.000, 2.000, 800.000000, 'available', NULL, '2026-12-13 10:59:38', '2026-12-13 10:59:38', 2, 3);

-- --------------------------------------------------------

--
-- Table structure for table `product_dosage_forms`
--

CREATE TABLE `product_dosage_forms` (
  `id` tinyint UNSIGNED NOT NULL,
  `name` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` smallint UNSIGNED NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `product_dosage_forms`
--

INSERT INTO `product_dosage_forms` (`id`, `name`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'Tablet', 1, 1, '2026-11-14 22:34:59', '2026-11-14 22:34:59'),
(2, 'Kapsul', 2, 1, '2026-11-14 22:34:59', '2026-11-14 22:34:59'),
(3, 'Sirup', 3, 1, '2026-11-14 22:34:59', '2026-11-14 22:34:59'),
(4, 'Suspensi', 4, 1, '2026-11-14 22:34:59', '2026-11-14 22:34:59'),
(5, 'Salep', 5, 1, '2026-11-14 22:34:59', '2026-11-14 22:34:59'),
(6, 'Krim', 6, 1, '2026-11-14 22:34:59', '2026-11-14 22:34:59'),
(7, 'Tetes', 7, 1, '2026-11-14 22:34:59', '2026-11-14 22:34:59'),
(8, 'Injeksi', 8, 1, '2026-11-14 22:34:59', '2026-11-14 22:34:59'),
(9, 'Suppositoria', 9, 1, '2026-11-14 22:34:59', '2026-11-14 22:34:59'),
(10, 'Serbuk', 10, 1, '2026-11-14 22:34:59', '2026-11-14 22:34:59'),
(11, 'Gel', 11, 1, '2026-11-14 22:34:59', '2026-11-22 22:40:09'),
(12, 'Lainnya', 12, 1, '2026-11-14 22:34:59', '2026-11-14 22:34:59'),
(13, 'Lainnya 2', 0, 1, '2026-11-22 22:40:20', '2026-11-22 22:40:20');

-- --------------------------------------------------------

--
-- Table structure for table `product_drug_classes`
--

CREATE TABLE `product_drug_classes` (
  `id` tinyint UNSIGNED NOT NULL,
  `code` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` smallint UNSIGNED NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `product_drug_classes`
--

INSERT INTO `product_drug_classes` (`id`, `code`, `label`, `sort_order`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'bebas', 'Obat Bebas', 1, 1, '2026-11-14 22:34:28', '2026-11-14 22:34:28'),
(2, 'bebas_terbatas', 'Obat Bebas Terbatas', 2, 1, '2026-11-14 22:34:28', '2026-11-14 22:34:28'),
(3, 'keras', 'Obat Keras', 3, 1, '2026-11-14 22:34:28', '2026-11-14 22:34:28'),
(4, 'narkotika', 'Narkotika', 4, 1, '2026-11-14 22:34:28', '2026-11-14 22:34:28'),
(5, 'psikotropika', 'Psikotropika', 5, 1, '2026-11-14 22:34:28', '2026-11-14 22:34:28'),
(6, 'alkes', 'Alat Kesehatan', 6, 1, '2026-11-14 22:34:28', '2026-11-14 22:34:28'),
(7, 'umum', 'Umum', 7, 1, '2026-11-14 22:34:28', '2026-11-14 22:34:28');

-- --------------------------------------------------------

--
-- Table structure for table `product_inventory_settings`
--

CREATE TABLE `product_inventory_settings` (
  `product_id` bigint UNSIGNED NOT NULL,
  `tracking_method` enum('none','lot','serial') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `requires_expiry` tinyint(1) DEFAULT NULL,
  `allow_negative_stock` tinyint(1) DEFAULT NULL,
  `costing_method` enum('fifo','weighted_average') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `issue_strategy` enum('fifo','fefo','manual') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `stock_managed` tinyint(1) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

--
-- Dumping data for table `product_inventory_settings`
--

INSERT INTO `product_inventory_settings` (`product_id`, `tracking_method`, `requires_expiry`, `allow_negative_stock`, `costing_method`, `issue_strategy`, `stock_managed`, `created_at`, `updated_at`) VALUES
(1, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(3, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(4, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(5, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(6, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(7, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(8, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(9, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(10, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(11, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(12, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(13, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(14, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(15, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(16, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(17, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(18, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(19, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(20, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(21, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(22, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(23, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(24, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(25, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(26, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(27, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27'),
(28, 'lot', 0, 0, 'fifo', NULL, 1, '2026-12-10 12:42:27', '2026-12-10 12:42:27');

-- --------------------------------------------------------

--
-- Table structure for table `product_prices`
--

CREATE TABLE `product_prices` (
  `id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `unit_id` bigint UNSIGNED NOT NULL,
  `customer_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'NULL berarti harga umum',
  `min_qty` decimal(18,3) NOT NULL DEFAULT '1.000',
  `price` decimal(18,2) NOT NULL,
  `valid_from` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `valid_to` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `customer_key` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (coalesce(`customer_type`,_utf8mb4'__GENERAL__')) STORED,
  `from_key` datetime GENERATED ALWAYS AS (`valid_from`) STORED,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `open_key` tinyint GENERATED ALWAYS AS ((case when ((`is_active` = 1) and (`valid_to` is null)) then 1 else NULL end)) STORED
) ;

--
-- Dumping data for table `product_prices`
--

INSERT INTO `product_prices` (`id`, `product_id`, `unit_id`, `customer_type`, `min_qty`, `price`, `valid_from`, `valid_to`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 27, 5, NULL, 1.000, 8000.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(2, 1, 3, NULL, 1.000, 2500.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(3, 3, 3, NULL, 1.000, 3.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(4, 4, 2, NULL, 1.000, 7500.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(5, 5, 2, NULL, 1.000, 7500.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(6, 6, 2, NULL, 1.000, 12500.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(7, 7, 2, NULL, 1.000, 2500.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(8, 16, 2, NULL, 1.000, 20000.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(9, 17, 2, NULL, 1.000, 12000.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(10, 18, 2, NULL, 1.000, 9000.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(11, 25, 2, NULL, 1.000, 4000.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(12, 26, 2, NULL, 1.000, 15000.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(13, 8, 3, NULL, 1.000, 2000.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(14, 9, 3, NULL, 1.000, 1800.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(15, 10, 3, NULL, 1.000, 1200.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(16, 11, 3, NULL, 1.000, 3000.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(17, 12, 3, NULL, 1.000, 1000.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(18, 13, 3, NULL, 1.000, 2500.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(19, 14, 3, NULL, 1.000, 500.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(20, 15, 3, NULL, 1.000, 800.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(21, 19, 3, NULL, 1.000, 1200.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(22, 20, 3, NULL, 1.000, 1500.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(23, 21, 3, NULL, 1.000, 1000.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(24, 22, 3, NULL, 1.000, 1100.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(25, 23, 3, NULL, 1.000, 1500.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(26, 24, 3, NULL, 1.000, 1300.00, '2026-11-21 04:34:34', NULL, 1, '2026-11-21 04:34:34', '2026-11-21 04:34:34'),
(27, 23, 5, NULL, 1.000, 20000.00, '2026-12-02 04:05:34', NULL, 1, '2026-12-02 04:05:34', '2026-12-02 04:05:34'),
(28, 28, 5, NULL, 1.000, 0.00, '2026-12-02 07:52:45', NULL, 1, '2026-12-02 07:52:45', '2026-12-02 07:52:45');

-- --------------------------------------------------------

--
-- Table structure for table `product_recalls`
--

CREATE TABLE `product_recalls` (
  `id` bigint UNSIGNED NOT NULL,
  `recall_number` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `severity` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'medium',
  `reason` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `source` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `recalled_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `closed_at` datetime DEFAULT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL
) ;

-- --------------------------------------------------------

--
-- Table structure for table `product_recall_batches`
--

CREATE TABLE `product_recall_batches` (
  `id` bigint UNSIGNED NOT NULL,
  `recall_id` bigint UNSIGNED NOT NULL,
  `batch_id` bigint UNSIGNED NOT NULL,
  `quantity_at_recall` decimal(18,3) NOT NULL DEFAULT '0.000',
  `action_taken` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

-- --------------------------------------------------------

--
-- Table structure for table `product_recall_products`
--

CREATE TABLE `product_recall_products` (
  `id` bigint UNSIGNED NOT NULL,
  `recall_id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `product_units`
--

CREATE TABLE `product_units` (
  `id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `unit_id` bigint UNSIGNED NOT NULL,
  `conversion_factor` decimal(18,6) NOT NULL DEFAULT '1.000000' COMMENT 'Jumlah satuan dasar dalam satu unit ini',
  `barcode` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_base` tinyint(1) NOT NULL DEFAULT '0',
  `is_purchase_unit` tinyint(1) NOT NULL DEFAULT '0',
  `is_sale_unit` tinyint(1) NOT NULL DEFAULT '1',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` smallint UNSIGNED NOT NULL DEFAULT '0',
  `base_key` tinyint UNSIGNED GENERATED ALWAYS AS (if((`is_base` = 1),1,NULL)) STORED,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

--
-- Dumping data for table `product_units`
--

INSERT INTO `product_units` (`id`, `product_id`, `unit_id`, `conversion_factor`, `barcode`, `is_base`, `is_purchase_unit`, `is_sale_unit`, `is_active`, `sort_order`, `created_at`, `updated_at`) VALUES
(1, 27, 5, 1.000000, '8990000000027', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(2, 1, 3, 1.000000, '122222', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(3, 3, 3, 1.000000, '9090', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(4, 4, 2, 1.000000, '1221', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(5, 5, 2, 1.000000, '122123', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(6, 6, 2, 1.000000, '22222', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(7, 7, 2, 1.000000, '8991234567890', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(8, 16, 2, 1.000000, '8990000000016', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(9, 17, 2, 1.000000, '8990000000017', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(10, 18, 2, 1.000000, '8990000000018', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(11, 25, 2, 1.000000, '8990000000025', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(12, 26, 2, 1.000000, '8990000000026', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(13, 8, 3, 1.000000, '8990000000008', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(14, 9, 3, 1.000000, '8990000000009', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(15, 10, 3, 1.000000, '8990000000010', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(16, 11, 3, 1.000000, '8990000000011', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(17, 12, 3, 1.000000, '8990000000012', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(18, 13, 3, 1.000000, '8990000000013', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(19, 14, 3, 1.000000, '8990000000014', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(20, 15, 3, 1.000000, '8990000000015', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(21, 19, 3, 1.000000, '8990000000019', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(22, 20, 3, 1.000000, '8990000000020', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(23, 21, 3, 1.000000, '8990000000021', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(24, 22, 3, 1.000000, '8990000000022', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(25, 23, 3, 1.000000, '8990000000023', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(26, 24, 3, 1.000000, '8990000000024', 1, 1, 1, 1, 0, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(32, 1, 5, 100.000000, NULL, 0, 1, 1, 1, 10, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(33, 1, 4, 10.000000, NULL, 0, 1, 1, 1, 10, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(34, 3, 5, 100.000000, NULL, 0, 1, 1, 1, 10, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(35, 8, 5, 100.000000, NULL, 0, 1, 1, 1, 10, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(36, 8, 4, 10.000000, NULL, 0, 1, 1, 1, 10, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(37, 9, 5, 100.000000, NULL, 0, 1, 1, 1, 10, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(38, 9, 4, 10.000000, NULL, 0, 1, 1, 1, 10, '2026-11-21 04:32:43', '2026-11-21 04:32:43'),
(39, 23, 5, 1.000000, NULL, 0, 0, 1, 1, 1, '2026-12-02 04:05:34', '2026-12-02 04:05:34'),
(40, 28, 5, 1.000000, '123456789', 1, 1, 1, 1, 0, '2026-12-02 07:52:45', '2026-12-02 07:52:45');

-- --------------------------------------------------------

--
-- Table structure for table `purchase_invoices`
--

CREATE TABLE `purchase_invoices` (
  `id` bigint UNSIGNED NOT NULL,
  `invoice_number` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `supplier_invoice_number` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `supplier_id` bigint UNSIGNED NOT NULL,
  `source_type` enum('purchase_order','direct') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'purchase_order',
  `purchase_order_id` bigint UNSIGNED DEFAULT NULL,
  `invoice_date` date NOT NULL,
  `due_date` date DEFAULT NULL,
  `subtotal` decimal(18,2) NOT NULL DEFAULT '0.00',
  `discount_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `tax_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `other_charges` decimal(18,2) NOT NULL DEFAULT '0.00',
  `total_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `receipt_verification_status` enum('pending','verified','rejected') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `verified_by` bigint UNSIGNED DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `status` enum('draft','verified','posted','void') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `void_reason` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `posted_by` bigint UNSIGNED DEFAULT NULL,
  `posted_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` bigint UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `purchase_invoices`
--

INSERT INTO `purchase_invoices` (`id`, `invoice_number`, `supplier_invoice_number`, `supplier_id`, `source_type`, `purchase_order_id`, `invoice_date`, `due_date`, `subtotal`, `discount_amount`, `tax_amount`, `other_charges`, `total_amount`, `receipt_verification_status`, `verified_by`, `verified_at`, `status`, `notes`, `void_reason`, `created_by`, `updated_by`, `posted_by`, `posted_at`, `organization_id`, `organization_unit_id`, `created_at`, `updated_at`, `deleted_at`, `deleted_by`) VALUES
(2, 'PI-CABMAJ-20261211-000001', 'INV-CNA-0001', 3, 'purchase_order', 8, '2026-12-10', '2026-12-11', 5600.00, 0.00, 0.00, 0.00, 5600.00, 'verified', 1, '2026-12-11 03:59:11', 'posted', NULL, NULL, 1, 1, 1, '2026-12-11 04:00:49', 2, 3, '2026-12-11 03:59:06', '2026-12-11 04:00:49', NULL, NULL),
(3, 'PI-CABMAJ-20261213-000001', 'INV-0001', 2, 'purchase_order', 11, '2026-12-13', '2026-12-18', 1600.00, 0.00, 0.00, 0.00, 1600.00, 'pending', NULL, NULL, 'draft', NULL, NULL, 1, 1, NULL, NULL, 2, 3, '2026-12-13 11:00:50', '2026-12-13 11:00:50', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `purchase_invoice_items`
--

CREATE TABLE `purchase_invoice_items` (
  `id` bigint UNSIGNED NOT NULL,
  `purchase_invoice_id` bigint UNSIGNED NOT NULL,
  `purchase_order_item_id` bigint UNSIGNED DEFAULT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `unit_id` bigint UNSIGNED NOT NULL,
  `quantity` decimal(16,3) NOT NULL,
  `conversion_factor` decimal(18,6) NOT NULL DEFAULT '1.000000',
  `quantity_base` decimal(18,3) GENERATED ALWAYS AS (round((`quantity` * `conversion_factor`),3)) STORED,
  `unit_price` decimal(18,2) NOT NULL DEFAULT '0.00',
  `discount_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `tax_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `subtotal` decimal(18,2) NOT NULL DEFAULT '0.00',
  `total_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `purchase_invoice_items`
--

INSERT INTO `purchase_invoice_items` (`id`, `purchase_invoice_id`, `purchase_order_item_id`, `product_id`, `unit_id`, `quantity`, `conversion_factor`, `unit_price`, `discount_amount`, `tax_amount`, `subtotal`, `total_amount`, `notes`, `created_at`, `updated_at`) VALUES
(2, 2, 30, 19, 3, 8.000, 1.000000, 700.00, 0.00, 0.00, 5600.00, 5600.00, NULL, '2026-12-11 03:59:06', '2026-12-11 03:59:06'),
(3, 3, 33, 23, 3, 2.000, 1.000000, 800.00, 0.00, 0.00, 1600.00, 1600.00, NULL, '2026-12-13 11:00:50', '2026-12-13 11:00:50');

-- --------------------------------------------------------

--
-- Table structure for table `purchase_invoice_receipt_allocations`
--

CREATE TABLE `purchase_invoice_receipt_allocations` (
  `id` bigint UNSIGNED NOT NULL,
  `purchase_invoice_item_id` bigint UNSIGNED NOT NULL,
  `goods_receipt_item_id` bigint UNSIGNED NOT NULL,
  `quantity_base_allocated` decimal(18,3) NOT NULL,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `purchase_invoice_receipt_allocations`
--

INSERT INTO `purchase_invoice_receipt_allocations` (`id`, `purchase_invoice_item_id`, `goods_receipt_item_id`, `quantity_base_allocated`, `created_by`, `organization_id`, `organization_unit_id`, `created_at`, `updated_at`) VALUES
(2, 2, 30, 8.000, 1, 2, 3, '2026-12-11 03:59:06', '2026-12-11 03:59:06'),
(3, 3, 34, 2.000, 1, 2, 3, '2026-12-13 11:00:50', '2026-12-13 11:00:50');

-- --------------------------------------------------------

--
-- Table structure for table `purchase_orders`
--

CREATE TABLE `purchase_orders` (
  `id` bigint UNSIGNED NOT NULL,
  `order_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `supplier_id` bigint UNSIGNED NOT NULL,
  `purchase_mode` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'delivery',
  `order_date` date NOT NULL,
  `expected_date` date DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `subtotal` decimal(18,2) NOT NULL DEFAULT '0.00',
  `discount_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `tax_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `total_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` bigint UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `purchase_orders`
--

INSERT INTO `purchase_orders` (`id`, `order_number`, `supplier_id`, `purchase_mode`, `order_date`, `expected_date`, `status`, `subtotal`, `discount_amount`, `tax_amount`, `total_amount`, `notes`, `created_by`, `updated_by`, `created_at`, `updated_at`, `organization_id`, `organization_unit_id`, `deleted_at`, `deleted_by`) VALUES
(8, 'PO-CABMAJ-20261211-000001', 3, 'delivery', '2026-12-11', '2026-12-11', 'partial', 70000.00, 0.00, 0.00, 70000.00, NULL, 1, 1, '2026-12-11 03:38:42', '2026-12-13 00:57:05', 2, 3, NULL, NULL),
(9, 'PO-CABMAJ-20261213-000001', 3, 'delivery', '2026-12-13', '2026-12-14', 'approved', 1500.00, 0.00, 0.00, 1500.00, NULL, 1, 1, '2026-12-13 04:01:36', '2026-12-13 04:03:37', 2, 3, NULL, NULL),
(10, 'PO-CABMAJ-20261213-000002', 3, 'delivery', '2026-12-13', '2026-12-13', 'approved', 16800.00, 0.00, 0.00, 16800.00, NULL, 1, 1, '2026-12-13 04:17:22', '2026-12-13 10:58:07', 2, 3, NULL, NULL),
(11, 'PO-CABMAJ-20261213-000003', 2, 'delivery', '2026-12-13', '2026-12-18', 'partial', 4000.00, 0.00, 0.00, 4000.00, NULL, 1, 1, '2026-12-13 05:48:02', '2026-12-13 10:59:38', 2, 3, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `purchase_order_items`
--

CREATE TABLE `purchase_order_items` (
  `id` bigint UNSIGNED NOT NULL,
  `purchase_order_id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `quantity` decimal(18,3) NOT NULL DEFAULT '0.000',
  `unit_id` bigint UNSIGNED NOT NULL,
  `conversion_factor` decimal(18,6) NOT NULL DEFAULT '1.000000',
  `quantity_base` decimal(18,3) GENERATED ALWAYS AS (round((`quantity` * `conversion_factor`),3)) STORED,
  `unit_cost` decimal(18,2) NOT NULL DEFAULT '0.00',
  `discount_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `subtotal` decimal(18,2) NOT NULL DEFAULT '0.00',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

--
-- Dumping data for table `purchase_order_items`
--

INSERT INTO `purchase_order_items` (`id`, `purchase_order_id`, `product_id`, `quantity`, `unit_id`, `conversion_factor`, `unit_cost`, `discount_amount`, `subtotal`, `notes`, `created_at`, `updated_at`) VALUES
(30, 8, 19, 100.000, 3, 1.000000, 700.00, 0.00, 70000.00, NULL, '2026-12-11 03:38:42', '2026-12-11 03:38:42'),
(31, 9, 14, 5.000, 3, 1.000000, 300.00, 0.00, 1500.00, NULL, '2026-12-13 04:01:36', '2026-12-13 04:01:36'),
(32, 10, 10, 21.000, 3, 1.000000, 800.00, 0.00, 16800.00, NULL, '2026-12-13 04:17:22', '2026-12-13 04:17:22'),
(33, 11, 23, 5.000, 3, 1.000000, 800.00, 0.00, 4000.00, NULL, '2026-12-13 05:48:02', '2026-12-13 05:48:02');

-- --------------------------------------------------------

--
-- Table structure for table `purchase_returns`
--

CREATE TABLE `purchase_returns` (
  `id` bigint UNSIGNED NOT NULL,
  `return_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `supplier_id` bigint UNSIGNED NOT NULL,
  `goods_receipt_id` bigint UNSIGNED NOT NULL,
  `return_date` date NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `reason` text COLLATE utf8mb4_unicode_ci,
  `total_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `location_id` bigint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `purchase_return_items`
--

CREATE TABLE `purchase_return_items` (
  `id` bigint UNSIGNED NOT NULL,
  `purchase_return_id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `goods_receipt_item_id` bigint UNSIGNED NOT NULL,
  `batch_id` bigint UNSIGNED DEFAULT NULL,
  `quantity` decimal(18,3) NOT NULL DEFAULT '0.000',
  `unit_cost` decimal(18,2) NOT NULL DEFAULT '0.00',
  `subtotal` decimal(18,2) NOT NULL DEFAULT '0.00',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sales`
--

CREATE TABLE `sales` (
  `id` bigint UNSIGNED NOT NULL,
  `sale_number` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `location_id` bigint UNSIGNED NOT NULL,
  `customer_id` bigint UNSIGNED DEFAULT NULL,
  `sale_date` datetime NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `subtotal` decimal(18,2) NOT NULL DEFAULT '0.00',
  `discount_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `tax_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `rounding_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `total_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `paid_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `amount_received` decimal(18,2) NOT NULL DEFAULT '0.00',
  `change_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `payment_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unpaid',
  `settlement_mode` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'paid',
  `payment_method` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reference_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `due_date` date DEFAULT NULL,
  `collateral_note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

-- --------------------------------------------------------

--
-- Table structure for table `sales_audit_logs`
--

CREATE TABLE `sales_audit_logs` (
  `id` bigint UNSIGNED NOT NULL,
  `sale_id` bigint UNSIGNED DEFAULT NULL,
  `action` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `old_status` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `new_status` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_id` bigint UNSIGNED DEFAULT NULL,
  `payload` json DEFAULT NULL,
  `created_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sales_number_reservations`
--

CREATE TABLE `sales_number_reservations` (
  `id` bigint UNSIGNED NOT NULL,
  `reservation_key` varchar(128) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sale_number` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `location_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `sale_id` bigint UNSIGNED DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'reserved',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ;

--
-- Dumping data for table `sales_number_reservations`
--

INSERT INTO `sales_number_reservations` (`id`, `reservation_key`, `sale_number`, `location_code`, `organization_id`, `organization_unit_id`, `user_id`, `sale_id`, `status`, `created_at`, `updated_at`) VALUES
(57, '2ef31f1a-7679-41d0-8b0b-c3a58b1aeb1f', 'POS-CAB-MAJ-20261208-000001', 'CAB-MAJ', 2, 3, 1, NULL, 'reserved', '2026-12-08 21:53:12', '2026-12-08 21:53:12'),
(58, 't2.u3.d93971a98926b8095c7539ff54ffd4db9a099a64ad9c122176520e708d4635c3', 'POS-CABMAJ-20261211-000001', 'CABMAJ', 2, 3, 1, NULL, 'reserved', '2026-12-11 17:56:26', '2026-12-11 17:56:26'),
(59, 't2.u3.0dddb81c2925e2123744c0f38c4d04cec88cd56a960fd3c779da53ad76bda2b3', 'POS-CABMAJ-20261211-000002', 'CABMAJ', 2, 3, 1, NULL, 'reserved', '2026-12-11 19:47:52', '2026-12-11 19:47:52');

-- --------------------------------------------------------

--
-- Table structure for table `sales_returns`
--

CREATE TABLE `sales_returns` (
  `id` bigint UNSIGNED NOT NULL,
  `return_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_id` bigint UNSIGNED DEFAULT NULL,
  `sale_id` bigint UNSIGNED DEFAULT NULL,
  `delivery_id` bigint UNSIGNED DEFAULT NULL,
  `return_date` date NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `reason` text COLLATE utf8mb4_unicode_ci,
  `total_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `location_id` bigint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sales_return_items`
--

CREATE TABLE `sales_return_items` (
  `id` bigint UNSIGNED NOT NULL,
  `sales_return_id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `sale_item_id` bigint UNSIGNED DEFAULT NULL,
  `delivery_item_id` bigint UNSIGNED DEFAULT NULL,
  `batch_id` bigint UNSIGNED DEFAULT NULL,
  `quantity` decimal(18,3) NOT NULL DEFAULT '0.000',
  `unit_price` decimal(18,2) NOT NULL DEFAULT '0.00',
  `subtotal` decimal(18,2) NOT NULL DEFAULT '0.00',
  `restockable` tinyint(1) NOT NULL DEFAULT '0',
  `condition_notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sale_additional_charges`
--

CREATE TABLE `sale_additional_charges` (
  `id` bigint UNSIGNED NOT NULL,
  `sale_id` bigint UNSIGNED NOT NULL,
  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

-- --------------------------------------------------------

--
-- Table structure for table `sale_items`
--

CREATE TABLE `sale_items` (
  `id` bigint UNSIGNED NOT NULL,
  `sale_id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `batch_id` bigint UNSIGNED DEFAULT NULL,
  `quantity` decimal(18,3) NOT NULL DEFAULT '0.000',
  `unit_id` bigint UNSIGNED NOT NULL,
  `conversion_factor` decimal(18,6) NOT NULL DEFAULT '1.000000',
  `quantity_base` decimal(18,3) GENERATED ALWAYS AS (round((`quantity` * `conversion_factor`),3)) STORED,
  `unit_price` decimal(18,2) NOT NULL DEFAULT '0.00',
  `discount_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `subtotal` decimal(18,2) NOT NULL DEFAULT '0.00',
  `unit_cost` decimal(18,6) NOT NULL DEFAULT '0.000000',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

-- --------------------------------------------------------

--
-- Table structure for table `sale_payments`
--

CREATE TABLE `sale_payments` (
  `id` bigint UNSIGNED NOT NULL,
  `sale_id` bigint UNSIGNED NOT NULL,
  `payment_method` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(18,2) NOT NULL,
  `reference_number` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `paid_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

-- --------------------------------------------------------

--
-- Table structure for table `sale_sync_requests`
--

CREATE TABLE `sale_sync_requests` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `idempotency_key` varchar(128) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `sale_id` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_movements`
--

CREATE TABLE `stock_movements` (
  `id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `batch_id` bigint UNSIGNED DEFAULT NULL,
  `movement_date` datetime NOT NULL,
  `movement_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference_type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference_id` bigint UNSIGNED NOT NULL,
  `quantity_in` decimal(18,3) NOT NULL DEFAULT '0.000',
  `quantity_out` decimal(18,3) NOT NULL DEFAULT '0.000',
  `unit_cost` decimal(18,6) NOT NULL DEFAULT '0.000000',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `location_id` bigint UNSIGNED NOT NULL
) ;

--
-- Dumping data for table `stock_movements`
--

INSERT INTO `stock_movements` (`id`, `product_id`, `batch_id`, `movement_date`, `movement_type`, `reference_type`, `reference_id`, `quantity_in`, `quantity_out`, `unit_cost`, `notes`, `created_by`, `created_at`, `organization_id`, `organization_unit_id`, `location_id`) VALUES
(1, 19, 48, '2026-12-11 00:00:00', 'in', 'goods_receipt', 12, 10.000, 0.000, 700.000000, 'Goods Receipt GR-CABMAJ-20261211-000001', 1, NULL, 2, 3, 1),
(2, 19, 49, '2026-12-11 00:00:00', 'in', 'goods_receipt', 13, 7.000, 0.000, 700.000000, 'Goods Receipt GR-CABMAJ-20261211-000002', 1, NULL, 2, 3, 1),
(8, 19, 55, '2026-12-13 00:00:00', 'in', 'goods_receipt', 15, 1.000, 0.000, 700.000000, 'Goods Receipt GR-CABMAJ-20261213-000001', 1, NULL, 2, 3, 1),
(9, 19, 55, '2026-12-13 01:16:23', 'out', 'inventory_transfer', 1, 0.000, 1.000, 700.000000, 'Transfer TRF-20261213-011614-561319', 1, NULL, 2, 3, 1),
(10, 19, 55, '2026-12-13 01:16:23', 'in', 'inventory_transfer', 1, 1.000, 0.000, 700.000000, 'Transfer TRF-20261213-011614-561319', 1, NULL, 2, 3, 2),
(11, 19, 49, '2026-12-13 01:36:44', 'out', 'inventory_transfer', 2, 0.000, 1.000, 700.000000, 'Transfer TRF-20261213-013643-6AD9C2', 1, NULL, 2, 3, 1),
(12, 19, 49, '2026-12-13 01:36:44', 'in', 'inventory_transfer', 2, 1.000, 0.000, 700.000000, 'Transfer TRF-20261213-013643-6AD9C2', 1, NULL, 2, 3, 2),
(13, 23, 56, '2026-12-13 00:00:00', 'in', 'goods_receipt', 16, 2.000, 0.000, 800.000000, 'Goods Receipt GR-CABMAJ-20261213-000002', 1, NULL, 2, 3, 1);

--
-- Triggers `stock_movements`
--
DELIMITER $$
CREATE TRIGGER `trg_sm_batch_scope` BEFORE INSERT ON `stock_movements` FOR EACH ROW CALL sp_assert_batch_scope(NEW.batch_id, NEW.organization_id, NEW.organization_unit_id)
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `stock_opnames`
--

CREATE TABLE `stock_opnames` (
  `id` bigint UNSIGNED NOT NULL,
  `opname_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `opname_date` date NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `location_id` bigint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_opname_items`
--

CREATE TABLE `stock_opname_items` (
  `id` bigint UNSIGNED NOT NULL,
  `stock_opname_id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `batch_id` bigint UNSIGNED DEFAULT NULL,
  `system_quantity` decimal(18,3) NOT NULL DEFAULT '0.000',
  `counted_quantity` decimal(18,3) DEFAULT NULL,
  `difference_quantity` decimal(18,3) DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `batch_key` bigint UNSIGNED GENERATED ALWAYS AS (coalesce(`batch_id`,0)) STORED
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `suppliers`
--

CREATE TABLE `suppliers` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `suppliers`
--

INSERT INTO `suppliers` (`id`, `organization_id`, `code`, `name`, `phone`, `email`, `address`, `is_active`, `created_by`, `updated_by`, `created_at`, `updated_at`) VALUES
(1, 1, 'SUP-00001', 'abcd', '0988', 'abcd@gmail.com', 'ksalks', 1, 1, NULL, '2026-11-06 18:52:05', '2026-11-06 18:52:05'),
(2, 2, 'SUP-00002', 'JOKO', '08225476', 'joko@gail.com', 'hjhjhjh', 1, 1, NULL, '2026-12-06 22:12:12', '2026-12-06 22:12:12'),
(3, 2, 'SUP-CNA-00002', 'KIMIA FARMA', '0812345678', 'farma@gmail.com', 'jkdjskdjsd', 1, 1, NULL, '2026-12-09 23:57:32', '2026-12-09 23:57:32');

-- --------------------------------------------------------

--
-- Table structure for table `supplier_payments`
--

CREATE TABLE `supplier_payments` (
  `id` bigint UNSIGNED NOT NULL,
  `payment_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `supplier_id` bigint UNSIGNED NOT NULL,
  `purchase_order_id` bigint UNSIGNED DEFAULT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `payment_method` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `supplier_payment_allocations`
--

CREATE TABLE `supplier_payment_allocations` (
  `id` bigint UNSIGNED NOT NULL,
  `supplier_payment_id` bigint UNSIGNED NOT NULL,
  `purchase_invoice_id` bigint UNSIGNED NOT NULL,
  `allocated_amount` decimal(18,2) NOT NULL,
  `allocation_date` date NOT NULL,
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `units`
--

CREATE TABLE `units` (
  `id` bigint UNSIGNED NOT NULL,
  `name` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `abbreviation` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED DEFAULT NULL,
  `org_scope_key` bigint UNSIGNED GENERATED ALWAYS AS (coalesce(`organization_id`,0)) STORED
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `units`
--

INSERT INTO `units` (`id`, `name`, `abbreviation`, `created_at`, `updated_at`, `organization_id`) VALUES
(1, 'Kilo Gram', 'kg', '2026-11-06 17:44:21', '2026-11-06 17:44:21', NULL),
(2, 'Botol', 'btl', '2026-11-06 17:44:35', '2026-12-04 11:14:44', NULL),
(3, 'Tablet', 'tab', '2026-11-20 19:09:45', '2026-11-20 19:09:45', NULL),
(4, 'Strip', 'strip', '2026-11-20 19:09:45', '2026-11-20 19:09:45', NULL),
(5, 'Box', 'box', '2026-11-20 19:09:45', '2026-11-20 19:09:45', NULL);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `active_ingredients`
--
ALTER TABLE `active_ingredients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_ai_name` (`name`);

--
-- Indexes for table `cash_transactions`
--
ALTER TABLE `cash_transactions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_ct_tenant_number` (`organization_id`,`transaction_number`),
  ADD KEY `transaction_date` (`transaction_date`),
  ADD KEY `transaction_type` (`transaction_type`),
  ADD KEY `reference_type_reference_id` (`reference_type`,`reference_id`),
  ADD KEY `idx_ct_org_unit_date` (`organization_id`,`organization_unit_id`,`transaction_date`);

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_categories_scope_name` (`org_scope_key`,`name`),
  ADD KEY `idx_categories_module` (`module`),
  ADD KEY `idx_categories_type` (`type`),
  ADD KEY `idx_categories_parent` (`parent_id`);

--
-- Indexes for table `category_types`
--
ALTER TABLE `category_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_module_code` (`module`,`code`);

--
-- Indexes for table `customers`
--
ALTER TABLE `customers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`),
  ADD UNIQUE KEY `uq_customers_member_number` (`member_number`),
  ADD UNIQUE KEY `uq_customers_barcode` (`barcode`),
  ADD KEY `name` (`name`),
  ADD KEY `customer_type` (`customer_type`),
  ADD KEY `idx_customers_org` (`organization_id`),
  ADD KEY `fk_customers_customer_type` (`customer_type_id`);

--
-- Indexes for table `customer_payments`
--
ALTER TABLE `customer_payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cp_tenant_number` (`organization_id`,`payment_number`),
  ADD UNIQUE KEY `uq_customer_payments_identity_tenant_unit` (`id`,`organization_id`,`organization_unit_id`),
  ADD KEY `customer_id` (`customer_id`),
  ADD KEY `distribution_order_id` (`distribution_order_id`),
  ADD KEY `payment_date` (`payment_date`),
  ADD KEY `fk_customer_payments_sale` (`sale_id`),
  ADD KEY `idx_cp_org_unit_date` (`organization_id`,`organization_unit_id`,`payment_date`);

--
-- Indexes for table `customer_payment_allocations`
--
ALTER TABLE `customer_payment_allocations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cpa_payment_target` (`customer_payment_id`,`target_type`,`target_id`),
  ADD KEY `idx_cpa_sale` (`sale_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `idx_cpa_do` (`distribution_order_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `idx_cpa_tenant` (`organization_id`,`organization_unit_id`),
  ADD KEY `idx_cpa_payment_tenant` (`customer_payment_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `customer_types`
--
ALTER TABLE `customer_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_customer_types_org_code` (`organization_id`,`code`),
  ADD KEY `idx_customer_types_org_active` (`organization_id`,`is_active`);

--
-- Indexes for table `deliveries`
--
ALTER TABLE `deliveries`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_dlv_tenant_number` (`organization_id`,`delivery_number`),
  ADD UNIQUE KEY `uq_deliveries_identity_tenant_unit` (`id`,`organization_id`,`organization_unit_id`),
  ADD KEY `distribution_order_id` (`distribution_order_id`),
  ADD KEY `delivery_date` (`delivery_date`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_deliveries_tenant_unit` (`organization_id`,`organization_unit_id`),
  ADD KEY `fk_deliveries_location_tenant` (`location_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `fk_deliveries_distribution_order_tenant` (`distribution_order_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `delivery_items`
--
ALTER TABLE `delivery_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `delivery_id` (`delivery_id`),
  ADD KEY `distribution_item_id` (`distribution_item_id`),
  ADD KEY `batch_id` (`batch_id`),
  ADD KEY `idx_delivery_items_delivery_tenant` (`delivery_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `idx_delivery_items_batch_tenant` (`batch_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `distribution_items`
--
ALTER TABLE `distribution_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `distribution_order_id` (`distribution_order_id`),
  ADD KEY `product_id` (`product_id`);

--
-- Indexes for table `distribution_orders`
--
ALTER TABLE `distribution_orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_dst_tenant_number` (`organization_id`,`order_number`),
  ADD UNIQUE KEY `uq_distribution_orders_identity_tenant_unit` (`id`,`organization_id`,`organization_unit_id`),
  ADD KEY `customer_id` (`customer_id`),
  ADD KEY `order_date` (`order_date`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_distribution_orders_tenant_unit` (`organization_id`,`organization_unit_id`);

--
-- Indexes for table `doctors`
--
ALTER TABLE `doctors`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_doctors_sip` (`sip_number`),
  ADD KEY `idx_doctors_name` (`name`),
  ADD KEY `idx_doctors_active` (`is_active`);

--
-- Indexes for table `document_number_counters`
--
ALTER TABLE `document_number_counters`
  ADD PRIMARY KEY (`document_type`,`date_key`,`organization_id`,`organization_unit_id`,`location_code`),
  ADD KEY `idx_document_number_counter_date` (`date_key`);

--
-- Indexes for table `document_number_types`
--
ALTER TABLE `document_number_types`
  ADD PRIMARY KEY (`document_type`),
  ADD UNIQUE KEY `uq_document_number_prefix` (`prefix`);

--
-- Indexes for table `drug_interactions`
--
ALTER TABLE `drug_interactions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_drug_interactions_pair` (`ingredient_a_id`,`ingredient_b_id`),
  ADD KEY `idx_drug_interactions_ingredient_b` (`ingredient_b_id`),
  ADD KEY `idx_drug_interactions_severity` (`severity`),
  ADD KEY `idx_drug_interactions_active` (`is_active`);

--
-- Indexes for table `expenses`
--
ALTER TABLE `expenses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_exp_tenant_number` (`organization_id`,`expense_number`),
  ADD KEY `expense_date` (`expense_date`),
  ADD KEY `category` (`category`),
  ADD KEY `idx_expenses_tenant_unit` (`organization_id`,`organization_unit_id`);

--
-- Indexes for table `finance_accounts`
--
ALTER TABLE `finance_accounts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_fa_parent` (`parent_id`),
  ADD KEY `fk_fa_type` (`type_id`);

--
-- Indexes for table `finance_account_coa`
--
ALTER TABLE `finance_account_coa`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_finance_chart_of_accounts_parent` (`parent_id`),
  ADD KEY `fk_coa_type` (`type_id`),
  ADD KEY `fk_coa_subtype` (`subtype_id`),
  ADD KEY `uq_code_id` (`code_id`) USING BTREE;

--
-- Indexes for table `finance_account_entities`
--
ALTER TABLE `finance_account_entities`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_entity_type` (`entity_type_id`);

--
-- Indexes for table `finance_account_entity_map`
--
ALTER TABLE `finance_account_entity_map`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_fae_account` (`account_id`),
  ADD KEY `fk_fae_entity` (`entity_id`);

--
-- Indexes for table `finance_account_mapping`
--
ALTER TABLE `finance_account_mapping`
  ADD PRIMARY KEY (`id`),
  ADD KEY `account_idx` (`account_id`),
  ADD KEY `counter_idx` (`counter_account_id`);

--
-- Indexes for table `finance_account_subtypes`
--
ALTER TABLE `finance_account_subtypes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_subtype` (`type_id`,`code`);

--
-- Indexes for table `finance_account_types`
--
ALTER TABLE `finance_account_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `finance_bank_accounts`
--
ALTER TABLE `finance_bank_accounts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `coa_id` (`coa_id`);

--
-- Indexes for table `finance_entity_types`
--
ALTER TABLE `finance_entity_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `goods_receipts`
--
ALTER TABLE `goods_receipts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_gr_tenant_number` (`organization_id`,`receipt_number`),
  ADD UNIQUE KEY `uq_goods_receipts_identity_tenant_unit` (`id`,`organization_id`,`organization_unit_id`),
  ADD KEY `purchase_order_id` (`purchase_order_id`),
  ADD KEY `received_date` (`received_date`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_goods_receipts_tenant_unit` (`organization_id`,`organization_unit_id`),
  ADD KEY `idx_gr_deleted_at` (`deleted_at`),
  ADD KEY `idx_gr_supplier_tenant` (`supplier_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `fk_goods_receipts_location_tenant` (`location_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `goods_receipt_items`
--
ALTER TABLE `goods_receipt_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `goods_receipt_id` (`goods_receipt_id`),
  ADD KEY `purchase_order_item_id` (`purchase_order_item_id`),
  ADD KEY `idx_gri_product_unit` (`product_id`,`unit_id`),
  ADD KEY `idx_gri_batch_expiry` (`batch_number`,`expired_at`);

--
-- Indexes for table `inventory_balances`
--
ALTER TABLE `inventory_balances`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_inventory_balance_identity` (`organization_id`,`organization_unit_id`,`location_id`,`product_id`,`batch_key`),
  ADD KEY `idx_inventory_balance_product` (`organization_id`,`organization_unit_id`,`product_id`),
  ADD KEY `idx_inventory_balance_location` (`location_id`,`product_id`),
  ADD KEY `fk_inventory_balance_location_tenant` (`location_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `idx_inventory_balance_batch_identity` (`batch_id`,`product_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `inventory_layers`
--
ALTER TABLE `inventory_layers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_search` (`organization_id`,`organization_unit_id`,`location_id`,`product_id`,`batch_id`),
  ADD KEY `idx_inventory_layers_issue` (`organization_id`,`organization_unit_id`,`location_id`,`product_id`,`batch_id`,`received_at`,`id`),
  ADD KEY `idx_inventory_layers_expiry` (`organization_id`,`organization_unit_id`,`location_id`,`product_id`,`expired_at`,`received_at`,`id`),
  ADD KEY `fk_inventory_layers_location_tenant` (`location_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `fk_inventory_layers_batch_tenant` (`batch_id`,`product_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `inventory_layer_consumptions`
--
ALTER TABLE `inventory_layer_consumptions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `layer_id` (`layer_id`),
  ADD KEY `stock_movement_id` (`stock_movement_id`);

--
-- Indexes for table `inventory_locations`
--
ALTER TABLE `inventory_locations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_inventory_location_code` (`organization_id`,`organization_unit_id`,`location_code`),
  ADD UNIQUE KEY `uq_inventory_location_identity` (`id`,`organization_id`,`organization_unit_id`),
  ADD UNIQUE KEY `uq_inventory_one_active_default` (`organization_id`,`organization_unit_id`,`active_default_scope`),
  ADD KEY `idx_inventory_locations_tenant` (`organization_id`,`organization_unit_id`,`is_active`);

--
-- Indexes for table `inventory_serials`
--
ALTER TABLE `inventory_serials`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `organization_id` (`organization_id`,`product_id`,`serial_number`);

--
-- Indexes for table `inventory_transfers`
--
ALTER TABLE `inventory_transfers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_inventory_transfer_number` (`organization_id`,`organization_unit_id`,`transfer_number`),
  ADD UNIQUE KEY `uq_inventory_transfer_identity` (`id`,`organization_id`,`organization_unit_id`),
  ADD KEY `idx_inventory_transfer_status` (`organization_id`,`organization_unit_id`,`status`,`transfer_date`),
  ADD KEY `fk_inventory_transfer_from_tenant` (`from_location_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `fk_inventory_transfer_to_tenant` (`to_location_id`,`organization_id`,`to_organization_unit_id`);

--
-- Indexes for table `inventory_transfer_items`
--
ALTER TABLE `inventory_transfer_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_iti_transfer_product_batch` (`transfer_id`,`product_id`,`batch_key`),
  ADD KEY `idx_inventory_transfer_item_product` (`product_id`,`batch_id`),
  ADD KEY `idx_inventory_transfer_item_header` (`transfer_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `idx_inventory_transfer_item_batch` (`batch_id`,`product_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `inventory_transfer_item_layers`
--
ALTER TABLE `inventory_transfer_item_layers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_itil_item` (`transfer_item_id`),
  ADD KEY `fk_itil_batch` (`batch_id`,`organization_id`),
  ADD KEY `fk_itil_dest_batch` (`destination_batch_id`,`organization_id`);

--
-- Indexes for table `master_code_counters`
--
ALTER TABLE `master_code_counters`
  ADD PRIMARY KEY (`entity_type`,`organization_id`);

--
-- Indexes for table `prescriptions`
--
ALTER TABLE `prescriptions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_rx_tenant_number` (`organization_id`,`prescription_number`),
  ADD KEY `idx_prescriptions_sale` (`sale_id`),
  ADD KEY `idx_prescriptions_customer` (`customer_id`),
  ADD KEY `idx_prescriptions_doctor` (`doctor_id`),
  ADD KEY `idx_prescriptions_date` (`prescription_date`),
  ADD KEY `idx_prescriptions_status` (`status`),
  ADD KEY `idx_prescriptions_tenant_unit` (`organization_id`,`organization_unit_id`);

--
-- Indexes for table `prescription_items`
--
ALTER TABLE `prescription_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_prescription_items_prescription` (`prescription_id`),
  ADD KEY `idx_prescription_items_product_unit` (`product_id`,`unit_id`),
  ADD KEY `idx_prescription_items_sale_item` (`sale_item_id`);

--
-- Indexes for table `print_templates`
--
ALTER TABLE `print_templates`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_products_scope_sku` (`org_scope_key`,`sku`),
  ADD KEY `barcode` (`barcode`),
  ADD KEY `category_id` (`category_id`),
  ADD KEY `unit_id` (`unit_id`),
  ADD KEY `idx_products_active_category` (`is_active`,`category_id`),
  ADD KEY `idx_products_name` (`name`),
  ADD KEY `idx_products_deleted_at` (`deleted_at`);

--
-- Indexes for table `product_attributes`
--
ALTER TABLE `product_attributes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pa_product_type` (`product_id`,`attr_type`),
  ADD KEY `idx_pa_type_group` (`attr_type`,`attr_group`),
  ADD KEY `idx_pa_ref` (`ref_type`,`ref_id`);

--
-- Indexes for table `product_batches`
--
ALTER TABLE `product_batches`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pb_org_lot_code` (`organization_id`,`lot_code`),
  ADD UNIQUE KEY `uq_pb_id_org` (`id`,`organization_id`),
  ADD UNIQUE KEY `uq_pb_id_product_org` (`id`,`product_id`,`organization_id`),
  ADD UNIQUE KEY `uq_pb_org_product_serial` (`organization_id`,`product_id`,`serial_number`),
  ADD KEY `goods_receipt_item_id` (`goods_receipt_item_id`),
  ADD KEY `batch_number` (`batch_number`),
  ADD KEY `expired_at` (`expired_at`),
  ADD KEY `product_id_expired_at` (`product_id`,`expired_at`),
  ADD KEY `idx_product_batches_product_status` (`product_id`,`status`,`quantity_remaining`),
  ADD KEY `idx_product_batches_fefo` (`product_id`,`status`,`expired_at`,`quantity_remaining`),
  ADD KEY `idx_product_batches_source` (`organization_id`,`organization_unit_id`,`source_type`,`source_id`,`source_line_id`),
  ADD KEY `idx_pb_alloc` (`organization_id`,`organization_unit_id`,`product_id`,`status`,`expiry_sort`,`id`),
  ADD KEY `idx_pb_org_unit_product` (`organization_id`,`organization_unit_id`,`product_id`),
  ADD KEY `fk_pb_source_batch` (`source_batch_id`);

--
-- Indexes for table `product_dosage_forms`
--
ALTER TABLE `product_dosage_forms`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`),
  ADD KEY `is_active` (`is_active`);

--
-- Indexes for table `product_drug_classes`
--
ALTER TABLE `product_drug_classes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`),
  ADD KEY `is_active` (`is_active`);

--
-- Indexes for table `product_inventory_settings`
--
ALTER TABLE `product_inventory_settings`
  ADD PRIMARY KEY (`product_id`);

--
-- Indexes for table `product_prices`
--
ALTER TABLE `product_prices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_product_prices_rule` (`product_id`,`unit_id`,`customer_key`,`min_qty`,`from_key`),
  ADD UNIQUE KEY `uq_product_prices_open` (`product_id`,`unit_id`,`customer_key`,`min_qty`,`open_key`),
  ADD KEY `idx_product_prices_lookup` (`product_id`,`unit_id`,`is_active`,`customer_type`,`min_qty`,`valid_from`,`valid_to`),
  ADD KEY `idx_product_prices_period` (`valid_from`,`valid_to`);

--
-- Indexes for table `product_recalls`
--
ALTER TABLE `product_recalls`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_recall_tenant_number` (`organization_id`,`recall_number`),
  ADD KEY `idx_product_recalls_status` (`status`),
  ADD KEY `idx_product_recalls_date` (`recalled_at`),
  ADD KEY `idx_product_recalls_organization` (`organization_id`);

--
-- Indexes for table `product_recall_batches`
--
ALTER TABLE `product_recall_batches`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_recall_batches` (`recall_id`,`batch_id`),
  ADD KEY `idx_recall_batches_batch` (`batch_id`);

--
-- Indexes for table `product_recall_products`
--
ALTER TABLE `product_recall_products`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_recall_products` (`recall_id`,`product_id`),
  ADD KEY `idx_recall_products_product` (`product_id`);

--
-- Indexes for table `product_units`
--
ALTER TABLE `product_units`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_product_units_product_unit` (`product_id`,`unit_id`),
  ADD UNIQUE KEY `uq_product_units_base` (`product_id`,`base_key`),
  ADD UNIQUE KEY `uq_product_units_barcode` (`barcode`),
  ADD KEY `idx_product_units_unit` (`unit_id`),
  ADD KEY `idx_product_units_product_active` (`product_id`,`is_active`);

--
-- Indexes for table `purchase_invoices`
--
ALTER TABLE `purchase_invoices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pi_number_tenant` (`organization_id`,`organization_unit_id`,`invoice_number`),
  ADD UNIQUE KEY `uq_pi_supplier_invoice` (`organization_id`,`supplier_id`,`supplier_invoice_number`),
  ADD KEY `idx_pi_supplier_date` (`supplier_id`,`invoice_date`),
  ADD KEY `idx_pi_purchase_order` (`purchase_order_id`),
  ADD KEY `idx_pi_status` (`organization_id`,`organization_unit_id`,`status`),
  ADD KEY `idx_pi_due_date` (`organization_id`,`organization_unit_id`,`due_date`);

--
-- Indexes for table `purchase_invoice_items`
--
ALTER TABLE `purchase_invoice_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pii_invoice` (`purchase_invoice_id`),
  ADD KEY `idx_pii_product_unit` (`product_id`,`unit_id`),
  ADD KEY `idx_pii_po_item` (`purchase_order_item_id`);

--
-- Indexes for table `purchase_invoice_receipt_allocations`
--
ALTER TABLE `purchase_invoice_receipt_allocations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pira_invoice_gr` (`purchase_invoice_item_id`,`goods_receipt_item_id`),
  ADD KEY `idx_pira_gr_item` (`goods_receipt_item_id`),
  ADD KEY `idx_pira_tenant` (`organization_id`,`organization_unit_id`);

--
-- Indexes for table `purchase_orders`
--
ALTER TABLE `purchase_orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_po_tenant_number` (`organization_id`,`order_number`),
  ADD KEY `supplier_id` (`supplier_id`),
  ADD KEY `order_date` (`order_date`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_purchase_orders_tenant_unit` (`organization_id`,`organization_unit_id`),
  ADD KEY `idx_po_deleted_at` (`deleted_at`);

--
-- Indexes for table `purchase_order_items`
--
ALTER TABLE `purchase_order_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `purchase_order_id` (`purchase_order_id`),
  ADD KEY `idx_poi_product_unit` (`product_id`,`unit_id`);

--
-- Indexes for table `purchase_returns`
--
ALTER TABLE `purchase_returns`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pr_tenant_number` (`organization_id`,`return_number`),
  ADD UNIQUE KEY `uq_purchase_returns_identity_tenant_unit` (`id`,`organization_id`,`organization_unit_id`),
  ADD KEY `supplier_id` (`supplier_id`),
  ADD KEY `goods_receipt_id` (`goods_receipt_id`),
  ADD KEY `return_date` (`return_date`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_purchase_returns_tenant_unit` (`organization_id`,`organization_unit_id`),
  ADD KEY `fk_purchase_returns_location_tenant` (`location_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `fk_purchase_returns_receipt_tenant` (`goods_receipt_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `purchase_return_items`
--
ALTER TABLE `purchase_return_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `purchase_return_id` (`purchase_return_id`),
  ADD KEY `goods_receipt_item_id` (`goods_receipt_item_id`),
  ADD KEY `batch_id` (`batch_id`),
  ADD KEY `idx_purchase_return_items_return_tenant` (`purchase_return_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `idx_purchase_return_items_batch_tenant` (`batch_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `sales`
--
ALTER TABLE `sales`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_sales_tenant_number` (`organization_id`,`sale_number`),
  ADD UNIQUE KEY `uq_sales_identity_tenant_unit` (`id`,`organization_id`,`organization_unit_id`),
  ADD KEY `customer_id` (`customer_id`),
  ADD KEY `sale_date` (`sale_date`),
  ADD KEY `idx_sales_status_id` (`status`,`id`),
  ADD KEY `idx_sales_payment_due` (`payment_status`,`due_date`),
  ADD KEY `idx_sales_org_unit_status` (`organization_id`,`organization_unit_id`,`status`,`id`),
  ADD KEY `idx_sales_org_unit_date` (`organization_id`,`organization_unit_id`,`sale_date`),
  ADD KEY `fk_sales_location_tenant` (`location_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `sales_audit_logs`
--
ALTER TABLE `sales_audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sale_id` (`sale_id`),
  ADD KEY `created_at` (`created_at`);

--
-- Indexes for table `sales_number_reservations`
--
ALTER TABLE `sales_number_reservations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_sales_number_reservation_key` (`reservation_key`),
  ADD UNIQUE KEY `uq_snr_tenant_number` (`organization_id`,`sale_number`),
  ADD UNIQUE KEY `uq_sales_number_reservation_sale` (`sale_id`),
  ADD KEY `idx_sales_number_reservation_user_status` (`user_id`,`status`),
  ADD KEY `idx_sales_number_reservation_created` (`created_at`),
  ADD KEY `idx_snr_status_created` (`status`,`created_at`),
  ADD KEY `idx_snr_org_unit_status` (`organization_id`,`organization_unit_id`,`status`);

--
-- Indexes for table `sales_returns`
--
ALTER TABLE `sales_returns`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_sr_tenant_number` (`organization_id`,`return_number`),
  ADD UNIQUE KEY `uq_sales_returns_identity_tenant_unit` (`id`,`organization_id`,`organization_unit_id`),
  ADD KEY `customer_id` (`customer_id`),
  ADD KEY `delivery_id` (`delivery_id`),
  ADD KEY `return_date` (`return_date`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_sales_returns_tenant_unit` (`organization_id`,`organization_unit_id`),
  ADD KEY `fk_sales_returns_location_tenant` (`location_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `fk_sales_returns_sale_tenant` (`sale_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `fk_sales_returns_delivery_tenant` (`delivery_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `sales_return_items`
--
ALTER TABLE `sales_return_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sales_return_id` (`sales_return_id`),
  ADD KEY `delivery_item_id` (`delivery_item_id`),
  ADD KEY `batch_id` (`batch_id`),
  ADD KEY `fk_sales_return_items_sale_item` (`sale_item_id`),
  ADD KEY `idx_sales_return_items_return_tenant` (`sales_return_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `idx_sales_return_items_batch_tenant` (`batch_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `sale_additional_charges`
--
ALTER TABLE `sale_additional_charges`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sale_additional_charges_sale_id` (`sale_id`);

--
-- Indexes for table `sale_items`
--
ALTER TABLE `sale_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sale_id` (`sale_id`),
  ADD KEY `batch_id` (`batch_id`),
  ADD KEY `idx_sale_items_product_unit` (`product_id`,`unit_id`),
  ADD KEY `idx_sale_items_sale_tenant` (`sale_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `idx_sale_items_batch_tenant` (`batch_id`,`product_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `sale_payments`
--
ALTER TABLE `sale_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sale_payments_sale` (`sale_id`),
  ADD KEY `idx_sale_payments_method` (`payment_method`),
  ADD KEY `idx_sale_payments_paid_at` (`paid_at`),
  ADD KEY `idx_sale_payments_reference` (`reference_number`);

--
-- Indexes for table `sale_sync_requests`
--
ALTER TABLE `sale_sync_requests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_sale_sync_user_key` (`user_id`,`idempotency_key`),
  ADD KEY `idx_ssr_sale_created` (`sale_id`,`created_at`),
  ADD KEY `idx_sale_sync_requests_tenant_unit` (`organization_id`,`organization_unit_id`);

--
-- Indexes for table `stock_movements`
--
ALTER TABLE `stock_movements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `batch_id` (`batch_id`),
  ADD KEY `movement_date` (`movement_date`),
  ADD KEY `reference_type_reference_id` (`reference_type`,`reference_id`),
  ADD KEY `product_id_movement_date` (`product_id`,`movement_date`),
  ADD KEY `idx_sm_unit_ref` (`organization_unit_id`,`reference_type`,`reference_id`),
  ADD KEY `idx_stock_movements_tenant_unit` (`organization_id`,`organization_unit_id`),
  ADD KEY `idx_sm_location_batch_date` (`organization_id`,`organization_unit_id`,`location_id`,`batch_id`,`movement_date`),
  ADD KEY `fk_stock_movements_location_tenant` (`location_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `fk_stock_movements_batch_tenant` (`batch_id`,`product_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `stock_opnames`
--
ALTER TABLE `stock_opnames`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_so_tenant_number` (`organization_id`,`opname_number`),
  ADD UNIQUE KEY `uq_stock_opnames_identity_tenant_unit` (`id`,`organization_id`,`organization_unit_id`),
  ADD KEY `opname_date` (`opname_date`),
  ADD KEY `status` (`status`),
  ADD KEY `idx_stock_opnames_tenant_unit` (`organization_id`,`organization_unit_id`),
  ADD KEY `fk_stock_opnames_location_tenant` (`location_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `stock_opname_items`
--
ALTER TABLE `stock_opname_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_soi_opname_product_batch` (`stock_opname_id`,`product_id`,`batch_key`),
  ADD KEY `product_id` (`product_id`),
  ADD KEY `batch_id` (`batch_id`),
  ADD KEY `idx_stock_opname_items_opname_tenant` (`stock_opname_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `idx_stock_opname_items_batch_tenant` (`batch_id`,`product_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `suppliers`
--
ALTER TABLE `suppliers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_supplier_code_per_org` (`organization_id`,`code`),
  ADD KEY `name` (`name`),
  ADD KEY `idx_suppliers_org_active` (`organization_id`,`is_active`),
  ADD KEY `idx_suppliers_org_name` (`organization_id`,`name`);

--
-- Indexes for table `supplier_payments`
--
ALTER TABLE `supplier_payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_sp_tenant_number` (`organization_id`,`payment_number`),
  ADD KEY `supplier_id` (`supplier_id`),
  ADD KEY `purchase_order_id` (`purchase_order_id`),
  ADD KEY `payment_date` (`payment_date`),
  ADD KEY `idx_supplier_payments_tenant_unit` (`organization_id`,`organization_unit_id`);

--
-- Indexes for table `supplier_payment_allocations`
--
ALTER TABLE `supplier_payment_allocations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_spa_payment_invoice` (`supplier_payment_id`,`purchase_invoice_id`),
  ADD KEY `idx_spa_invoice` (`purchase_invoice_id`),
  ADD KEY `idx_spa_tenant` (`organization_id`,`organization_unit_id`);

--
-- Indexes for table `units`
--
ALTER TABLE `units`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_units_scope_name` (`org_scope_key`,`name`),
  ADD UNIQUE KEY `uq_units_scope_abbr` (`org_scope_key`,`abbreviation`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `active_ingredients`
--
ALTER TABLE `active_ingredients`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `cash_transactions`
--
ALTER TABLE `cash_transactions`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `category_types`
--
ALTER TABLE `category_types`
  MODIFY `id` tinyint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `customers`
--
ALTER TABLE `customers`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `customer_payments`
--
ALTER TABLE `customer_payments`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `customer_payment_allocations`
--
ALTER TABLE `customer_payment_allocations`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `customer_types`
--
ALTER TABLE `customer_types`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `deliveries`
--
ALTER TABLE `deliveries`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `delivery_items`
--
ALTER TABLE `delivery_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `distribution_items`
--
ALTER TABLE `distribution_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `distribution_orders`
--
ALTER TABLE `distribution_orders`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `doctors`
--
ALTER TABLE `doctors`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `drug_interactions`
--
ALTER TABLE `drug_interactions`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `expenses`
--
ALTER TABLE `expenses`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `finance_accounts`
--
ALTER TABLE `finance_accounts`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=126;

--
-- AUTO_INCREMENT for table `finance_account_coa`
--
ALTER TABLE `finance_account_coa`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=181;

--
-- AUTO_INCREMENT for table `finance_account_entities`
--
ALTER TABLE `finance_account_entities`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=34;

--
-- AUTO_INCREMENT for table `finance_account_entity_map`
--
ALTER TABLE `finance_account_entity_map`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=141;

--
-- AUTO_INCREMENT for table `finance_account_mapping`
--
ALTER TABLE `finance_account_mapping`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1229;

--
-- AUTO_INCREMENT for table `finance_account_subtypes`
--
ALTER TABLE `finance_account_subtypes`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `finance_account_types`
--
ALTER TABLE `finance_account_types`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `finance_bank_accounts`
--
ALTER TABLE `finance_bank_accounts`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `finance_entity_types`
--
ALTER TABLE `finance_entity_types`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT for table `goods_receipts`
--
ALTER TABLE `goods_receipts`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `goods_receipt_items`
--
ALTER TABLE `goods_receipt_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventory_balances`
--
ALTER TABLE `inventory_balances`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventory_layers`
--
ALTER TABLE `inventory_layers`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventory_layer_consumptions`
--
ALTER TABLE `inventory_layer_consumptions`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventory_locations`
--
ALTER TABLE `inventory_locations`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventory_serials`
--
ALTER TABLE `inventory_serials`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventory_transfers`
--
ALTER TABLE `inventory_transfers`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventory_transfer_items`
--
ALTER TABLE `inventory_transfer_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `inventory_transfer_item_layers`
--
ALTER TABLE `inventory_transfer_item_layers`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `prescriptions`
--
ALTER TABLE `prescriptions`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `prescription_items`
--
ALTER TABLE `prescription_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `print_templates`
--
ALTER TABLE `print_templates`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `products`
--
ALTER TABLE `products`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=29;

--
-- AUTO_INCREMENT for table `product_attributes`
--
ALTER TABLE `product_attributes`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=37;

--
-- AUTO_INCREMENT for table `product_batches`
--
ALTER TABLE `product_batches`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `product_dosage_forms`
--
ALTER TABLE `product_dosage_forms`
  MODIFY `id` tinyint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `product_drug_classes`
--
ALTER TABLE `product_drug_classes`
  MODIFY `id` tinyint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `product_prices`
--
ALTER TABLE `product_prices`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `product_recalls`
--
ALTER TABLE `product_recalls`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `product_recall_batches`
--
ALTER TABLE `product_recall_batches`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `product_recall_products`
--
ALTER TABLE `product_recall_products`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `product_units`
--
ALTER TABLE `product_units`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `purchase_invoices`
--
ALTER TABLE `purchase_invoices`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `purchase_invoice_items`
--
ALTER TABLE `purchase_invoice_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `purchase_invoice_receipt_allocations`
--
ALTER TABLE `purchase_invoice_receipt_allocations`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `purchase_orders`
--
ALTER TABLE `purchase_orders`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `purchase_order_items`
--
ALTER TABLE `purchase_order_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `purchase_returns`
--
ALTER TABLE `purchase_returns`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `purchase_return_items`
--
ALTER TABLE `purchase_return_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sales`
--
ALTER TABLE `sales`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sales_audit_logs`
--
ALTER TABLE `sales_audit_logs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sales_number_reservations`
--
ALTER TABLE `sales_number_reservations`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sales_returns`
--
ALTER TABLE `sales_returns`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `sales_return_items`
--
ALTER TABLE `sales_return_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `sale_additional_charges`
--
ALTER TABLE `sale_additional_charges`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sale_items`
--
ALTER TABLE `sale_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sale_payments`
--
ALTER TABLE `sale_payments`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `sale_sync_requests`
--
ALTER TABLE `sale_sync_requests`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `stock_movements`
--
ALTER TABLE `stock_movements`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stock_opnames`
--
ALTER TABLE `stock_opnames`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `stock_opname_items`
--
ALTER TABLE `stock_opname_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `suppliers`
--
ALTER TABLE `suppliers`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `supplier_payments`
--
ALTER TABLE `supplier_payments`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `supplier_payment_allocations`
--
ALTER TABLE `supplier_payment_allocations`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `units`
--
ALTER TABLE `units`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `categories`
--
ALTER TABLE `categories`
  ADD CONSTRAINT `fk_categories_parent` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `customers`
--
ALTER TABLE `customers`
  ADD CONSTRAINT `fk_customers_customer_type` FOREIGN KEY (`customer_type_id`) REFERENCES `customer_types` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `customer_payments`
--
ALTER TABLE `customer_payments`
  ADD CONSTRAINT `customer_payments_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `customer_payments_distribution_order_id_foreign` FOREIGN KEY (`distribution_order_id`) REFERENCES `distribution_orders` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_customer_payments_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `customer_payment_allocations`
--
ALTER TABLE `customer_payment_allocations`
  ADD CONSTRAINT `fk_cpa_do_tenant` FOREIGN KEY (`distribution_order_id`,`organization_id`,`organization_unit_id`) REFERENCES `distribution_orders` (`id`, `organization_id`, `organization_unit_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `fk_cpa_payment_tenant` FOREIGN KEY (`customer_payment_id`,`organization_id`,`organization_unit_id`) REFERENCES `customer_payments` (`id`, `organization_id`, `organization_unit_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_cpa_sale_tenant` FOREIGN KEY (`sale_id`,`organization_id`,`organization_unit_id`) REFERENCES `sales` (`id`, `organization_id`, `organization_unit_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- Constraints for table `deliveries`
--
ALTER TABLE `deliveries`
  ADD CONSTRAINT `deliveries_distribution_order_id_foreign` FOREIGN KEY (`distribution_order_id`) REFERENCES `distribution_orders` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_deliveries_distribution_order_tenant` FOREIGN KEY (`distribution_order_id`,`organization_id`,`organization_unit_id`) REFERENCES `distribution_orders` (`id`, `organization_id`, `organization_unit_id`),
  ADD CONSTRAINT `fk_deliveries_location_tenant` FOREIGN KEY (`location_id`,`organization_id`,`organization_unit_id`) REFERENCES `inventory_locations` (`id`, `organization_id`, `organization_unit_id`);

--
-- Constraints for table `delivery_items`
--
ALTER TABLE `delivery_items`
  ADD CONSTRAINT `delivery_items_distribution_item_id_foreign` FOREIGN KEY (`distribution_item_id`) REFERENCES `distribution_items` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_delivery_items_batch_org` FOREIGN KEY (`batch_id`,`organization_id`) REFERENCES `product_batches` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_delivery_items_delivery_tenant` FOREIGN KEY (`delivery_id`,`organization_id`,`organization_unit_id`) REFERENCES `deliveries` (`id`, `organization_id`, `organization_unit_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `distribution_items`
--
ALTER TABLE `distribution_items`
  ADD CONSTRAINT `distribution_items_distribution_order_id_foreign` FOREIGN KEY (`distribution_order_id`) REFERENCES `distribution_orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `distribution_items_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `distribution_orders`
--
ALTER TABLE `distribution_orders`
  ADD CONSTRAINT `distribution_orders_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `document_number_counters`
--
ALTER TABLE `document_number_counters`
  ADD CONSTRAINT `fk_document_number_counter_type` FOREIGN KEY (`document_type`) REFERENCES `document_number_types` (`document_type`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `drug_interactions`
--
ALTER TABLE `drug_interactions`
  ADD CONSTRAINT `fk_drug_interactions_ingredient_a` FOREIGN KEY (`ingredient_a_id`) REFERENCES `active_ingredients` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_drug_interactions_ingredient_b` FOREIGN KEY (`ingredient_b_id`) REFERENCES `active_ingredients` (`id`) ON DELETE RESTRICT;

--
-- Constraints for table `goods_receipts`
--
ALTER TABLE `goods_receipts`
  ADD CONSTRAINT `fk_goods_receipts_location_tenant` FOREIGN KEY (`location_id`,`organization_id`,`organization_unit_id`) REFERENCES `inventory_locations` (`id`, `organization_id`, `organization_unit_id`),
  ADD CONSTRAINT `fk_gr_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `goods_receipts_purchase_order_id_foreign` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `goods_receipt_items`
--
ALTER TABLE `goods_receipt_items`
  ADD CONSTRAINT `fk_gri_product_unit` FOREIGN KEY (`product_id`,`unit_id`) REFERENCES `product_units` (`product_id`, `unit_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `goods_receipt_items_goods_receipt_id_foreign` FOREIGN KEY (`goods_receipt_id`) REFERENCES `goods_receipts` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `goods_receipt_items_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `goods_receipt_items_purchase_order_item_id_foreign` FOREIGN KEY (`purchase_order_item_id`) REFERENCES `purchase_order_items` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `inventory_balances`
--
ALTER TABLE `inventory_balances`
  ADD CONSTRAINT `fk_inventory_balance_batch_org` FOREIGN KEY (`batch_id`,`product_id`,`organization_id`) REFERENCES `product_batches` (`id`, `product_id`, `organization_id`),
  ADD CONSTRAINT `fk_inventory_balance_location_tenant` FOREIGN KEY (`location_id`,`organization_id`,`organization_unit_id`) REFERENCES `inventory_locations` (`id`, `organization_id`, `organization_unit_id`);

--
-- Constraints for table `inventory_layers`
--
ALTER TABLE `inventory_layers`
  ADD CONSTRAINT `fk_inventory_layers_batch_org` FOREIGN KEY (`batch_id`,`product_id`,`organization_id`) REFERENCES `product_batches` (`id`, `product_id`, `organization_id`),
  ADD CONSTRAINT `fk_inventory_layers_location_tenant` FOREIGN KEY (`location_id`,`organization_id`,`organization_unit_id`) REFERENCES `inventory_locations` (`id`, `organization_id`, `organization_unit_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- Constraints for table `inventory_transfers`
--
ALTER TABLE `inventory_transfers`
  ADD CONSTRAINT `fk_inventory_transfer_from_tenant` FOREIGN KEY (`from_location_id`,`organization_id`,`organization_unit_id`) REFERENCES `inventory_locations` (`id`, `organization_id`, `organization_unit_id`),
  ADD CONSTRAINT `fk_inventory_transfer_to_tenant` FOREIGN KEY (`to_location_id`,`organization_id`,`to_organization_unit_id`) REFERENCES `inventory_locations` (`id`, `organization_id`, `organization_unit_id`);

--
-- Constraints for table `inventory_transfer_items`
--
ALTER TABLE `inventory_transfer_items`
  ADD CONSTRAINT `fk_inventory_transfer_item_batch_org` FOREIGN KEY (`batch_id`,`product_id`,`organization_id`) REFERENCES `product_batches` (`id`, `product_id`, `organization_id`),
  ADD CONSTRAINT `fk_inventory_transfer_item_header_tenant` FOREIGN KEY (`transfer_id`,`organization_id`,`organization_unit_id`) REFERENCES `inventory_transfers` (`id`, `organization_id`, `organization_unit_id`);

--
-- Constraints for table `inventory_transfer_item_layers`
--
ALTER TABLE `inventory_transfer_item_layers`
  ADD CONSTRAINT `fk_itil_batch` FOREIGN KEY (`batch_id`,`organization_id`) REFERENCES `product_batches` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_itil_dest_batch` FOREIGN KEY (`destination_batch_id`,`organization_id`) REFERENCES `product_batches` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_itil_item` FOREIGN KEY (`transfer_item_id`) REFERENCES `inventory_transfer_items` (`id`) ON DELETE RESTRICT;

--
-- Constraints for table `prescriptions`
--
ALTER TABLE `prescriptions`
  ADD CONSTRAINT `fk_prescriptions_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_prescriptions_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_prescriptions_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `prescription_items`
--
ALTER TABLE `prescription_items`
  ADD CONSTRAINT `fk_prescription_items_prescription` FOREIGN KEY (`prescription_id`) REFERENCES `prescriptions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_prescription_items_product_unit` FOREIGN KEY (`product_id`,`unit_id`) REFERENCES `product_units` (`product_id`, `unit_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_prescription_items_sale_item` FOREIGN KEY (`sale_item_id`) REFERENCES `sale_items` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `products`
--
ALTER TABLE `products`
  ADD CONSTRAINT `products_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `products_unit_id_foreign` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `product_attributes`
--
ALTER TABLE `product_attributes`
  ADD CONSTRAINT `fk_pa_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `product_batches`
--
ALTER TABLE `product_batches`
  ADD CONSTRAINT `fk_pb_source_batch` FOREIGN KEY (`source_batch_id`) REFERENCES `product_batches` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `product_batches_goods_receipt_item_id_foreign` FOREIGN KEY (`goods_receipt_item_id`) REFERENCES `goods_receipt_items` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `product_batches_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `product_inventory_settings`
--
ALTER TABLE `product_inventory_settings`
  ADD CONSTRAINT `fk_pis_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `product_prices`
--
ALTER TABLE `product_prices`
  ADD CONSTRAINT `fk_product_prices_product_unit` FOREIGN KEY (`product_id`,`unit_id`) REFERENCES `product_units` (`product_id`, `unit_id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `product_recall_batches`
--
ALTER TABLE `product_recall_batches`
  ADD CONSTRAINT `fk_recall_batches_batch` FOREIGN KEY (`batch_id`) REFERENCES `product_batches` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_recall_batches_recall` FOREIGN KEY (`recall_id`) REFERENCES `product_recalls` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `product_recall_products`
--
ALTER TABLE `product_recall_products`
  ADD CONSTRAINT `fk_recall_products_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_recall_products_recall` FOREIGN KEY (`recall_id`) REFERENCES `product_recalls` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `product_units`
--
ALTER TABLE `product_units`
  ADD CONSTRAINT `fk_product_units_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_product_units_unit` FOREIGN KEY (`unit_id`) REFERENCES `units` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `purchase_invoices`
--
ALTER TABLE `purchase_invoices`
  ADD CONSTRAINT `fk_pi_purchase_order` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pi_supplier` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `purchase_invoice_items`
--
ALTER TABLE `purchase_invoice_items`
  ADD CONSTRAINT `fk_pii_invoice` FOREIGN KEY (`purchase_invoice_id`) REFERENCES `purchase_invoices` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pii_po_item` FOREIGN KEY (`purchase_order_item_id`) REFERENCES `purchase_order_items` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pii_product_unit` FOREIGN KEY (`product_id`,`unit_id`) REFERENCES `product_units` (`product_id`, `unit_id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `purchase_invoice_receipt_allocations`
--
ALTER TABLE `purchase_invoice_receipt_allocations`
  ADD CONSTRAINT `fk_pira_gr_item` FOREIGN KEY (`goods_receipt_item_id`) REFERENCES `goods_receipt_items` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pira_invoice_item` FOREIGN KEY (`purchase_invoice_item_id`) REFERENCES `purchase_invoice_items` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `purchase_orders`
--
ALTER TABLE `purchase_orders`
  ADD CONSTRAINT `purchase_orders_supplier_id_foreign` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `purchase_order_items`
--
ALTER TABLE `purchase_order_items`
  ADD CONSTRAINT `fk_poi_product_unit` FOREIGN KEY (`product_id`,`unit_id`) REFERENCES `product_units` (`product_id`, `unit_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `purchase_order_items_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `purchase_order_items_purchase_order_id_foreign` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `purchase_returns`
--
ALTER TABLE `purchase_returns`
  ADD CONSTRAINT `fk_purchase_returns_location_tenant` FOREIGN KEY (`location_id`,`organization_id`,`organization_unit_id`) REFERENCES `inventory_locations` (`id`, `organization_id`, `organization_unit_id`),
  ADD CONSTRAINT `fk_purchase_returns_receipt_tenant` FOREIGN KEY (`goods_receipt_id`,`organization_id`,`organization_unit_id`) REFERENCES `goods_receipts` (`id`, `organization_id`, `organization_unit_id`),
  ADD CONSTRAINT `purchase_returns_goods_receipt_id_foreign` FOREIGN KEY (`goods_receipt_id`) REFERENCES `goods_receipts` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `purchase_returns_supplier_id_foreign` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `purchase_return_items`
--
ALTER TABLE `purchase_return_items`
  ADD CONSTRAINT `fk_purchase_return_items_batch_org` FOREIGN KEY (`batch_id`,`organization_id`) REFERENCES `product_batches` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_purchase_return_items_return_tenant` FOREIGN KEY (`purchase_return_id`,`organization_id`,`organization_unit_id`) REFERENCES `purchase_returns` (`id`, `organization_id`, `organization_unit_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `purchase_return_items_goods_receipt_item_id_foreign` FOREIGN KEY (`goods_receipt_item_id`) REFERENCES `goods_receipt_items` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `sales`
--
ALTER TABLE `sales`
  ADD CONSTRAINT `fk_sales_location_tenant` FOREIGN KEY (`location_id`,`organization_id`,`organization_unit_id`) REFERENCES `inventory_locations` (`id`, `organization_id`, `organization_unit_id`),
  ADD CONSTRAINT `sales_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `sales_audit_logs`
--
ALTER TABLE `sales_audit_logs`
  ADD CONSTRAINT `fk_sales_audit_logs_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `sales_number_reservations`
--
ALTER TABLE `sales_number_reservations`
  ADD CONSTRAINT `fk_sales_number_reservation_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `sales_returns`
--
ALTER TABLE `sales_returns`
  ADD CONSTRAINT `fk_sales_returns_delivery_tenant` FOREIGN KEY (`delivery_id`,`organization_id`,`organization_unit_id`) REFERENCES `deliveries` (`id`, `organization_id`, `organization_unit_id`),
  ADD CONSTRAINT `fk_sales_returns_location_tenant` FOREIGN KEY (`location_id`,`organization_id`,`organization_unit_id`) REFERENCES `inventory_locations` (`id`, `organization_id`, `organization_unit_id`),
  ADD CONSTRAINT `fk_sales_returns_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sales_returns_sale_tenant` FOREIGN KEY (`sale_id`,`organization_id`,`organization_unit_id`) REFERENCES `sales` (`id`, `organization_id`, `organization_unit_id`),
  ADD CONSTRAINT `sales_returns_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `sales_returns_delivery_id_foreign` FOREIGN KEY (`delivery_id`) REFERENCES `deliveries` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `sales_return_items`
--
ALTER TABLE `sales_return_items`
  ADD CONSTRAINT `fk_sales_return_items_batch_org` FOREIGN KEY (`batch_id`,`organization_id`) REFERENCES `product_batches` (`id`, `organization_id`),
  ADD CONSTRAINT `fk_sales_return_items_return_tenant` FOREIGN KEY (`sales_return_id`,`organization_id`,`organization_unit_id`) REFERENCES `sales_returns` (`id`, `organization_id`, `organization_unit_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sales_return_items_sale_item` FOREIGN KEY (`sale_item_id`) REFERENCES `sale_items` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `sales_return_items_delivery_item_id_foreign` FOREIGN KEY (`delivery_item_id`) REFERENCES `delivery_items` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `sale_additional_charges`
--
ALTER TABLE `sale_additional_charges`
  ADD CONSTRAINT `fk_sale_additional_charges_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- Constraints for table `sale_items`
--
ALTER TABLE `sale_items`
  ADD CONSTRAINT `fk_sale_items_batch_org` FOREIGN KEY (`batch_id`,`product_id`,`organization_id`) REFERENCES `product_batches` (`id`, `product_id`, `organization_id`),
  ADD CONSTRAINT `fk_sale_items_product_unit` FOREIGN KEY (`product_id`,`unit_id`) REFERENCES `product_units` (`product_id`, `unit_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sale_items_sale_tenant` FOREIGN KEY (`sale_id`,`organization_id`,`organization_unit_id`) REFERENCES `sales` (`id`, `organization_id`, `organization_unit_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `sale_items_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `sale_payments`
--
ALTER TABLE `sale_payments`
  ADD CONSTRAINT `fk_sale_payments_sale` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `sale_sync_requests`
--
ALTER TABLE `sale_sync_requests`
  ADD CONSTRAINT `sale_sync_requests_sale_id_foreign` FOREIGN KEY (`sale_id`) REFERENCES `sales` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT;

--
-- Constraints for table `stock_movements`
--
ALTER TABLE `stock_movements`
  ADD CONSTRAINT `fk_stock_movements_batch_org` FOREIGN KEY (`batch_id`,`product_id`,`organization_id`) REFERENCES `product_batches` (`id`, `product_id`, `organization_id`),
  ADD CONSTRAINT `fk_stock_movements_location_tenant` FOREIGN KEY (`location_id`,`organization_id`,`organization_unit_id`) REFERENCES `inventory_locations` (`id`, `organization_id`, `organization_unit_id`),
  ADD CONSTRAINT `stock_movements_batch_id_foreign` FOREIGN KEY (`batch_id`) REFERENCES `product_batches` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `stock_movements_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `stock_opnames`
--
ALTER TABLE `stock_opnames`
  ADD CONSTRAINT `fk_stock_opnames_location_tenant` FOREIGN KEY (`location_id`,`organization_id`,`organization_unit_id`) REFERENCES `inventory_locations` (`id`, `organization_id`, `organization_unit_id`);

--
-- Constraints for table `stock_opname_items`
--
ALTER TABLE `stock_opname_items`
  ADD CONSTRAINT `fk_stock_opname_items_batch_org` FOREIGN KEY (`batch_id`,`product_id`,`organization_id`) REFERENCES `product_batches` (`id`, `product_id`, `organization_id`),
  ADD CONSTRAINT `fk_stock_opname_items_opname_tenant` FOREIGN KEY (`stock_opname_id`,`organization_id`,`organization_unit_id`) REFERENCES `stock_opnames` (`id`, `organization_id`, `organization_unit_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `stock_opname_items_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `supplier_payments`
--
ALTER TABLE `supplier_payments`
  ADD CONSTRAINT `supplier_payments_purchase_order_id_foreign` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `supplier_payments_supplier_id_foreign` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `supplier_payment_allocations`
--
ALTER TABLE `supplier_payment_allocations`
  ADD CONSTRAINT `fk_spa_purchase_invoice` FOREIGN KEY (`purchase_invoice_id`) REFERENCES `purchase_invoices` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_spa_supplier_payment` FOREIGN KEY (`supplier_payment_id`) REFERENCES `supplier_payments` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
