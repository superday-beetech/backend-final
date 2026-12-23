-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 23, 2026 at 09:58 PM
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
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_assert_batch_scope` (IN `p_batch_id` BIGINT UNSIGNED, IN `p_organization_id` BIGINT UNSIGNED, IN `p_organization_unit_id` BIGINT UNSIGNED)   BEGIN
    DECLARE v_matches BIGINT DEFAULT 0;

    IF p_batch_id IS NOT NULL THEN
        SELECT COUNT(*) INTO v_matches
        FROM product_batches
        WHERE id = p_batch_id
          AND organization_id = p_organization_id
          AND organization_unit_id = p_organization_unit_id;

        IF v_matches <> 1 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Inventory batch does not belong to the active organization and unit';
        END IF;
    END IF;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `accounting_account_mappings`
--

CREATE TABLE `accounting_account_mappings` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL DEFAULT '0',
  `mapping_key` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_id` bigint UNSIGNED NOT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `accounting_account_mappings`
--

INSERT INTO `accounting_account_mappings` (`id`, `organization_id`, `organization_unit_id`, `mapping_key`, `account_id`, `created_at`, `updated_at`) VALUES
(1, 2, 0, 'inventory_asset', 4, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(2, 2, 0, 'grni', 7, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(3, 2, 0, 'accounts_payable', 6, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(4, 2, 0, 'supplier_advance', 8, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(5, 2, 0, 'input_tax', 5, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(6, 2, 0, 'purchase_price_variance', 13, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(7, 2, 0, 'purchase_expense', 14, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(8, 2, 0, 'purchase_other_charges', 14, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(9, 2, 0, 'cash_account:cash', 1, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(10, 2, 0, 'cash_account:transfer', 2, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(11, 2, 0, 'cash_account:debit', 2, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(12, 2, 0, 'cash_account:credit', 2, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(76, 2, 0, 'accounts_receivable', 3, '2026-12-14 15:08:28', '2026-12-14 15:08:28'),
(77, 2, 0, 'sales_revenue', 10, '2026-12-14 15:08:28', '2026-12-14 15:08:28'),
(88, 2, 0, 'stock_adjustment_gain', 137, '2026-12-18 23:54:17', '2026-12-18 23:54:17'),
(89, 2, 0, 'output_tax', 129, '2026-12-18 23:54:17', '2026-12-18 23:54:17'),
(90, 2, 0, 'cogs', 12, '2026-12-18 23:54:17', '2026-12-18 23:54:17'),
(91, 2, 0, 'stock_adjustment_loss', 139, '2026-12-18 23:54:17', '2026-12-18 23:54:17'),
(93, 2, 0, 'supplier_return_receivable', 132, '2026-12-18 23:54:17', '2026-12-18 23:54:17'),
(94, 2, 0, 'customer_advance', 133, '2026-12-18 23:54:17', '2026-12-18 23:54:17'),
(99, 2, 0, 'operating_expense', 15, '2026-12-18 23:54:17', '2026-12-18 23:54:17'),
(104, 2, 0, 'cash_account:qris', 2, '2026-12-18 23:54:17', '2026-12-19 17:01:31'),
(105, 2, 0, 'cash_account:other', 1, '2026-12-18 23:54:17', '2026-12-18 23:54:17');

-- --------------------------------------------------------

--
-- Table structure for table `accounting_periods`
--

CREATE TABLE `accounting_periods` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `period_year` smallint UNSIGNED NOT NULL,
  `period_month` tinyint UNSIGNED NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `status` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `closed_at` datetime DEFAULT NULL,
  `closed_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `accounting_periods`
--

INSERT INTO `accounting_periods` (`id`, `organization_id`, `organization_unit_id`, `period_year`, `period_month`, `start_date`, `end_date`, `status`, `closed_at`, `closed_by`, `created_at`, `updated_at`) VALUES
(1, 2, 3, 2026, 12, '2026-12-01', '2026-12-31', 'open', NULL, NULL, '2026-12-19 15:32:45', '2026-12-19 15:32:45');

-- --------------------------------------------------------

--
-- Table structure for table `account_types`
--

CREATE TABLE `account_types` (
  `id` tinyint UNSIGNED NOT NULL,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `normal_balance` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` smallint UNSIGNED NOT NULL DEFAULT '0',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `account_types`
--

INSERT INTO `account_types` (`id`, `code`, `name`, `normal_balance`, `description`, `is_active`, `sort_order`, `created_at`, `updated_at`) VALUES
(1, 'asset', 'Aset', 'debit', 'Sumber daya yang dimiliki entitas', 1, 1, NULL, NULL),
(2, 'liability', 'Liabilitas', 'credit', 'Kewajiban kepada pihak ketiga', 1, 2, NULL, NULL),
(3, 'equity', 'Ekuitas', 'credit', 'Hak pemilik atas aset', 1, 3, NULL, NULL),
(4, 'revenue', 'Pendapatan', 'credit', 'Arus masuk manfaat ekonomi', 1, 4, NULL, NULL),
(5, 'expense', 'Beban', 'debit', 'Arus keluar manfaat ekonomi', 1, 6, NULL, NULL),
(6, 'contra_asset', 'Aset Kontra', 'credit', 'Akun kontra aset', 1, 6, NULL, NULL),
(7, 'contra_revenue', 'Kontra Pendapatan', 'debit', 'Pengurang pendapatan, seperti retur penjualan', 1, 5, NULL, NULL);

--
-- Triggers `account_types`
--
DELIMITER $$
CREATE TRIGGER `trg_account_types_guard_delete` BEFORE DELETE ON `account_types` FOR EACH ROW BEGIN
    DECLARE v_coa_id BIGINT UNSIGNED DEFAULT NULL;

    SELECT id
      INTO v_coa_id
      FROM chart_of_accounts
     WHERE account_type_id = OLD.id
     LIMIT 1
     FOR UPDATE;

    IF v_coa_id IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Account type is referenced by chart of accounts and cannot be deleted';
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_account_types_guard_update` BEFORE UPDATE ON `account_types` FOR EACH ROW BEGIN
    DECLARE v_coa_id BIGINT UNSIGNED DEFAULT NULL;
    DECLARE v_is_referenced TINYINT(1) DEFAULT 0;

    SELECT id
      INTO v_coa_id
      FROM chart_of_accounts
     WHERE account_type_id = OLD.id
     LIMIT 1
     FOR UPDATE;

    SET v_is_referenced = (v_coa_id IS NOT NULL);

    IF v_is_referenced = 1
       AND (
           OLD.id <> NEW.id
           OR BINARY OLD.code <> BINARY NEW.code
           OR BINARY OLD.normal_balance <> BINARY NEW.normal_balance
           OR OLD.is_active <> NEW.is_active
       ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Referenced account type identity, code, normal balance, and active state are immutable';
    END IF;
END
$$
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
-- Table structure for table `cashier_shifts`
--

CREATE TABLE `cashier_shifts` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `cashier_user_id` bigint UNSIGNED NOT NULL,
  `shift_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `opened_at` datetime NOT NULL,
  `opening_cash` decimal(18,2) NOT NULL DEFAULT '0.00',
  `closed_at` datetime DEFAULT NULL,
  `closing_cash` decimal(18,2) DEFAULT NULL,
  `expected_cash` decimal(18,2) DEFAULT NULL,
  `cash_difference` decimal(18,2) DEFAULT NULL,
  `total_cash_in` decimal(18,2) NOT NULL DEFAULT '0.00',
  `total_cash_out` decimal(18,2) NOT NULL DEFAULT '0.00',
  `total_non_cash_in` decimal(18,2) NOT NULL DEFAULT '0.00',
  `total_non_cash_out` decimal(18,2) NOT NULL DEFAULT '0.00',
  `opening_note` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `closing_note` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `opened_by` bigint UNSIGNED NOT NULL,
  `closed_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `active_cashier_user_id` bigint UNSIGNED GENERATED ALWAYS AS ((case when (`status` = _utf8mb4'open') then `cashier_user_id` else NULL end)) STORED
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `cashier_shifts`
--

INSERT INTO `cashier_shifts` (`id`, `organization_id`, `organization_unit_id`, `cashier_user_id`, `shift_number`, `status`, `opened_at`, `opening_cash`, `closed_at`, `closing_cash`, `expected_cash`, `cash_difference`, `total_cash_in`, `total_cash_out`, `total_non_cash_in`, `total_non_cash_out`, `opening_note`, `closing_note`, `opened_by`, `closed_by`, `created_at`, `updated_at`) VALUES
(1, 2, 3, 1, 'SH-CABMAJ-20261218-96891', 'closed', '2026-12-18 18:56:15', 100000.00, '2026-12-19 15:31:42', 100000.00, 100000.00, 0.00, 0.00, 0.00, 0.00, 0.00, 'test pertama', NULL, 1, 1, '2026-12-18 18:56:15', '2026-12-19 15:31:42'),
(2, 2, 3, 1, 'SH-CABMAJ-20261219-19789', 'open', '2026-12-19 17:53:26', 20000.00, NULL, NULL, NULL, NULL, 0.00, 0.00, 0.00, 0.00, NULL, NULL, 1, NULL, '2026-12-19 17:53:26', '2026-12-19 17:53:26');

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
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `cashier_shift_id` bigint UNSIGNED DEFAULT NULL
) ;

--
-- Dumping data for table `cash_transactions`
--

INSERT INTO `cash_transactions` (`id`, `transaction_number`, `transaction_date`, `transaction_type`, `reference_type`, `reference_id`, `description`, `amount`, `payment_method`, `created_by`, `created_at`, `organization_id`, `organization_unit_id`, `cashier_shift_id`) VALUES
(10, 'CASH-CP-CABMAJ-20261219-000001', '2026-12-19 00:00:00', 'in', 'customer_payment', 6, 'Pembayaran pelanggan: abce', 123.00, 'cash', 1, '2026-12-19 15:32:45', 2, 3, NULL),
(11, 'CT-CABMAJ-20261220-000001', '2026-12-20 20:39:53', 'in', 'sale', 35, 'Pembayaran POS POS-CABMAJ-20261220-000002', 2400.00, 'cash', 1, '2026-12-20 20:39:53', 2, 3, 2),
(12, 'CT-CABMAJ-20261220-000002', '2026-12-20 21:05:34', 'in', 'sale', 36, 'Pembayaran POS POS-CABMAJ-20261220-000003', 1200.00, 'cash', 1, '2026-12-20 21:05:34', 2, 3, 2),
(13, 'CT-CABMAJ-20261220-000003', '2026-12-20 22:32:55', 'in', 'sale', 37, 'Pembayaran POS POS-CABMAJ-20261220-000004', 1200.00, 'cash', 1, '2026-12-20 22:32:55', 2, 3, 2),
(14, 'CT-CABMAJ-20261220-000004', '2026-12-20 23:14:39', 'in', 'sale', 38, 'Pembayaran POS POS-CABMAJ-20261220-000005', 1200.00, 'cash', 1, '2026-12-20 23:14:39', 2, 3, 2),
(15, 'CT-CABMAJ-20261220-000005', '2026-12-20 23:25:27', 'in', 'sale', 39, 'Pembayaran POS POS-CABMAJ-20261220-000006', 1210.99, 'cash', 1, '2026-12-20 23:25:27', 2, 3, 2),
(16, 'CT-CABMAJ-20261220-000006', '2026-12-20 23:36:09', 'in', 'sale', 40, 'Pembayaran POS POS-CABMAJ-20261220-000007', 22700.00, 'cash', 1, '2026-12-20 23:36:09', 2, 3, 2),
(17, 'CT-CABMAJ-20261221-000001', '2026-12-21 00:02:30', 'in', 'sale', 41, 'Pembayaran POS POS-CABMAJ-20261221-000001', 1200.00, 'cash', 1, '2026-12-21 00:02:30', 2, 3, 2),
(18, 'CT-CABMAJ-20261221-000002', '2026-12-21 00:03:20', 'in', 'sale', 42, 'Pembayaran POS POS-CABMAJ-20261221-000002', 1233.99, 'cash', 1, '2026-12-21 00:03:20', 2, 3, 2),
(19, 'CASH-SP-CABMAJ-20261222-000001', '2026-12-22 00:00:00', 'out', 'supplier_payment', 1, 'Pembayaran supplier: KIMIA FARMA', 5600.00, 'transfer', 1, '2026-12-22 17:46:35', 2, 3, NULL),
(20, 'CASH-SP-CABMAJ-20261222-000002', '2026-12-22 00:00:00', 'out', 'supplier_payment', 2, 'Pembayaran supplier: KIMIA FARMA', 700.00, 'transfer', 1, '2026-12-22 22:20:18', 2, 3, NULL),
(21, 'CASH-SP-CABMAJ-20261223-000001', '2026-12-23 00:00:00', 'out', 'supplier_payment', 3, 'Pembayaran supplier: PT Angkasa', 500.00, 'cash', 1, '2026-12-23 11:44:45', 2, 3, NULL),
(22, 'CASH-SP-CABMAJ-20261224-000001', '2026-12-24 00:00:00', 'out', 'supplier_payment', 4, 'Pembayaran supplier: PT Angkasa', 3600.00, 'cash', 1, '2026-12-24 04:57:56', 2, 3, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `cash_transfers`
--

CREATE TABLE `cash_transfers` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `transfer_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `transfer_date` date NOT NULL,
  `from_payment_method` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `to_payment_method` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(18,2) NOT NULL,
  `fee_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `fee_payment_method` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reference_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `posted_at` datetime DEFAULT NULL,
  `posted_by` bigint UNSIGNED DEFAULT NULL,
  `created_by` bigint UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Triggers `cash_transfers`
--
DELIMITER $$
CREATE TRIGGER `trg_cash_transfers_guard_delete` BEFORE DELETE ON `cash_transfers` FOR EACH ROW BEGIN
    IF OLD.status = 'posted' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Posted cash transfers cannot be deleted';
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_cash_transfers_guard_insert` BEFORE INSERT ON `cash_transfers` FOR EACH ROW BEGIN
    IF NEW.status = 'posted' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Cash transfer must be created as draft before posting';
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_cash_transfers_guard_update` BEFORE UPDATE ON `cash_transfers` FOR EACH ROW BEGIN
    DECLARE v_journal_count BIGINT DEFAULT 0;

    IF OLD.status = 'posted' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Posted cash transfers are immutable';
    END IF;

    IF NEW.organization_id <> OLD.organization_id
       OR NEW.organization_unit_id <> OLD.organization_unit_id
       OR NEW.transfer_number <> OLD.transfer_number
       OR NEW.transfer_date <> OLD.transfer_date
       OR NEW.from_payment_method <> OLD.from_payment_method
       OR NEW.to_payment_method <> OLD.to_payment_method
       OR NEW.amount <> OLD.amount
       OR NEW.fee_amount <> OLD.fee_amount
       OR NOT (NEW.fee_payment_method <=> OLD.fee_payment_method)
       OR NOT (NEW.reference_number <=> OLD.reference_number)
       OR NOT (NEW.notes <=> OLD.notes)
       OR NEW.created_by <> OLD.created_by
       OR NEW.created_at <> OLD.created_at THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Cash transfer details are immutable after creation';
    END IF;

    IF NEW.status <> OLD.status
       AND NOT (OLD.status = 'draft' AND NEW.status = 'posted') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Cash transfer status transition is not allowed';
    END IF;

    IF NEW.status = 'posted'
       AND (NEW.posted_at IS NULL OR NEW.posted_by IS NULL) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Posted cash transfer requires posting metadata';
    END IF;

    IF NEW.status = 'posted' THEN
        SELECT COUNT(*)
          INTO v_journal_count
          FROM journal_entries
         WHERE source_type = 'cash_transfer'
           AND source_id = OLD.id
           AND organization_id = OLD.organization_id
           AND organization_unit_id = OLD.organization_unit_id
           AND journal_code = 'cash_transfer_post'
           AND status = 'posted';

        IF v_journal_count <> 1 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Cash transfer cannot be posted without its posted journal';
        END IF;
    END IF;
END
$$
DELIMITER ;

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
-- Table structure for table `chart_of_accounts`
--

CREATE TABLE `chart_of_accounts` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `code` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_type_id` tinyint UNSIGNED NOT NULL,
  `normal_balance` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `parent_id` bigint UNSIGNED DEFAULT NULL,
  `is_system` tinyint(1) NOT NULL DEFAULT '0',
  `allow_posting` tinyint(1) NOT NULL DEFAULT '1',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `description` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `chart_of_accounts`
--

INSERT INTO `chart_of_accounts` (`id`, `organization_id`, `code`, `name`, `account_type`, `account_type_id`, `normal_balance`, `parent_id`, `is_system`, `allow_posting`, `is_active`, `description`, `created_by`, `updated_by`, `created_at`, `updated_at`) VALUES
(1, 2, '1010', 'Kas', 'asset', 1, 'debit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(2, 2, '1020', 'Bank', 'asset', 1, 'debit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(3, 2, '1100', 'Piutang Usaha', 'asset', 1, 'debit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(4, 2, '1200', 'Persediaan', 'asset', 1, 'debit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(5, 2, '1300', 'Pajak Masukan', 'asset', 1, 'debit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(6, 2, '2100', 'Utang Usaha', 'liability', 2, 'credit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(7, 2, '2110', 'Barang Diterima Belum Ditagih (GRNI)', 'liability', 2, 'credit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(8, 2, '2120', 'Uang Muka Pembelian', 'asset', 1, 'debit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(9, 2, '3000', 'Modal', 'equity', 3, 'credit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(10, 2, '4000', 'Penjualan', 'revenue', 4, 'credit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(11, 2, '4100', 'Retur Penjualan', 'contra_revenue', 7, 'debit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(12, 2, '5000', 'Harga Pokok Penjualan', 'expense', 5, 'debit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(13, 2, '5100', 'Selisih Harga Pembelian', 'expense', 5, 'debit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(14, 2, '6000', 'Pembelian Non-Persediaan', 'expense', 5, 'debit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(15, 2, '6100', 'Beban Operasional', 'expense', 5, 'debit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-13 19:18:21', '2026-12-13 19:18:21'),
(129, 2, '2200', 'Utang Pajak Keluaran', 'liability', 2, 'credit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-18 23:54:17', '2026-12-18 23:54:17'),
(132, 2, '2130', 'Piutang Retur Pembelian', 'asset', 1, 'debit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-18 23:54:17', '2026-12-18 23:54:17'),
(133, 2, '2300', 'Uang Muka Pelanggan', 'liability', 2, 'credit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-18 23:54:17', '2026-12-18 23:54:17'),
(137, 2, '4200', 'Keuntungan Selisih Persediaan', 'revenue', 4, 'credit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-18 23:54:17', '2026-12-18 23:54:17'),
(139, 2, '5200', 'Beban Selisih Persediaan', 'expense', 5, 'debit', NULL, 1, 1, 1, NULL, NULL, NULL, '2026-12-18 23:54:17', '2026-12-18 23:54:17');

--
-- Triggers `chart_of_accounts`
--
DELIMITER $$
CREATE TRIGGER `trg_coa_account_type_guard_insert` BEFORE INSERT ON `chart_of_accounts` FOR EACH ROW BEGIN
    DECLARE v_code VARCHAR(30) DEFAULT NULL;
    DECLARE v_normal_balance VARCHAR(10) DEFAULT NULL;

    SELECT code, normal_balance
      INTO v_code, v_normal_balance
      FROM account_types
     WHERE id = NEW.account_type_id
       AND is_active = 1
     LIMIT 1
     FOR UPDATE;

    IF v_code IS NULL
       OR BINARY NEW.account_type <> BINARY v_code
       OR BINARY NEW.normal_balance <> BINARY v_normal_balance THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Chart of account type does not match account type master';
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_coa_account_type_guard_update` BEFORE UPDATE ON `chart_of_accounts` FOR EACH ROW BEGIN
    DECLARE v_code VARCHAR(30) DEFAULT NULL;
    DECLARE v_normal_balance VARCHAR(10) DEFAULT NULL;

    SELECT code, normal_balance
      INTO v_code, v_normal_balance
      FROM account_types
     WHERE id = NEW.account_type_id
       AND is_active = 1
     LIMIT 1
     FOR UPDATE;

    IF v_code IS NULL
       OR BINARY NEW.account_type <> BINARY v_code
       OR BINARY NEW.normal_balance <> BINARY v_normal_balance THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Chart of account type does not match account type master';
    END IF;
END
$$
DELIMITER ;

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
(3, 'CUS-CNA-00002', NULL, NULL, 'ADI', 'Individu', 9, '099898', 'adi@gmail.com', 'ajhsjahsjahsas', 1, 1, NULL, '2026-12-10 00:14:56', '2026-12-10 00:14:56', 2),
(4, 'CUS-CNA-00003', NULL, NULL, 'UMKM Angkasa', 'UMKM', 5, '08888888', 'cus@gmail.com', 'angkasa', 1, 1, NULL, '2026-12-19 17:03:42', '2026-12-19 17:03:42', 2);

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
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `cashier_shift_id` bigint UNSIGNED DEFAULT NULL
) ;

--
-- Dumping data for table `customer_payments`
--

INSERT INTO `customer_payments` (`id`, `payment_number`, `customer_id`, `sale_id`, `distribution_order_id`, `payment_date`, `amount`, `payment_method`, `reference_number`, `notes`, `created_by`, `created_at`, `updated_at`, `organization_id`, `organization_unit_id`, `cashier_shift_id`) VALUES
(6, 'CP-CABMAJ-20261219-000001', 1, NULL, NULL, '2026-12-19', 123.00, 'cash', NULL, NULL, 1, NULL, NULL, 2, 3, NULL);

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
('cash_transaction', '20261220', 2, 3, '', 7, '2026-12-20 20:39:53', '2026-12-20 23:36:09'),
('cash_transaction', '20261221', 2, 3, '', 3, '2026-12-21 00:02:30', '2026-12-21 00:03:20'),
('customer_payment', '20261219', 2, 3, '', 2, '2026-12-19 15:32:44', '2026-12-19 15:32:44'),
('good_receipt', '20261207', 2, 3, '', 5, '2026-12-07 12:44:12', '2026-12-07 20:11:42'),
('good_receipt', '20261211', 2, 3, '', 4, '2026-12-11 03:39:41', '2026-12-11 04:05:07'),
('good_receipt', '20261213', 2, 3, '', 3, '2026-12-13 00:48:52', '2026-12-13 05:52:38'),
('good_receipt', '20261219', 2, 3, '', 2, '2026-12-19 16:57:11', '2026-12-19 16:57:11'),
('good_receipt', '20261220', 2, 3, '', 2, '2026-12-20 14:21:59', '2026-12-20 14:21:59'),
('good_receipt', '20261222', 2, 3, '', 5, '2026-12-22 11:58:05', '2026-12-22 15:39:54'),
('good_receipt', '20261223', 2, 3, '', 3, '2026-12-23 20:24:22', '2026-12-23 21:12:23'),
('good_receipt', '20261224', 2, 3, '', 4, '2026-12-24 00:23:20', '2026-12-24 01:27:49'),
('inventory', '20261130', 0, 0, 'CAB-MAJ', 2, '2026-11-30 00:51:59', '2026-11-30 00:51:59'),
('purchase_invoice', '20261207', 2, 3, '', 2, '2026-12-07 19:40:45', '2026-12-07 19:40:45'),
('purchase_invoice', '20261211', 2, 3, '', 2, '2026-12-11 03:59:06', '2026-12-11 03:59:06'),
('purchase_invoice', '20261213', 2, 3, '', 2, '2026-12-13 11:00:50', '2026-12-13 11:00:50'),
('purchase_invoice', '20261222', 2, 3, '', 5, '2026-12-22 16:36:48', '2026-12-22 22:20:50'),
('purchase_invoice', '20261223', 2, 3, '', 2, '2026-12-23 20:25:04', '2026-12-23 20:25:04'),
('purchase_invoice', '20261224', 2, 3, '', 3, '2026-12-24 03:56:21', '2026-12-24 04:29:23'),
('purchase_order', '20261213', 2, 3, '', 4, '2026-12-13 05:48:02', '2026-12-13 05:48:02'),
('purchase_order', '20261219', 2, 3, '', 2, '2026-12-19 16:56:35', '2026-12-19 16:56:35'),
('purchase_order', '20261222', 2, 3, '', 2, '2026-12-22 11:56:03', '2026-12-22 11:56:03'),
('sales', '20261130', 2, 3, '', 6, '2026-11-30 00:50:15', '2026-11-30 19:31:15'),
('sales', '20261201', 2, 3, '', 6, '2026-12-01 09:06:38', '2026-12-01 13:59:59'),
('sales', '20261202', 2, 3, '', 3, '2026-12-02 05:07:37', '2026-12-02 05:10:22'),
('sales', '20261204', 2, 3, '', 8, '2026-12-04 02:23:50', '2026-12-04 08:49:44'),
('sales', '20261205', 2, 3, '', 2, '2026-12-05 09:14:14', '2026-12-05 09:14:14'),
('sales', '20261208', 2, 3, '', 2, '2026-12-08 21:53:12', '2026-12-08 21:53:12'),
('sales', '20261211', 2, 3, '', 3, '2026-12-11 17:56:26', '2026-12-11 19:47:52'),
('sales', '20261218', 2, 3, '', 3, '2026-12-18 08:48:59', '2026-12-18 22:26:34'),
('sales', '20261219', 2, 3, '', 8, '2026-12-19 14:22:25', '2026-12-19 19:54:05'),
('sales', '20261220', 2, 3, '', 8, '2026-12-20 14:16:12', '2026-12-20 23:35:04'),
('sales', '20261221', 2, 3, '', 5, '2026-12-21 00:02:14', '2026-12-21 14:22:52'),
('supplier_payment', '20261222', 2, 3, '', 3, '2026-12-22 17:46:35', '2026-12-22 22:20:18'),
('supplier_payment', '20261223', 2, 3, '', 2, '2026-12-23 11:44:45', '2026-12-23 11:44:45'),
('supplier_payment', '20261224', 2, 3, '', 2, '2026-12-24 04:57:56', '2026-12-24 04:57:56');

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
('cash_transfer', 'CFT', 1, '2026-12-15 00:00:00', '2026-12-15 00:00:00'),
('checkout', 'CO', 1, '2026-12-02 13:32:56', '2026-12-02 13:32:56'),
('customer_payment', 'CP', 1, '2026-12-02 13:32:56', '2026-12-02 13:32:56'),
('distribution', 'DST', 1, '2026-11-30 00:40:10', '2026-11-30 00:40:10'),
('expense', 'EXP', 1, '2026-12-24 00:00:00', '2026-12-24 00:00:00'),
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
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `cashier_shift_id` bigint UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  `void_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `voided_by` bigint UNSIGNED DEFAULT NULL,
  `voided_at` datetime DEFAULT NULL,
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

INSERT INTO `goods_receipts` (`id`, `receipt_number`, `purchase_order_id`, `supplier_id`, `received_date`, `supplier_delivery_number`, `status`, `void_reason`, `voided_by`, `voided_at`, `notes`, `created_by`, `updated_by`, `created_at`, `updated_at`, `organization_id`, `organization_unit_id`, `location_id`, `deleted_at`, `deleted_by`) VALUES
(12, 'GR-CABMAJ-20261211-000001', 8, 3, '2026-12-11', 'SJ-001', 'posted', NULL, NULL, NULL, 'baru 10', 1, 1, '2026-12-11 03:39:41', '2026-12-11 03:40:05', 2, 3, 1, NULL, NULL),
(13, 'GR-CABMAJ-20261211-000002', 8, 3, '2026-12-11', 'SJ-0213', 'posted', NULL, NULL, NULL, NULL, 1, 1, '2026-12-11 04:04:18', '2026-12-11 04:04:44', 2, 3, 1, NULL, NULL),
(14, 'GR-CABMAJ-20261211-000003', 8, 3, '2026-12-11', 'SJ-0023', 'draft', NULL, NULL, NULL, NULL, 1, 1, '2026-12-11 04:05:07', '2026-12-11 04:05:07', 2, 3, 1, NULL, NULL),
(15, 'GR-CABMAJ-20261213-000001', 8, 3, '2026-12-13', 'AAasas', 'posted', NULL, NULL, NULL, NULL, 1, 1, '2026-12-13 00:48:52', '2026-12-13 00:57:05', 2, 3, 1, NULL, NULL),
(16, 'GR-CABMAJ-20261213-000002', 11, 2, '2026-12-13', NULL, 'posted', NULL, NULL, NULL, NULL, 1, 1, '2026-12-13 05:52:38', '2026-12-13 10:59:38', 2, 3, 1, NULL, NULL),
(17, 'GR-CABMAJ-20261219-000001', 12, 2, '2026-12-19', 'SJ-AAA-001', 'draft', NULL, NULL, NULL, NULL, 1, 1, '2026-12-19 16:57:11', '2026-12-19 16:57:11', 2, 3, 1, NULL, NULL),
(18, 'GR-CABMAJ-20261220-000001', 12, 2, '2026-12-20', NULL, 'draft', NULL, NULL, NULL, NULL, 1, 1, '2026-12-20 14:21:59', '2026-12-20 14:21:59', 2, 3, 1, NULL, NULL),
(19, 'GR-CABMAJ-20261222-000001', 13, 4, '2026-12-22', 'SJ-22122026-0001', 'posted', NULL, NULL, NULL, 'diterima 3 barang', 1, 1, '2026-12-22 11:58:05', '2026-12-22 11:58:34', 2, 3, 1, NULL, NULL),
(20, 'GR-CABMAJ-20261222-000002', 13, 4, '2026-12-22', NULL, 'posted', NULL, NULL, NULL, NULL, 1, 1, '2026-12-22 12:06:29', '2026-12-23 21:19:19', 2, 3, 1, NULL, NULL),
(21, 'GR-CABMAJ-20261222-000003', 13, 4, '2026-12-22', NULL, 'posted', NULL, NULL, NULL, NULL, 1, 1, '2026-12-22 12:15:37', '2026-12-22 15:33:49', 2, 3, 1, NULL, NULL),
(22, 'GR-CABMAJ-20261222-000004', 13, 4, '2026-12-22', NULL, 'posted', NULL, NULL, NULL, NULL, 1, 1, '2026-12-22 15:39:54', '2026-12-22 15:40:18', 2, 3, 1, NULL, NULL),
(23, 'GR-CABMAJ-20261223-000001', 13, 4, '2026-12-23', NULL, 'posted', NULL, NULL, NULL, NULL, 1, 1, '2026-12-23 20:24:22', '2026-12-23 20:24:39', 2, 3, 1, NULL, NULL),
(24, 'GR-CABMAJ-20261223-000002', 13, 4, '2026-12-23', '1234', 'posted', NULL, NULL, NULL, '1234', 1, 1, '2026-12-23 21:12:23', '2026-12-23 21:12:46', 2, 3, 1, NULL, NULL),
(25, 'GR-CABMAJ-20261224-000001', 13, 4, '2026-12-24', NULL, 'posted', NULL, NULL, NULL, NULL, 1, 1, '2026-12-24 00:23:20', '2026-12-24 00:23:40', 2, 3, 1, NULL, NULL),
(26, 'GR-CABMAJ-20261224-000002', 13, 4, '2026-12-24', NULL, 'posted', NULL, NULL, NULL, NULL, 1, 1, '2026-12-24 00:28:27', '2026-12-24 00:28:42', 2, 3, 1, NULL, NULL),
(27, 'GR-CABMAJ-20261224-000003', 13, 4, '2026-12-24', NULL, 'posted', NULL, NULL, NULL, NULL, 1, 1, '2026-12-24 01:27:49', '2026-12-24 01:28:02', 2, 3, 1, NULL, NULL);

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
  `unit_cost` decimal(18,6) NOT NULL DEFAULT '0.000000',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

--
-- Dumping data for table `goods_receipt_items`
--

INSERT INTO `goods_receipt_items` (`id`, `goods_receipt_id`, `purchase_order_item_id`, `product_id`, `quantity_received`, `unit_id`, `conversion_factor`, `batch_number`, `expired_at`, `unit_cost`, `notes`, `created_at`, `updated_at`) VALUES
(30, 12, 30, 19, 10.000, 3, 1.000000, NULL, NULL, 700.000000, NULL, '2026-12-11 03:39:41', '2026-12-11 03:39:41'),
(31, 13, 30, 19, 7.000, 3, 1.000000, NULL, NULL, 700.000000, NULL, '2026-12-11 04:04:18', '2026-12-11 04:04:18'),
(32, 14, 30, 19, 2.000, 3, 1.000000, NULL, NULL, 700.000000, NULL, '2026-12-11 04:05:07', '2026-12-11 04:05:07'),
(33, 15, 30, 19, 1.000, 3, 1.000000, NULL, NULL, 700.000000, NULL, '2026-12-13 00:48:52', '2026-12-13 00:48:52'),
(34, 16, 33, 23, 2.000, 3, 1.000000, NULL, NULL, 800.000000, NULL, '2026-12-13 05:52:38', '2026-12-13 05:52:38'),
(35, 17, 34, 22, 2.000, 3, 1.000000, NULL, NULL, 600.000000, NULL, '2026-12-19 16:57:11', '2026-12-19 16:57:11'),
(36, 18, 34, 22, 1.000, 3, 1.000000, NULL, NULL, 600.000000, NULL, '2026-12-20 14:21:59', '2026-12-20 14:21:59'),
(37, 19, 35, 12, 3.000, 3, 1.000000, NULL, NULL, 500.000000, NULL, '2026-12-22 11:58:05', '2026-12-22 11:58:05'),
(38, 20, 35, 12, 2.000, 3, 1.000000, NULL, NULL, 500.000000, NULL, '2026-12-22 12:06:29', '2026-12-22 12:06:29'),
(39, 21, 35, 12, 1.000, 3, 1.000000, NULL, NULL, 500.000000, NULL, '2026-12-22 12:15:37', '2026-12-22 12:15:37'),
(40, 22, 35, 12, 1.000, 3, 1.000000, NULL, NULL, 500.000000, NULL, '2026-12-22 15:39:54', '2026-12-22 15:39:54'),
(41, 23, 35, 12, 2.000, 3, 1.000000, NULL, NULL, 450.000000, NULL, '2026-12-23 20:24:22', '2026-12-23 20:24:22'),
(42, 24, 35, 12, 1.000, 3, 1.000000, NULL, NULL, 450.000000, NULL, '2026-12-23 21:12:23', '2026-12-23 21:12:23'),
(43, 25, 35, 12, 5.000, 3, 1.000000, NULL, NULL, 450.000000, NULL, '2026-12-24 00:23:20', '2026-12-24 00:23:20'),
(44, 26, 35, 12, 3.000, 3, 1.000000, NULL, NULL, 450.000000, NULL, '2026-12-24 00:28:27', '2026-12-24 00:28:27'),
(45, 27, 35, 12, 11.000, 3, 1.000000, NULL, NULL, 450.000000, NULL, '2026-12-24 01:27:49', '2026-12-24 01:27:49');

-- --------------------------------------------------------

--
-- Table structure for table `goods_receipt_item_lines`
--

CREATE TABLE `goods_receipt_item_lines` (
  `id` bigint UNSIGNED NOT NULL,
  `goods_receipt_item_id` bigint UNSIGNED NOT NULL,
  `batch_number` varchar(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Nomor batch dari pabrik/supplier (opsional)',
  `serial_number` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Terisi untuk produk serial; quantity otomatis 1',
  `expired_at` date DEFAULT NULL,
  `quantity` decimal(18,3) NOT NULL COMMENT 'Dalam satuan dokumen GR (sama dengan quantity_received)',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ;

--
-- Dumping data for table `goods_receipt_item_lines`
--

INSERT INTO `goods_receipt_item_lines` (`id`, `goods_receipt_item_id`, `batch_number`, `serial_number`, `expired_at`, `quantity`, `created_at`, `updated_at`) VALUES
(1, 37, 'BATCH-VIT-001', NULL, '2026-12-22', 3.000, '2026-12-22 11:58:34', '2026-12-22 11:58:34'),
(2, 39, 'BATCH-VIT-002', NULL, '2026-12-31', 1.000, '2026-12-22 15:33:49', '2026-12-22 15:33:49'),
(3, 40, 'BATCH-VIT-003', NULL, '2026-12-25', 1.000, '2026-12-22 15:40:18', '2026-12-22 15:40:18'),
(4, 41, 'BTCH-RABU', NULL, '2026-12-31', 2.000, '2026-12-23 20:24:39', '2026-12-23 20:24:39'),
(5, 42, '1234', NULL, '2026-12-31', 1.000, '2026-12-23 21:12:46', '2026-12-23 21:12:46'),
(6, 38, '987', NULL, '2026-12-31', 2.000, '2026-12-23 21:19:19', '2026-12-23 21:19:19'),
(7, 43, 'lima wae heula', NULL, '2026-12-31', 5.000, '2026-12-24 00:23:40', '2026-12-24 00:23:40'),
(8, 44, 'tilu deui', NULL, '2026-12-31', 3.000, '2026-12-24 00:28:42', '2026-12-24 00:28:42'),
(9, 45, '11', NULL, '2026-12-24', 11.000, '2026-12-24 01:28:02', '2026-12-24 01:28:02');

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
(1, 2, 3, 1, 19, 48, 1.000, 0.000, 1.000, 700.000000, '2026-12-11 03:40:05', '2026-12-21 00:03:20'),
(2, 2, 3, 1, 19, 49, 6.000, 0.000, 6.000, 700.000000, '2026-12-11 04:04:44', '2026-12-13 01:36:44'),
(3, 2, 3, 1, 19, 55, 0.000, 0.000, 0.000, 700.000000, '2026-12-13 00:57:05', '2026-12-13 01:16:23'),
(4, 2, 3, 2, 19, 55, 1.000, 0.000, 1.000, 700.000000, '2026-12-13 01:16:23', '2026-12-13 01:16:23'),
(5, 2, 3, 2, 19, 49, 1.000, 0.000, 1.000, 700.000000, '2026-12-13 01:36:44', '2026-12-13 01:36:44'),
(6, 2, 3, 1, 23, 56, 0.000, 0.000, 0.000, 800.000000, '2026-12-13 10:59:38', '2026-12-20 23:36:09'),
(7, 2, 3, 1, 12, 57, 3.000, 0.000, 3.000, 500.000000, '2026-12-22 11:58:34', '2026-12-22 11:58:34'),
(8, 2, 3, 1, 12, 58, 1.000, 0.000, 1.000, 500.000000, '2026-12-22 15:33:49', '2026-12-22 15:33:49'),
(9, 2, 3, 1, 12, 59, 1.000, 0.000, 1.000, 500.000000, '2026-12-22 15:40:18', '2026-12-22 15:40:18'),
(10, 2, 3, 1, 12, 60, 2.000, 0.000, 2.000, 450.000000, '2026-12-23 20:24:39', '2026-12-23 20:24:39'),
(11, 2, 3, 1, 12, 61, 1.000, 0.000, 1.000, 450.000000, '2026-12-23 21:12:46', '2026-12-23 21:12:46'),
(12, 2, 3, 1, 12, 62, 2.000, 0.000, 2.000, 500.000000, '2026-12-23 21:19:19', '2026-12-23 21:19:19'),
(13, 2, 3, 1, 12, 63, 5.000, 0.000, 5.000, 450.000000, '2026-12-24 00:23:40', '2026-12-24 00:23:40'),
(14, 2, 3, 1, 12, 64, 3.000, 0.000, 3.000, 450.000000, '2026-12-24 00:28:42', '2026-12-24 00:28:42'),
(15, 2, 3, 1, 12, 65, 11.000, 0.000, 11.000, 450.000000, '2026-12-24 01:28:02', '2026-12-24 01:28:02');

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
  `source_type` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `source_id` bigint UNSIGNED DEFAULT NULL,
  `source_quantity` decimal(18,3) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ;

--
-- Dumping data for table `inventory_layers`
--

INSERT INTO `inventory_layers` (`id`, `organization_id`, `organization_unit_id`, `location_id`, `product_id`, `batch_id`, `quantity_on_hand`, `unit_cost`, `received_at`, `expired_at`, `source_type`, `source_id`, `source_quantity`, `created_at`, `updated_at`) VALUES
(1, 2, 3, 1, 19, 48, 1.000, 700.000000, '2026-12-11 03:40:05', '2027-06-11 00:00:00', NULL, NULL, NULL, '2026-12-12 17:19:57', '2026-12-21 00:03:20'),
(2, 2, 3, 1, 19, 49, 6.000, 700.000000, '2026-12-11 04:04:44', '2027-05-14 00:00:00', NULL, NULL, NULL, '2026-12-12 17:19:57', '2026-12-13 01:36:44'),
(9, 2, 3, 1, 19, 55, 0.000, 700.000000, '2026-12-13 00:00:00', '2026-12-13 00:00:00', NULL, NULL, NULL, '2026-12-13 00:57:05', '2026-12-13 01:16:23'),
(10, 2, 3, 2, 19, 55, 1.000, 700.000000, '2026-12-13 00:00:00', '2026-12-13 00:00:00', NULL, NULL, NULL, '2026-12-13 01:16:23', '2026-12-13 01:16:23'),
(11, 2, 3, 2, 19, 49, 1.000, 700.000000, '2026-12-11 04:04:44', '2027-05-14 00:00:00', NULL, NULL, NULL, '2026-12-13 01:36:44', '2026-12-13 01:36:44'),
(12, 2, 3, 1, 23, 56, 0.000, 800.000000, '2026-12-13 00:00:00', NULL, NULL, NULL, NULL, '2026-12-13 10:59:38', '2026-12-20 23:36:09'),
(13, 2, 3, 1, 12, 57, 3.000, 500.000000, '2026-12-22 00:00:00', '2026-12-22 00:00:00', NULL, NULL, NULL, '2026-12-22 11:58:34', '2026-12-22 11:58:34'),
(14, 2, 3, 1, 12, 58, 1.000, 500.000000, '2026-12-22 00:00:00', '2026-12-31 00:00:00', NULL, NULL, NULL, '2026-12-22 15:33:49', '2026-12-22 15:33:49'),
(15, 2, 3, 1, 12, 59, 1.000, 500.000000, '2026-12-22 00:00:00', '2026-12-25 00:00:00', NULL, NULL, NULL, '2026-12-22 15:40:18', '2026-12-22 15:40:18'),
(16, 2, 3, 1, 12, 60, 2.000, 450.000000, '2026-12-23 00:00:00', '2026-12-31 00:00:00', 'goods_receipt', 23, 2.000, '2026-12-23 20:24:39', '2026-12-23 20:24:39'),
(17, 2, 3, 1, 12, 61, 1.000, 450.000000, '2026-12-23 00:00:00', '2026-12-31 00:00:00', 'goods_receipt', 24, 1.000, '2026-12-23 21:12:46', '2026-12-23 21:12:46'),
(18, 2, 3, 1, 12, 62, 2.000, 500.000000, '2026-12-22 00:00:00', '2026-12-31 00:00:00', 'goods_receipt', 20, 2.000, '2026-12-23 21:19:19', '2026-12-23 21:19:19'),
(19, 2, 3, 1, 12, 63, 5.000, 450.000000, '2026-12-24 00:00:00', '2026-12-31 00:00:00', 'goods_receipt', 25, 5.000, '2026-12-24 00:23:40', '2026-12-24 00:23:40'),
(20, 2, 3, 1, 12, 64, 3.000, 450.000000, '2026-12-24 00:00:00', '2026-12-31 00:00:00', 'goods_receipt', 26, 3.000, '2026-12-24 00:28:42', '2026-12-24 00:28:42'),
(21, 2, 3, 1, 12, 65, 11.000, 450.000000, '2026-12-24 00:00:00', '2026-12-24 00:00:00', 'goods_receipt', 27, 11.000, '2026-12-24 01:28:02', '2026-12-24 01:28:02');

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
  `location_type` enum('warehouse','zone','aisle','rack','bin','store','transit','other') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'warehouse',
  `parent_location_id` bigint UNSIGNED DEFAULT NULL,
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

INSERT INTO `inventory_locations` (`id`, `organization_id`, `organization_unit_id`, `location_code`, `location_name`, `location_type`, `parent_location_id`, `is_default`, `is_active`, `notes`, `created_at`, `updated_at`) VALUES
(1, 2, 3, 'WH-MAIN', 'Gudang Utama', 'warehouse', NULL, 1, 1, NULL, '2026-12-10 12:53:32', '2026-12-10 12:53:32'),
(2, 2, 3, 'WH-001', 'Gudang Urang', 'warehouse', NULL, 0, 1, NULL, '2026-12-13 01:15:53', '2026-12-13 01:15:53');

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
-- Table structure for table `journal_entries`
--

CREATE TABLE `journal_entries` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `journal_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `journal_date` date NOT NULL,
  `period_id` bigint UNSIGNED NOT NULL,
  `description` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_id` bigint UNSIGNED NOT NULL,
  `source_number` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `journal_code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'posted',
  `total_debit` decimal(18,2) NOT NULL DEFAULT '0.00',
  `total_credit` decimal(18,2) NOT NULL DEFAULT '0.00',
  `reversed_from_id` bigint UNSIGNED DEFAULT NULL,
  `posted_at` datetime NOT NULL,
  `posted_by` bigint UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL,
  `created_by` bigint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `journal_entries`
--

INSERT INTO `journal_entries` (`id`, `organization_id`, `organization_unit_id`, `journal_number`, `journal_date`, `period_id`, `description`, `source_type`, `source_id`, `source_number`, `journal_code`, `status`, `total_debit`, `total_credit`, `reversed_from_id`, `posted_at`, `posted_by`, `created_at`, `created_by`) VALUES
(1, 2, 3, 'JRN-202612-00000001', '2026-12-19', 1, 'Uang muka pelanggan CP-CABMAJ-20261219-000001', 'customer_payment', 6, 'CP-CABMAJ-20261219-000001', 'customer_payment_post', 'posted', 123.00, 123.00, NULL, '2026-12-19 15:32:45', 1, '2026-12-19 15:32:45', 1),
(2, 2, 3, 'JRN-202612-00000002', '2026-12-20', 1, 'Penjualan POS POS-CABMAJ-20261220-000002', 'sale', 35, 'POS-CABMAJ-20261220-000002', 'sale_post', 'posted', 3800.00, 3800.00, NULL, '2026-12-20 20:39:54', 1, '2026-12-20 20:39:54', 1),
(3, 2, 3, 'JRN-202612-00000003', '2026-12-20', 1, 'Penjualan POS POS-CABMAJ-20261220-000003', 'sale', 36, 'POS-CABMAJ-20261220-000003', 'sale_post', 'posted', 1900.00, 1900.00, NULL, '2026-12-20 21:05:34', 1, '2026-12-20 21:05:34', 1),
(4, 2, 3, 'JRN-202612-00000004', '2026-12-20', 1, 'Penjualan POS POS-CABMAJ-20261220-000004', 'sale', 37, 'POS-CABMAJ-20261220-000004', 'sale_post', 'posted', 1900.00, 1900.00, NULL, '2026-12-20 22:32:55', 1, '2026-12-20 22:32:55', 1),
(5, 2, 3, 'JRN-202612-00000005', '2026-12-20', 1, 'Penjualan POS POS-CABMAJ-20261220-000005', 'sale', 38, 'POS-CABMAJ-20261220-000005', 'sale_post', 'posted', 1900.00, 1900.00, NULL, '2026-12-20 23:14:39', 1, '2026-12-20 23:14:39', 1),
(6, 2, 3, 'JRN-202612-00000006', '2026-12-20', 1, 'Penjualan POS POS-CABMAJ-20261220-000006', 'sale', 39, 'POS-CABMAJ-20261220-000006', 'sale_post', 'posted', 1910.99, 1910.99, NULL, '2026-12-20 23:25:27', 1, '2026-12-20 23:25:27', 1),
(7, 2, 3, 'JRN-202612-00000007', '2026-12-20', 1, 'Penjualan POS POS-CABMAJ-20261220-000007', 'sale', 40, 'POS-CABMAJ-20261220-000007', 'sale_post', 'posted', 25000.00, 25000.00, NULL, '2026-12-20 23:36:09', 1, '2026-12-20 23:36:09', 1),
(8, 2, 3, 'JRN-202612-00000008', '2026-12-21', 1, 'Penjualan POS POS-CABMAJ-20261221-000001', 'sale', 41, 'POS-CABMAJ-20261221-000001', 'sale_post', 'posted', 1900.00, 1900.00, NULL, '2026-12-21 00:02:30', 1, '2026-12-21 00:02:30', 1),
(9, 2, 3, 'JRN-202612-00000009', '2026-12-21', 1, 'Penjualan POS POS-CABMAJ-20261221-000002', 'sale', 42, 'POS-CABMAJ-20261221-000002', 'sale_post', 'posted', 1933.99, 1933.99, NULL, '2026-12-21 00:03:20', 1, '2026-12-21 00:03:20', 1),
(10, 2, 3, 'JRN-202612-00000010', '2026-12-22', 1, 'Penerimaan barang GR-CABMAJ-20261222-000001', 'goods_receipt', 19, 'GR-CABMAJ-20261222-000001', 'goods_receipt_post', 'posted', 1500.00, 1500.00, NULL, '2026-12-22 11:58:34', 1, '2026-12-22 11:58:34', 1),
(11, 2, 3, 'JRN-202612-00000011', '2026-12-22', 1, 'Penerimaan barang GR-CABMAJ-20261222-000003', 'goods_receipt', 21, 'GR-CABMAJ-20261222-000003', 'goods_receipt_post', 'posted', 500.00, 500.00, NULL, '2026-12-22 15:33:49', 1, '2026-12-22 15:33:49', 1),
(12, 2, 3, 'JRN-202612-00000012', '2026-12-22', 1, 'Penerimaan barang GR-CABMAJ-20261222-000004', 'goods_receipt', 22, 'GR-CABMAJ-20261222-000004', 'goods_receipt_post', 'posted', 500.00, 500.00, NULL, '2026-12-22 15:40:18', 1, '2026-12-22 15:40:18', 1),
(13, 2, 3, 'JRN-202612-00000013', '2026-12-22', 1, 'Pembayaran supplier SP-CABMAJ-20261222-000001', 'supplier_payment', 1, 'SP-CABMAJ-20261222-000001', 'supplier_payment_post', 'posted', 5600.00, 5600.00, NULL, '2026-12-22 17:46:35', 1, '2026-12-22 17:46:35', 1),
(14, 2, 3, 'JRN-202612-00000014', '2026-12-22', 1, 'Pengakuan invoice pembelian PI-CABMAJ-20261222-000003', 'purchase_invoice', 6, 'PI-CABMAJ-20261222-000003', 'purchase_invoice_post', 'posted', 700.00, 700.00, NULL, '2026-12-22 22:20:03', 1, '2026-12-22 22:20:03', 1),
(15, 2, 3, 'JRN-202612-00000015', '2026-12-22', 1, 'Pembayaran supplier SP-CABMAJ-20261222-000002', 'supplier_payment', 2, 'SP-CABMAJ-20261222-000002', 'supplier_payment_post', 'posted', 700.00, 700.00, NULL, '2026-12-22 22:20:18', 1, '2026-12-22 22:20:18', 1),
(16, 2, 3, 'JRN-202612-00000016', '2026-12-22', 1, 'Pengakuan invoice pembelian PI-CABMAJ-20261222-000001', 'purchase_invoice', 4, 'PI-CABMAJ-20261222-000001', 'purchase_invoice_post', 'posted', 500.00, 500.00, NULL, '2026-12-23 11:44:25', 1, '2026-12-23 11:44:25', 1),
(17, 2, 3, 'JRN-202612-00000017', '2026-12-23', 1, 'Pembayaran supplier SP-CABMAJ-20261223-000001', 'supplier_payment', 3, 'SP-CABMAJ-20261223-000001', 'supplier_payment_post', 'posted', 500.00, 500.00, NULL, '2026-12-23 11:44:45', 1, '2026-12-23 11:44:45', 1),
(18, 2, 3, 'JRN-202612-00000018', '2026-12-23', 1, 'Penerimaan barang GR-CABMAJ-20261223-000001', 'goods_receipt', 23, 'GR-CABMAJ-20261223-000001', 'goods_receipt_post', 'posted', 900.00, 900.00, NULL, '2026-12-23 20:24:40', 1, '2026-12-23 20:24:40', 1),
(19, 2, 3, 'JRN-202612-00000019', '2026-12-23', 1, 'Penerimaan barang GR-CABMAJ-20261223-000002', 'goods_receipt', 24, 'GR-CABMAJ-20261223-000002', 'goods_receipt_post', 'posted', 450.00, 450.00, NULL, '2026-12-23 21:12:46', 1, '2026-12-23 21:12:46', 1),
(20, 2, 3, 'JRN-202612-00000020', '2026-12-22', 1, 'Penerimaan barang GR-CABMAJ-20261222-000002', 'goods_receipt', 20, 'GR-CABMAJ-20261222-000002', 'goods_receipt_post', 'posted', 1000.00, 1000.00, NULL, '2026-12-23 21:19:19', 1, '2026-12-23 21:19:19', 1),
(21, 2, 3, 'JRN-202612-00000021', '2026-12-24', 1, 'Penerimaan barang GR-CABMAJ-20261224-000001', 'goods_receipt', 25, 'GR-CABMAJ-20261224-000001', 'goods_receipt_post', 'posted', 2250.00, 2250.00, NULL, '2026-12-24 00:23:40', 1, '2026-12-24 00:23:40', 1),
(22, 2, 3, 'JRN-202612-00000022', '2026-12-24', 1, 'Penerimaan barang GR-CABMAJ-20261224-000002', 'goods_receipt', 26, 'GR-CABMAJ-20261224-000002', 'goods_receipt_post', 'posted', 1350.00, 1350.00, NULL, '2026-12-24 00:28:42', 1, '2026-12-24 00:28:42', 1),
(23, 2, 3, 'JRN-202612-00000023', '2026-12-24', 1, 'Penerimaan barang GR-CABMAJ-20261224-000003', 'goods_receipt', 27, 'GR-CABMAJ-20261224-000003', 'goods_receipt_post', 'posted', 4950.00, 4950.00, NULL, '2026-12-24 01:28:03', 1, '2026-12-24 01:28:03', 1),
(24, 2, 3, 'JRN-202612-00000024', '2026-12-24', 1, 'Pengakuan invoice pembelian PI-CABMAJ-20261224-000002', 'purchase_invoice', 12, 'PI-CABMAJ-20261224-000002', 'purchase_invoice_post', 'posted', 2250.00, 2250.00, NULL, '2026-12-24 04:52:29', 1, '2026-12-24 04:52:29', 1),
(25, 2, 3, 'JRN-202612-00000025', '2026-12-24', 1, 'Pengakuan invoice pembelian PI-CABMAJ-20261224-000001', 'purchase_invoice', 9, 'PI-CABMAJ-20261224-000001', 'purchase_invoice_post', 'posted', 1350.00, 1350.00, NULL, '2026-12-24 04:56:20', 1, '2026-12-24 04:56:20', 1),
(26, 2, 3, 'JRN-202612-00000026', '2026-12-24', 1, 'Pembayaran supplier SP-CABMAJ-20261224-000001', 'supplier_payment', 4, 'SP-CABMAJ-20261224-000001', 'supplier_payment_post', 'posted', 3600.00, 3600.00, NULL, '2026-12-24 04:57:56', 1, '2026-12-24 04:57:56', 1);

--
-- Triggers `journal_entries`
--
DELIMITER $$
CREATE TRIGGER `trg_journal_entries_guard_update` BEFORE UPDATE ON `journal_entries` FOR EACH ROW BEGIN
    DECLARE v_line_count BIGINT DEFAULT 0;
    DECLARE v_line_debit DECIMAL(18,2) DEFAULT 0.00;
    DECLARE v_line_credit DECIMAL(18,2) DEFAULT 0.00;
    DECLARE v_invalid_line_count BIGINT DEFAULT 0;
    DECLARE v_invalid_account_count BIGINT DEFAULT 0;

    IF OLD.status = 'posted' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Posted journal entries are immutable';
    END IF;

    IF NEW.status = 'posted' THEN

        SELECT
            COUNT(*),
            COALESCE(SUM(debit), 0),
            COALESCE(SUM(credit), 0)
        INTO
            v_line_count,
            v_line_debit,
            v_line_credit
        FROM journal_lines
        WHERE journal_entry_id = OLD.id
          AND organization_id = OLD.organization_id
          AND organization_unit_id = OLD.organization_unit_id;

        SELECT COUNT(*)
        INTO v_invalid_line_count
        FROM journal_lines
        WHERE journal_entry_id = OLD.id
          AND organization_id = OLD.organization_id
          AND organization_unit_id = OLD.organization_unit_id
          AND (
                debit < 0
                OR credit < 0
                OR (debit > 0 AND credit > 0)
                OR (debit = 0 AND credit = 0)
          );

        SELECT COUNT(*)
        INTO v_invalid_account_count
        FROM journal_lines jl
        INNER JOIN chart_of_accounts coa
            ON coa.id = jl.account_id
           AND coa.organization_id = jl.organization_id
        WHERE jl.journal_entry_id = OLD.id
          AND jl.organization_id = OLD.organization_id
          AND jl.organization_unit_id = OLD.organization_unit_id
          AND (
                coa.is_active <> 1
                OR coa.allow_posting <> 1
                OR coa.account_type_id IS NULL
          );

        IF v_line_count < 2
           OR v_invalid_line_count > 0
           OR v_invalid_account_count > 0
           OR NEW.total_debit <= 0
           OR NEW.total_credit <= 0
           OR NEW.total_debit <> NEW.total_credit
           OR v_line_debit <> NEW.total_debit
           OR v_line_credit <> NEW.total_credit
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Journal lines or accounts are invalid or do not balance with journal header';
        END IF;

    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_journal_entries_no_posted_delete` BEFORE DELETE ON `journal_entries` FOR EACH ROW BEGIN
    IF OLD.status = 'posted' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Posted journal entries cannot be deleted';
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_journal_entries_no_posted_insert` BEFORE INSERT ON `journal_entries` FOR EACH ROW BEGIN
    IF NEW.status = 'posted' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Journal must be created as draft before posting';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `journal_lines`
--

CREATE TABLE `journal_lines` (
  `id` bigint UNSIGNED NOT NULL,
  `journal_entry_id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `line_number` smallint UNSIGNED NOT NULL,
  `account_id` bigint UNSIGNED NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `debit` decimal(18,2) NOT NULL DEFAULT '0.00',
  `credit` decimal(18,2) NOT NULL DEFAULT '0.00',
  `partner_type` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `partner_id` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `journal_lines`
--

INSERT INTO `journal_lines` (`id`, `journal_entry_id`, `organization_id`, `organization_unit_id`, `line_number`, `account_id`, `description`, `debit`, `credit`, `partner_type`, `partner_id`, `created_at`) VALUES
(1, 1, 2, 3, 1, 1, 'Penerimaan uang muka pelanggan', 123.00, 0.00, 'customer', 1, '2026-12-19 15:32:45'),
(2, 1, 2, 3, 2, 133, 'Kewajiban uang muka pelanggan', 0.00, 123.00, 'customer', 1, '2026-12-19 15:32:45'),
(3, 2, 2, 3, 1, 1, 'Penerimaan pembayaran POS POS-CABMAJ-20261220-000002', 2400.00, 0.00, NULL, NULL, '2026-12-20 20:39:54'),
(4, 2, 2, 3, 2, 10, 'Pendapatan penjualan POS POS-CABMAJ-20261220-000002', 0.00, 2400.00, NULL, NULL, '2026-12-20 20:39:54'),
(5, 2, 2, 3, 3, 12, 'HPP penjualan POS POS-CABMAJ-20261220-000002', 1400.00, 0.00, NULL, NULL, '2026-12-20 20:39:54'),
(6, 2, 2, 3, 4, 4, 'Pengurangan persediaan POS POS-CABMAJ-20261220-000002', 0.00, 1400.00, NULL, NULL, '2026-12-20 20:39:54'),
(7, 3, 2, 3, 1, 1, 'Penerimaan pembayaran POS POS-CABMAJ-20261220-000003', 1200.00, 0.00, NULL, NULL, '2026-12-20 21:05:34'),
(8, 3, 2, 3, 2, 10, 'Pendapatan penjualan POS POS-CABMAJ-20261220-000003', 0.00, 1200.00, NULL, NULL, '2026-12-20 21:05:34'),
(9, 3, 2, 3, 3, 12, 'HPP penjualan POS POS-CABMAJ-20261220-000003', 700.00, 0.00, NULL, NULL, '2026-12-20 21:05:34'),
(10, 3, 2, 3, 4, 4, 'Pengurangan persediaan POS POS-CABMAJ-20261220-000003', 0.00, 700.00, NULL, NULL, '2026-12-20 21:05:34'),
(11, 4, 2, 3, 1, 1, 'Penerimaan pembayaran POS POS-CABMAJ-20261220-000004', 1200.00, 0.00, NULL, NULL, '2026-12-20 22:32:55'),
(12, 4, 2, 3, 2, 10, 'Pendapatan penjualan POS POS-CABMAJ-20261220-000004', 0.00, 1200.00, NULL, NULL, '2026-12-20 22:32:55'),
(13, 4, 2, 3, 3, 12, 'HPP penjualan POS POS-CABMAJ-20261220-000004', 700.00, 0.00, NULL, NULL, '2026-12-20 22:32:55'),
(14, 4, 2, 3, 4, 4, 'Pengurangan persediaan POS POS-CABMAJ-20261220-000004', 0.00, 700.00, NULL, NULL, '2026-12-20 22:32:55'),
(15, 5, 2, 3, 1, 1, 'Penerimaan pembayaran POS POS-CABMAJ-20261220-000005', 1200.00, 0.00, NULL, NULL, '2026-12-20 23:14:39'),
(16, 5, 2, 3, 2, 10, 'Pendapatan penjualan POS POS-CABMAJ-20261220-000005', 0.00, 1200.00, NULL, NULL, '2026-12-20 23:14:39'),
(17, 5, 2, 3, 3, 12, 'HPP penjualan POS POS-CABMAJ-20261220-000005', 700.00, 0.00, NULL, NULL, '2026-12-20 23:14:39'),
(18, 5, 2, 3, 4, 4, 'Pengurangan persediaan POS POS-CABMAJ-20261220-000005', 0.00, 700.00, NULL, NULL, '2026-12-20 23:14:39'),
(19, 6, 2, 3, 1, 1, 'Penerimaan pembayaran POS POS-CABMAJ-20261220-000006', 1210.99, 0.00, NULL, NULL, '2026-12-20 23:25:27'),
(20, 6, 2, 3, 2, 10, 'Pendapatan penjualan POS POS-CABMAJ-20261220-000006', 0.00, 1199.00, NULL, NULL, '2026-12-20 23:25:27'),
(21, 6, 2, 3, 3, 129, 'Pajak keluaran penjualan POS POS-CABMAJ-20261220-000006', 0.00, 11.99, NULL, NULL, '2026-12-20 23:25:27'),
(22, 6, 2, 3, 4, 12, 'HPP penjualan POS POS-CABMAJ-20261220-000006', 700.00, 0.00, NULL, NULL, '2026-12-20 23:25:27'),
(23, 6, 2, 3, 5, 4, 'Pengurangan persediaan POS POS-CABMAJ-20261220-000006', 0.00, 700.00, NULL, NULL, '2026-12-20 23:25:27'),
(24, 7, 2, 3, 1, 1, 'Penerimaan pembayaran POS POS-CABMAJ-20261220-000007', 22700.00, 0.00, NULL, NULL, '2026-12-20 23:36:09'),
(25, 7, 2, 3, 2, 10, 'Pendapatan penjualan POS POS-CABMAJ-20261220-000007', 0.00, 22700.00, NULL, NULL, '2026-12-20 23:36:09'),
(26, 7, 2, 3, 3, 12, 'HPP penjualan POS POS-CABMAJ-20261220-000007', 2300.00, 0.00, NULL, NULL, '2026-12-20 23:36:09'),
(27, 7, 2, 3, 4, 4, 'Pengurangan persediaan POS POS-CABMAJ-20261220-000007', 0.00, 2300.00, NULL, NULL, '2026-12-20 23:36:09'),
(28, 8, 2, 3, 1, 1, 'Penerimaan pembayaran POS POS-CABMAJ-20261221-000001', 1200.00, 0.00, NULL, NULL, '2026-12-21 00:02:30'),
(29, 8, 2, 3, 2, 10, 'Pendapatan penjualan POS POS-CABMAJ-20261221-000001', 0.00, 1200.00, NULL, NULL, '2026-12-21 00:02:30'),
(30, 8, 2, 3, 3, 12, 'HPP penjualan POS POS-CABMAJ-20261221-000001', 700.00, 0.00, NULL, NULL, '2026-12-21 00:02:30'),
(31, 8, 2, 3, 4, 4, 'Pengurangan persediaan POS POS-CABMAJ-20261221-000001', 0.00, 700.00, NULL, NULL, '2026-12-21 00:02:30'),
(32, 9, 2, 3, 1, 1, 'Penerimaan pembayaran POS POS-CABMAJ-20261221-000002', 1233.99, 0.00, NULL, NULL, '2026-12-21 00:03:20'),
(33, 9, 2, 3, 2, 10, 'Pendapatan penjualan POS POS-CABMAJ-20261221-000002', 0.00, 1222.00, NULL, NULL, '2026-12-21 00:03:20'),
(34, 9, 2, 3, 3, 129, 'Pajak keluaran penjualan POS POS-CABMAJ-20261221-000002', 0.00, 11.99, NULL, NULL, '2026-12-21 00:03:20'),
(35, 9, 2, 3, 4, 12, 'HPP penjualan POS POS-CABMAJ-20261221-000002', 700.00, 0.00, NULL, NULL, '2026-12-21 00:03:20'),
(36, 9, 2, 3, 5, 4, 'Pengurangan persediaan POS POS-CABMAJ-20261221-000002', 0.00, 700.00, NULL, NULL, '2026-12-21 00:03:20'),
(37, 10, 2, 3, 1, 4, 'Penerimaan persediaan', 1500.00, 0.00, NULL, NULL, '2026-12-22 11:58:34'),
(38, 10, 2, 3, 2, 7, 'Akrual barang diterima belum ditagih', 0.00, 1500.00, NULL, NULL, '2026-12-22 11:58:34'),
(39, 11, 2, 3, 1, 4, 'Penerimaan persediaan', 500.00, 0.00, NULL, NULL, '2026-12-22 15:33:49'),
(40, 11, 2, 3, 2, 7, 'Akrual barang diterima belum ditagih', 0.00, 500.00, NULL, NULL, '2026-12-22 15:33:49'),
(41, 12, 2, 3, 1, 4, 'Penerimaan persediaan', 500.00, 0.00, NULL, NULL, '2026-12-22 15:40:18'),
(42, 12, 2, 3, 2, 7, 'Akrual barang diterima belum ditagih', 0.00, 500.00, NULL, NULL, '2026-12-22 15:40:18'),
(43, 13, 2, 3, 1, 6, 'Pelunasan utang supplier', 5600.00, 0.00, 'supplier', 3, '2026-12-22 17:46:35'),
(44, 13, 2, 3, 2, 2, 'Pengeluaran kas/bank metode transfer', 0.00, 5600.00, NULL, NULL, '2026-12-22 17:46:35'),
(45, 14, 2, 3, 1, 7, 'Penyelesaian akrual Goods Receipt', 700.00, 0.00, NULL, NULL, '2026-12-22 22:20:03'),
(46, 14, 2, 3, 2, 6, 'Utang supplier PI-CABMAJ-20261222-000003', 0.00, 700.00, 'supplier', 3, '2026-12-22 22:20:03'),
(47, 15, 2, 3, 1, 6, 'Pelunasan utang supplier', 700.00, 0.00, 'supplier', 3, '2026-12-22 22:20:18'),
(48, 15, 2, 3, 2, 2, 'Pengeluaran kas/bank metode transfer', 0.00, 700.00, NULL, NULL, '2026-12-22 22:20:18'),
(49, 16, 2, 3, 1, 7, 'Penyelesaian akrual Goods Receipt', 500.00, 0.00, NULL, NULL, '2026-12-23 11:44:25'),
(50, 16, 2, 3, 2, 6, 'Utang supplier PI-CABMAJ-20261222-000001', 0.00, 500.00, 'supplier', 4, '2026-12-23 11:44:25'),
(51, 17, 2, 3, 1, 6, 'Pelunasan utang supplier', 500.00, 0.00, 'supplier', 4, '2026-12-23 11:44:45'),
(52, 17, 2, 3, 2, 1, 'Pengeluaran kas/bank metode cash', 0.00, 500.00, NULL, NULL, '2026-12-23 11:44:45'),
(53, 18, 2, 3, 1, 4, 'Penerimaan persediaan', 900.00, 0.00, NULL, NULL, '2026-12-23 20:24:40'),
(54, 18, 2, 3, 2, 7, 'Akrual barang diterima belum ditagih', 0.00, 900.00, NULL, NULL, '2026-12-23 20:24:40'),
(55, 19, 2, 3, 1, 4, 'Penerimaan persediaan', 450.00, 0.00, NULL, NULL, '2026-12-23 21:12:46'),
(56, 19, 2, 3, 2, 7, 'Akrual barang diterima belum ditagih', 0.00, 450.00, NULL, NULL, '2026-12-23 21:12:46'),
(57, 20, 2, 3, 1, 4, 'Penerimaan persediaan', 1000.00, 0.00, NULL, NULL, '2026-12-23 21:19:19'),
(58, 20, 2, 3, 2, 7, 'Akrual barang diterima belum ditagih', 0.00, 1000.00, NULL, NULL, '2026-12-23 21:19:19'),
(59, 21, 2, 3, 1, 4, 'Penerimaan persediaan', 2250.00, 0.00, NULL, NULL, '2026-12-24 00:23:40'),
(60, 21, 2, 3, 2, 7, 'Akrual barang diterima belum ditagih', 0.00, 2250.00, NULL, NULL, '2026-12-24 00:23:40'),
(61, 22, 2, 3, 1, 4, 'Penerimaan persediaan', 1350.00, 0.00, NULL, NULL, '2026-12-24 00:28:42'),
(62, 22, 2, 3, 2, 7, 'Akrual barang diterima belum ditagih', 0.00, 1350.00, NULL, NULL, '2026-12-24 00:28:42'),
(63, 23, 2, 3, 1, 4, 'Penerimaan persediaan', 4950.00, 0.00, NULL, NULL, '2026-12-24 01:28:03'),
(64, 23, 2, 3, 2, 7, 'Akrual barang diterima belum ditagih', 0.00, 4950.00, NULL, NULL, '2026-12-24 01:28:03'),
(65, 24, 2, 3, 1, 7, 'Penyelesaian akrual Goods Receipt', 2250.00, 0.00, NULL, NULL, '2026-12-24 04:52:29'),
(66, 24, 2, 3, 2, 6, 'Utang supplier PI-CABMAJ-20261224-000002', 0.00, 2250.00, 'supplier', 4, '2026-12-24 04:52:29'),
(67, 25, 2, 3, 1, 7, 'Penyelesaian akrual Goods Receipt', 1350.00, 0.00, NULL, NULL, '2026-12-24 04:56:20'),
(68, 25, 2, 3, 2, 6, 'Utang supplier PI-CABMAJ-20261224-000001', 0.00, 1350.00, 'supplier', 4, '2026-12-24 04:56:20'),
(69, 26, 2, 3, 1, 6, 'Pelunasan utang supplier', 3600.00, 0.00, 'supplier', 4, '2026-12-24 04:57:56'),
(70, 26, 2, 3, 2, 1, 'Pengeluaran kas/bank metode cash', 0.00, 3600.00, NULL, NULL, '2026-12-24 04:57:56');

--
-- Triggers `journal_lines`
--
DELIMITER $$
CREATE TRIGGER `trg_journal_lines_guard_delete` BEFORE DELETE ON `journal_lines` FOR EACH ROW BEGIN
    DECLARE v_status VARCHAR(12) DEFAULT NULL;

    SELECT status
      INTO v_status
      FROM journal_entries
     WHERE id = OLD.journal_entry_id
       AND organization_id = OLD.organization_id
       AND organization_unit_id = OLD.organization_unit_id
     LIMIT 1
     FOR UPDATE;

    IF v_status IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Parent journal was not found for journal line';
    END IF;

    IF v_status = 'posted' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Posted journal lines cannot be deleted';
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_journal_lines_guard_insert` BEFORE INSERT ON `journal_lines` FOR EACH ROW BEGIN
    DECLARE v_status VARCHAR(12) DEFAULT NULL;

    SELECT status
      INTO v_status
      FROM journal_entries
     WHERE id = NEW.journal_entry_id
       AND organization_id = NEW.organization_id
       AND organization_unit_id = NEW.organization_unit_id
     LIMIT 1
     FOR UPDATE;

    IF v_status IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Parent journal was not found for journal line';
    END IF;

    IF v_status = 'posted' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Cannot add lines to a posted journal';
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_journal_lines_guard_update` BEFORE UPDATE ON `journal_lines` FOR EACH ROW BEGIN
    DECLARE v_status VARCHAR(12) DEFAULT NULL;

    IF NEW.journal_entry_id <> OLD.journal_entry_id
       OR NEW.organization_id <> OLD.organization_id
       OR NEW.organization_unit_id <> OLD.organization_unit_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Journal line parent and tenant identity are immutable';
    END IF;

    SELECT status
      INTO v_status
      FROM journal_entries
     WHERE id = OLD.journal_entry_id
       AND organization_id = OLD.organization_id
       AND organization_unit_id = OLD.organization_unit_id
     LIMIT 1
     FOR UPDATE;

    IF v_status IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Parent journal was not found for journal line';
    END IF;

    IF v_status = 'posted' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Posted journal lines are immutable';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `managed_devices`
--

CREATE TABLE `managed_devices` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `unit_id` bigint UNSIGNED NOT NULL,
  `device_key_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `device_token_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `device_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `device_type` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'workstation',
  `platform` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `browser` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `capabilities` json DEFAULT NULL,
  `network` json DEFAULT NULL,
  `current_ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `assigned_ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ip_last_seen_at` datetime DEFAULT NULL,
  `last_seen_at` datetime DEFAULT NULL,
  `approved_by` bigint UNSIGNED DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `blocked_by` bigint UNSIGNED DEFAULT NULL,
  `blocked_at` datetime DEFAULT NULL,
  `status_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `managed_devices`
--

INSERT INTO `managed_devices` (`id`, `organization_id`, `unit_id`, `device_key_hash`, `device_token_hash`, `device_name`, `device_type`, `platform`, `browser`, `status`, `capabilities`, `network`, `current_ip`, `assigned_ip`, `ip_last_seen_at`, `last_seen_at`, `approved_by`, `approved_at`, `blocked_by`, `blocked_at`, `status_reason`, `created_by`, `created_at`, `updated_at`) VALUES
(4, 2, 3, 'fa8b50efc110960a75efea08040f855a85abf80bb92be856f2e44d43d64cee99', 'fe2e5faad37926c09ce94ce5291217f69c3f1035991a7a3c68801df0df1a4066', 'Terminal Kasir', 'cashier', 'Win32', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36', 'pending', '{\"online\": true, \"camera_api\": true, \"user_agent\": \"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36\", \"media_devices\": true, \"printer_ready\": true, \"scanner_tested\": false, \"secure_context\": true, \"barcode_decoder\": \"html5-qrcode\", \"barcode_decoder_ready\": false, \"camera_permission_tested\": false}', '{\"online\": true, \"origin\": \"https://cakra.test\", \"effective_type\": \"4g\", \"connection_type\": null}', '127.0.0.1', NULL, '2026-12-23 20:21:31', '2026-12-23 20:21:31', NULL, NULL, NULL, NULL, NULL, 1, '2026-12-23 18:56:09', '2026-12-23 20:21:31');

-- --------------------------------------------------------

--
-- Table structure for table `managed_device_events`
--

CREATE TABLE `managed_device_events` (
  `id` bigint UNSIGNED NOT NULL,
  `device_id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `unit_id` bigint UNSIGNED NOT NULL,
  `actor_id` bigint UNSIGNED DEFAULT NULL,
  `event_type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `from_status` varchar(24) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `to_status` varchar(24) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `metadata` json DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `managed_device_events`
--

INSERT INTO `managed_device_events` (`id`, `device_id`, `organization_id`, `unit_id`, `actor_id`, `event_type`, `from_status`, `to_status`, `reason`, `metadata`, `created_at`) VALUES
(8, 4, 2, 3, 1, 'registration_requested', NULL, 'pending', NULL, '{\"browser\": \"Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36\", \"platform\": \"Win32\"}', '2026-12-23 18:56:09');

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
('customer', 2, 3, '2026-12-09 19:20:36', '2026-12-19 17:03:42'),
('supplier', 2, 3, '2026-12-09 19:20:48', '2026-12-19 16:59:04');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED DEFAULT NULL,
  `recipient_user_id` bigint UNSIGNED NOT NULL,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `category` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `severity` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'info',
  `title` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` varchar(1000) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_module` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `action_url` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `entity_type` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `entity_id` bigint UNSIGNED DEFAULT NULL,
  `metadata` json DEFAULT NULL,
  `dedupe_key` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `read_at` datetime DEFAULT NULL,
  `archived_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pharmacy_operating_settings`
--

CREATE TABLE `pharmacy_operating_settings` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `default_mode` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'distribution',
  `patient_service_enabled` tinyint(1) NOT NULL DEFAULT '0',
  `distribution_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `require_pharmacist_review` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pharmacy_operating_settings`
--

INSERT INTO `pharmacy_operating_settings` (`id`, `organization_id`, `organization_unit_id`, `default_mode`, `patient_service_enabled`, `distribution_enabled`, `require_pharmacist_review`, `created_by`, `updated_by`, `created_at`, `updated_at`) VALUES
(1, 2, 3, 'distribution', 0, 1, 1, 1, 1, '2026-12-19 00:38:49', '2026-12-19 00:39:26');

-- --------------------------------------------------------

--
-- Table structure for table `pharmacy_replenishment_settings`
--

CREATE TABLE `pharmacy_replenishment_settings` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `minimum_stock` decimal(18,3) NOT NULL DEFAULT '0.000',
  `safety_stock` decimal(18,3) NOT NULL DEFAULT '0.000',
  `lead_time_days` smallint UNSIGNED NOT NULL DEFAULT '7',
  `target_cover_days` smallint UNSIGNED NOT NULL DEFAULT '30',
  `preferred_supplier_id` bigint UNSIGNED DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pharmacy_ven_classifications`
--

CREATE TABLE `pharmacy_ven_classifications` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `ven_class` enum('V','E','N') COLLATE utf8mb4_unicode_ci NOT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `reviewed_by` bigint UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  `reviewed_by` bigint UNSIGNED DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `review_notes` text COLLATE utf8mb4_unicode_ci,
  `rejection_reason` text COLLATE utf8mb4_unicode_ci,
  `dispensed_by` bigint UNSIGNED DEFAULT NULL,
  `dispensed_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL
) ;

-- --------------------------------------------------------

--
-- Table structure for table `prescription_events`
--

CREATE TABLE `prescription_events` (
  `id` bigint UNSIGNED NOT NULL,
  `prescription_id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `event_type` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `from_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `to_status` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sale_id` bigint UNSIGNED DEFAULT NULL,
  `actor_id` bigint UNSIGNED DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `metadata` json DEFAULT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
-- Table structure for table `printer_device_configurations`
--

CREATE TABLE `printer_device_configurations` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `unit_id` bigint UNSIGNED NOT NULL,
  `device_key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `device_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `device_type` varchar(24) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'cashier',
  `configuration` json NOT NULL,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `printer_device_configurations`
--

INSERT INTO `printer_device_configurations` (`id`, `organization_id`, `unit_id`, `device_key`, `device_name`, `device_type`, `configuration`, `created_by`, `updated_by`, `created_at`, `updated_at`) VALUES
(1, 2, 3, 'ad14067b-15ff-4d60-8b3c-95aca01c2858', 'Terminal Kasir', 'cashier', '{\"routes\": {\"label\": \"\", \"report\": \"0de0d6f7-a520-42e5-9e85-c229c1f42873\", \"invoice\": \"f8ab16bc-ac41-4825-b4e6-8a2154660c77\", \"receipt\": \"0de0d6f7-a520-42e5-9e85-c229c1f42873\", \"document\": \"0de0d6f7-a520-42e5-9e85-c229c1f42873\"}, \"profiles\": [{\"id\": \"0de0d6f7-a520-42e5-9e85-c229c1f42873\", \"name\": \"Browser default\", \"adapter\": \"browser\", \"marginMm\": 0, \"protocol\": \"html\", \"isDefault\": true, \"connection\": \"system\", \"deviceName\": \"Browser default\", \"paperWidthMm\": 80, \"paperHeightMm\": 0}, {\"id\": \"f8ab16bc-ac41-4825-b4e6-8a2154660c77\", \"name\": \"Brother DCP-T220 Printer\", \"adapter\": \"qz\", \"marginMm\": 0, \"protocol\": \"html\", \"isDefault\": false, \"connection\": \"usb\", \"deviceName\": \"Brother DCP-T220 Printer\", \"paperWidthMm\": 80, \"paperHeightMm\": 0}]}', 1, 1, '2026-12-21 11:05:15', '2026-12-21 12:09:02');

-- --------------------------------------------------------

--
-- Table structure for table `print_templates`
--

CREATE TABLE `print_templates` (
  `id` int UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED DEFAULT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `paper_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `paper_config` json NOT NULL,
  `design_json` json NOT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `default_organization_id` bigint UNSIGNED GENERATED ALWAYS AS ((case when (`is_default` = 1) then `organization_id` else NULL end)) STORED
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `print_templates`
--

INSERT INTO `print_templates` (`id`, `organization_id`, `name`, `type`, `paper_type`, `paper_config`, `design_json`, `is_default`, `is_active`, `created_by`, `updated_by`, `created_at`, `updated_at`) VALUES
(1, NULL, 'test', 'kwitansi', '80mm', '{\"type\": \"80mm\", \"unit\": \"mm\", \"width\": 80, \"height\": 0, \"orientation\": \"portrait\"}', '{\"elements\": []}', 0, 1, 1, NULL, '2026-11-11 21:40:13', '2026-11-11 21:40:13'),
(5, 2, 'Struk POS Standar s', 'pos', '80mm', '{\"type\": \"80mm\", \"width\": 80, \"padding\": 10, \"orientation\": \"portrait\"}', '{\"rows\": [{\"id\": \"r1\", \"columns\": [{\"id\": \"c1\", \"blocks\": [{\"id\": \"b2\", \"type\": \"company\", \"label\": \"Company Name\", \"props\": {\"bold\": true, \"text\": \"PT ADI CAKRA NATA\\nIntegrated Commodity Ecosystems\", \"align\": \"center\"}}, {\"id\": \"b3\", \"type\": \"divider\", \"label\": \"Divider\", \"props\": {\"style\": \"dashed\"}}, {\"id\": \"b4\", \"type\": \"sale_info\", \"label\": \"Sale Info\", \"props\": {\"align\": \"left\", \"fontSize\": 10, \"fontFamily\": \"monospace\"}}, {\"id\": \"b5\", \"type\": \"divider\", \"label\": \"Divider\", \"props\": {\"style\": \"solid\"}}, {\"id\": \"b6\", \"type\": \"items_table\", \"label\": \"Items Table\", \"props\": []}, {\"id\": \"b8\", \"type\": \"divider\", \"label\": \"Divider\", \"props\": {\"style\": \"dashed\"}}]}]}, {\"id\": \"row-1797784018060\", \"columns\": [{\"id\": \"col-1797784018060\", \"blocks\": [{\"id\": \"b7\", \"type\": \"totals\", \"label\": \"Totals\", \"props\": {\"align\": \"right\"}}]}]}, {\"id\": \"row-1797785101622\", \"columns\": [{\"id\": \"col-1797785101622\", \"blocks\": [{\"id\": \"b9\", \"type\": \"barcode\", \"label\": \"Barcode\", \"props\": {\"value\": \"\", \"format\": \"CODE128\"}}]}]}, {\"id\": \"row-1797785107811\", \"columns\": [{\"id\": \"col-1797785107811\", \"blocks\": [{\"id\": \"b-1797784020242-ajgiheudbjf\", \"type\": \"text\", \"label\": \"Custom Text\", \"props\": {\"bold\": false, \"text\": \"terimakasi\", \"align\": \"left\", \"fontSize\": 13, \"fontFamily\": \"monospace\"}}]}]}], \"version\": 2, \"paperSettings\": {\"size\": \"80mm\", \"width\": 80, \"padding\": 10}}', 1, 1, 1, 1, '2026-12-20 22:15:22', '2026-12-20 23:45:24'),
(6, 2, 'Struk POS Standar s', 'pos', '58mm', '{\"type\": \"58mm\", \"width\": 58, \"padding\": 10, \"orientation\": \"portrait\"}', '{\"rows\": [{\"id\": \"r1\", \"columns\": [{\"id\": \"c1\", \"blocks\": [{\"id\": \"b1\", \"type\": \"logo\", \"label\": \"Logo\", \"props\": {\"url\": \"\", \"align\": \"center\"}}, {\"id\": \"b2\", \"type\": \"company\", \"label\": \"Company Name\", \"props\": {\"bold\": true, \"text\": \"PT ADI CAKRA NATA\\nIntegrated Commodity Ecosystems\", \"align\": \"center\"}}, {\"id\": \"b3\", \"type\": \"divider\", \"label\": \"Divider\", \"props\": {\"style\": \"dashed\"}}, {\"id\": \"b4\", \"type\": \"sale_info\", \"label\": \"Sale Info\", \"props\": {\"align\": \"left\", \"fontSize\": 10, \"fontFamily\": \"monospace\"}}, {\"id\": \"b5\", \"type\": \"divider\", \"label\": \"Divider\", \"props\": {\"style\": \"solid\"}}, {\"id\": \"b6\", \"type\": \"items_table\", \"label\": \"Items Table\", \"props\": []}, {\"id\": \"b7\", \"type\": \"totals\", \"label\": \"Totals\", \"props\": {\"align\": \"right\"}}, {\"id\": \"b8\", \"type\": \"divider\", \"label\": \"Divider\", \"props\": {\"style\": \"dashed\"}}, {\"id\": \"b9\", \"type\": \"barcode\", \"label\": \"Barcode\", \"props\": {\"value\": \"\", \"format\": \"CODE128\"}}]}]}], \"version\": 2, \"paperSettings\": {\"size\": \"58mm\", \"width\": 58, \"padding\": 10}}', 0, 1, 1, 1, '2026-12-20 23:22:12', '2026-12-20 23:22:12'),
(7, 2, 'Label Produk ACN', 'label', 'custom', '{\"type\": \"custom\", \"unit\": \"px\", \"width\": 302, \"height\": 200, \"orientation\": \"portrait\"}', '{\"version\": 1, \"elements\": [{\"x\": 51, \"y\": 40, \"id\": \"el-1\", \"type\": \"text\", \"label\": \"Nama Perusahaan\", \"props\": {\"text\": \"PT ADI CAKRA NATA\", \"fontSize\": 14, \"textAlign\": \"center\", \"fontWeight\": \"bold\"}, \"width\": 200, \"height\": 30, \"rotation\": 0}, {\"x\": 75, \"y\": 80, \"id\": \"el-2\", \"type\": \"barcode\", \"label\": \"Barcode\", \"props\": {\"binding\": \"product.barcode\", \"barcodeValue\": \"1234567890\"}, \"width\": 150, \"height\": 50, \"rotation\": 0}, {\"x\": 125, \"y\": 140, \"id\": \"el-3\", \"type\": \"text\", \"label\": \"Harga\", \"props\": {\"text\": \"Rp 0\", \"binding\": \"product.selling_price\", \"fontSize\": 12, \"textAlign\": \"center\", \"fontWeight\": \"normal\"}, \"width\": 80, \"height\": 20, \"rotation\": 0}, {\"x\": 51, \"y\": 173, \"id\": \"el-4\", \"type\": \"text\", \"label\": \"Nama Produk\", \"props\": {\"text\": \"Nama Produk\", \"binding\": \"product.name\", \"fontSize\": 13, \"textAlign\": \"center\", \"fontWeight\": \"bold\"}, \"width\": 200, \"height\": 24, \"rotation\": 0}], \"paperSettings\": {\"unit\": \"px\", \"width\": 302, \"height\": 200}}', 0, 1, 1, 1, '2026-12-21 09:39:39', '2026-12-21 09:43:50'),
(8, 2, 'Label Produk ACN', 'label', 'custom', '{\"gap\": 2, \"type\": \"thermal-gap\", \"unit\": \"mm\", \"width\": 50, \"height\": 30, \"margin\": 0, \"orientation\": \"portrait\"}', '{\"version\": 1, \"elements\": [{\"x\": 0, \"y\": 0, \"id\": \"el-1\", \"type\": \"text\", \"label\": \"Nama Perusahaan\", \"props\": {\"text\": \"PT ADI CAKRA NATA\", \"fontSize\": 14, \"textAlign\": \"center\", \"fontWeight\": \"bold\"}, \"width\": 200, \"height\": 30, \"rotation\": 0}, {\"x\": 20, \"y\": 32, \"id\": \"el-2\", \"type\": \"barcode\", \"label\": \"Barcode\", \"props\": {\"binding\": \"product.barcode\", \"barcodeValue\": \"1234567890\"}, \"width\": 150, \"height\": 50, \"rotation\": 0}, {\"x\": 55, \"y\": 75, \"id\": \"el-3\", \"type\": \"text\", \"label\": \"Harga\", \"props\": {\"text\": \"Rp 0\", \"binding\": \"product.selling_price\", \"fontSize\": 12, \"textAlign\": \"center\", \"fontWeight\": \"normal\"}, \"width\": 80, \"height\": 20, \"rotation\": 0}, {\"x\": -5, \"y\": 87, \"id\": \"el-4\", \"type\": \"text\", \"label\": \"Nama Produk\", \"props\": {\"text\": \"Nama Produk\", \"binding\": \"product.name\", \"fontSize\": 13, \"textAlign\": \"center\", \"fontWeight\": \"normal\"}, \"width\": 200, \"height\": 24, \"rotation\": 0}], \"paperSettings\": {\"unit\": \"px\", \"gapMm\": 2, \"width\": 189, \"height\": 113, \"marginMm\": 0, \"mediaType\": \"thermal-gap\", \"mediaWidthMm\": 50, \"mediaHeightMm\": 30}}', 0, 1, 1, 1, '2026-12-21 12:58:50', '2026-12-21 12:58:50'),
(9, 2, 'Label Rak ACN', 'label', 'custom', '{\"gap\": 2, \"type\": \"thermal-gap\", \"unit\": \"mm\", \"width\": 50, \"height\": 30, \"margin\": 0, \"orientation\": \"portrait\"}', '{\"version\": 1, \"elements\": [{\"x\": 0, \"y\": 0, \"id\": \"el-1\", \"type\": \"text\", \"label\": \"Nama Perusahaan\", \"props\": {\"text\": \"PT ADI CAKRA NATA\", \"fontSize\": 14, \"textAlign\": \"center\", \"fontWeight\": \"bold\"}, \"width\": 200, \"height\": 30, \"rotation\": 0}, {\"x\": 21, \"y\": 30, \"id\": \"el-3\", \"type\": \"text\", \"label\": \"Harga\", \"props\": {\"text\": \"Rp 0\", \"binding\": \"product.selling_price\", \"fontSize\": 22.2, \"textAlign\": \"center\", \"fontWeight\": \"normal\"}, \"width\": 148, \"height\": 37, \"rotation\": 0}, {\"x\": 11, \"y\": 77, \"id\": \"el-4\", \"type\": \"text\", \"label\": \"Nama Produk\", \"props\": {\"text\": \"Nama Produk\", \"binding\": \"product.name\", \"fontSize\": 10.8, \"textAlign\": \"center\", \"fontWeight\": \"bold\"}, \"width\": 167, \"height\": 20, \"rotation\": 0}], \"labelPurpose\": \"shelf\", \"paperSettings\": {\"unit\": \"px\", \"gapMm\": 2, \"width\": 189, \"height\": 113, \"marginMm\": 0, \"mediaType\": \"thermal-gap\", \"mediaWidthMm\": 50, \"mediaHeightMm\": 30}}', 0, 1, 1, 1, '2026-12-21 13:06:34', '2026-12-21 13:25:36');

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
(9, 2, 'SKU-NOR-009', '8990000000009', 'Ibuprofen 400mg', 1, 3, 1200.00, 1800.00, 'NSAID', 1, 1, 1, '2026-11-20 23:50:42', '2026-12-19 16:54:45', NULL),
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
(48, 'LOT-20261211-6374D82828', 19, 30, 'goods_receipt', 12, 30, NULL, 'BATCH-001', NULL, '2027-06-11', 10.000, 1.000, 700.000000, 'available', NULL, '2026-12-11 03:40:05', '2026-12-21 00:03:20', 2, 3),
(49, 'LOT-20261211-CF973863E9', 19, 31, 'goods_receipt', 13, 31, NULL, 'BATCH-001', NULL, '2027-05-14', 7.000, 7.000, 700.000000, 'available', NULL, '2026-12-11 04:04:44', '2026-12-11 04:04:44', 2, 3),
(55, 'LOT-20261213-8D70DB1B16', 19, 33, 'goods_receipt', 15, 33, NULL, '1211A', NULL, '2026-12-13', 1.000, 1.000, 700.000000, 'available', NULL, '2026-12-13 00:57:05', '2026-12-13 00:57:05', 2, 3),
(56, 'LOT-20261213-8271A84555', 23, 34, 'goods_receipt', 16, 34, NULL, NULL, NULL, NULL, 2.000, 0.000, 800.000000, 'available', NULL, '2026-12-13 10:59:38', '2026-12-20 23:36:09', 2, 3),
(57, 'LOT-20261222-FB2D361F3E', 12, 37, 'goods_receipt', 19, 37, NULL, 'BATCH-VIT-001', NULL, '2026-12-22', 3.000, 3.000, 500.000000, 'available', NULL, '2026-12-22 11:58:34', '2026-12-22 11:58:34', 2, 3),
(58, 'LOT-20261222-D031C5A39A', 12, 39, 'goods_receipt', 21, 39, NULL, 'BATCH-VIT-002', NULL, '2026-12-31', 1.000, 1.000, 500.000000, 'available', NULL, '2026-12-22 15:33:49', '2026-12-22 15:33:49', 2, 3),
(59, 'LOT-20261222-EBE025B3BC', 12, 40, 'goods_receipt', 22, 40, NULL, 'BATCH-VIT-003', NULL, '2026-12-25', 1.000, 1.000, 500.000000, 'available', NULL, '2026-12-22 15:40:18', '2026-12-22 15:40:18', 2, 3),
(60, 'LOT-20261223-D7DAA33C9F', 12, 41, 'goods_receipt', 23, 41, NULL, 'BTCH-RABU', NULL, '2026-12-31', 2.000, 2.000, 450.000000, 'available', NULL, '2026-12-23 20:24:39', '2026-12-23 20:24:39', 2, 3),
(61, 'LOT-20261223-07BC1D1F6B', 12, 42, 'goods_receipt', 24, 42, NULL, '1234', NULL, '2026-12-31', 1.000, 1.000, 450.000000, 'available', NULL, '2026-12-23 21:12:46', '2026-12-23 21:12:46', 2, 3),
(62, 'LOT-20261223-2F52C8C8E4', 12, 38, 'goods_receipt', 20, 38, NULL, '987', NULL, '2026-12-31', 2.000, 2.000, 500.000000, 'available', NULL, '2026-12-23 21:19:19', '2026-12-23 21:19:19', 2, 3),
(63, 'LOT-20261224-825ACA4959', 12, 43, 'goods_receipt', 25, 43, NULL, 'lima wae heula', NULL, '2026-12-31', 5.000, 5.000, 450.000000, 'available', NULL, '2026-12-24 00:23:40', '2026-12-24 00:23:40', 2, 3),
(64, 'LOT-20261224-8377922BF4', 12, 44, 'goods_receipt', 26, 44, NULL, 'tilu deui', NULL, '2026-12-31', 3.000, 3.000, 450.000000, 'available', NULL, '2026-12-24 00:28:42', '2026-12-24 00:28:42', 2, 3),
(65, 'LOT-20261224-56E742DBD2', 12, 45, 'goods_receipt', 27, 45, NULL, '11', NULL, '2026-12-24', 11.000, 11.000, 450.000000, 'available', NULL, '2026-12-24 01:28:02', '2026-12-24 01:28:02', 2, 3);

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
(28, 28, 5, NULL, 1.000, 0.00, '2026-12-02 07:52:45', NULL, 1, '2026-12-02 07:52:45', '2026-12-02 07:52:45'),
(29, 9, 5, NULL, 1.000, 1750.00, '2026-12-19 16:54:45', NULL, 1, '2026-12-19 16:54:46', '2026-12-19 16:54:46'),
(30, 9, 4, NULL, 1.000, 1000.00, '2026-12-19 16:54:46', NULL, 1, '2026-12-19 16:54:46', '2026-12-19 16:54:46');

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
(37, 9, 5, 100.000000, NULL, 0, 1, 1, 1, 1, '2026-11-21 04:32:43', '2026-12-19 16:54:45'),
(38, 9, 4, 10.000000, NULL, 0, 1, 1, 1, 2, '2026-11-21 04:32:43', '2026-12-19 16:54:45'),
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
  `source_type` enum('purchase_order','direct','expense') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'purchase_order',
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
(3, 'PI-CABMAJ-20261213-000001', 'INV-0001', 2, 'purchase_order', 11, '2026-12-13', '2026-12-18', 1600.00, 0.00, 0.00, 0.00, 1600.00, 'pending', NULL, NULL, 'draft', NULL, NULL, 1, 1, NULL, NULL, 2, 3, '2026-12-13 11:00:50', '2026-12-13 11:00:50', NULL, NULL),
(4, 'PI-CABMAJ-20261222-000001', NULL, 4, 'purchase_order', 13, '2026-12-22', NULL, 500.00, 0.00, 0.00, 0.00, 500.00, 'verified', 1, '2026-12-22 16:38:58', 'posted', 'Draft dibuat dari Goods Receipt GR-CABMAJ-20261222-000004', NULL, 1, 1, 1, '2026-12-23 11:44:25', 2, 3, '2026-12-22 16:36:48', '2026-12-23 11:44:25', NULL, NULL),
(5, 'PI-CABMAJ-20261222-000002', NULL, 3, 'purchase_order', 8, '2026-12-22', NULL, 4900.00, 0.00, 0.00, 0.00, 4900.00, 'pending', NULL, NULL, 'draft', 'Draft dibuat dari Goods Receipt GR-CABMAJ-20261211-000002', NULL, 1, 1, NULL, NULL, 2, 3, '2026-12-22 17:46:59', '2026-12-22 17:46:59', NULL, NULL),
(6, 'PI-CABMAJ-20261222-000003', NULL, 3, 'purchase_order', 8, '2026-12-22', NULL, 700.00, 0.00, 0.00, 0.00, 700.00, 'verified', 1, '2026-12-22 17:47:34', 'posted', 'Draft dibuat dari Goods Receipt GR-CABMAJ-20261213-000001', NULL, 1, 1, 1, '2026-12-22 22:20:03', 2, 3, '2026-12-22 17:47:21', '2026-12-22 22:20:03', NULL, NULL),
(7, 'PI-CABMAJ-20261222-000004', NULL, 4, 'purchase_order', 13, '2026-12-22', NULL, 500.00, 0.00, 0.00, 0.00, 500.00, 'pending', NULL, NULL, 'void', 'Draft dibuat dari Goods Receipt GR-CABMAJ-20261222-000003', 'rusak', 1, 1, NULL, NULL, 2, 3, '2026-12-22 22:20:50', '2026-12-22 22:21:52', NULL, NULL),
(8, 'PI-CABMAJ-20261223-000001', NULL, 4, 'purchase_order', 13, '2026-12-23', NULL, 900.00, 0.00, 0.00, 0.00, 900.00, 'pending', NULL, NULL, 'void', 'Draft dibuat dari Goods Receipt GR-CABMAJ-20261223-000001', 'monyet', 1, 1, NULL, NULL, 2, 3, '2026-12-23 20:25:04', '2026-12-24 04:39:17', NULL, NULL),
(9, 'PI-CABMAJ-20261224-000001', 'PI-CABMAJ-20261223-000001', 4, 'purchase_order', 13, '2026-12-24', NULL, 1350.00, 0.00, 0.00, 0.00, 1350.00, 'verified', 1, '2026-12-24 04:38:41', 'posted', 'Draft dibuat dari Goods Receipt GR-CABMAJ-20261224-000002', NULL, 1, 1, 1, '2026-12-24 04:56:20', 2, 3, '2026-12-24 03:56:21', '2026-12-24 04:56:20', NULL, NULL),
(12, 'PI-CABMAJ-20261224-000002', 'PI-CABMAJ-20261222-000001', 4, 'purchase_order', 13, '2026-12-24', NULL, 2250.00, 0.00, 0.00, 0.00, 2250.00, 'verified', 1, '2026-12-24 04:38:37', 'posted', 'Draft dibuat dari Goods Receipt GR-CABMAJ-20261224-000001', NULL, 1, 1, 1, '2026-12-24 04:52:29', 2, 3, '2026-12-24 04:29:23', '2026-12-24 04:52:29', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `purchase_invoice_items`
--

CREATE TABLE `purchase_invoice_items` (
  `id` bigint UNSIGNED NOT NULL,
  `purchase_invoice_id` bigint UNSIGNED NOT NULL,
  `line_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'inventory',
  `purchase_order_item_id` bigint UNSIGNED DEFAULT NULL,
  `product_id` bigint UNSIGNED DEFAULT NULL,
  `unit_id` bigint UNSIGNED DEFAULT NULL,
  `account_id` bigint UNSIGNED DEFAULT NULL,
  `description` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `quantity` decimal(16,6) NOT NULL,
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
) ;

--
-- Dumping data for table `purchase_invoice_items`
--

INSERT INTO `purchase_invoice_items` (`id`, `purchase_invoice_id`, `line_type`, `purchase_order_item_id`, `product_id`, `unit_id`, `account_id`, `description`, `quantity`, `conversion_factor`, `unit_price`, `discount_amount`, `tax_amount`, `subtotal`, `total_amount`, `notes`, `created_at`, `updated_at`) VALUES
(2, 2, 'inventory', 30, 19, 3, NULL, NULL, 8.000000, 1.000000, 700.00, 0.00, 0.00, 5600.00, 5600.00, NULL, '2026-12-11 03:59:06', '2026-12-11 03:59:06'),
(3, 3, 'inventory', 33, 23, 3, NULL, NULL, 2.000000, 1.000000, 800.00, 0.00, 0.00, 1600.00, 1600.00, NULL, '2026-12-13 11:00:50', '2026-12-13 11:00:50'),
(4, 4, 'inventory', 35, 12, 3, NULL, NULL, 1.000000, 1.000000, 500.00, 0.00, 0.00, 500.00, 500.00, NULL, '2026-12-22 16:36:48', '2026-12-22 16:36:48'),
(5, 5, 'inventory', 30, 19, 3, NULL, NULL, 7.000000, 1.000000, 700.00, 0.00, 0.00, 4900.00, 4900.00, NULL, '2026-12-22 17:46:59', '2026-12-22 17:46:59'),
(6, 6, 'inventory', 30, 19, 3, NULL, NULL, 1.000000, 1.000000, 700.00, 0.00, 0.00, 700.00, 700.00, NULL, '2026-12-22 17:47:21', '2026-12-22 17:47:21'),
(7, 7, 'inventory', 35, 12, 3, NULL, NULL, 1.000000, 1.000000, 500.00, 0.00, 0.00, 500.00, 500.00, NULL, '2026-12-22 22:20:50', '2026-12-22 22:20:50'),
(8, 8, 'inventory', 35, 12, 3, NULL, NULL, 2.000000, 1.000000, 450.00, 0.00, 0.00, 900.00, 900.00, NULL, '2026-12-23 20:25:04', '2026-12-23 20:25:04'),
(9, 9, 'inventory', 35, 12, 3, NULL, NULL, 3.000000, 1.000000, 450.00, 0.00, 0.00, 1350.00, 1350.00, NULL, '2026-12-24 03:56:21', '2026-12-24 03:56:21'),
(10, 12, 'inventory', 35, 12, 3, NULL, NULL, 5.000000, 1.000000, 450.00, 0.00, 0.00, 2250.00, 2250.00, NULL, '2026-12-24 04:29:23', '2026-12-24 04:29:23');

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
(3, 3, 34, 2.000, 1, 2, 3, '2026-12-13 11:00:50', '2026-12-13 11:00:50'),
(4, 4, 40, 1.000, 1, 2, 3, '2026-12-22 16:36:48', '2026-12-22 16:36:48'),
(5, 5, 31, 7.000, 1, 2, 3, '2026-12-22 17:46:59', '2026-12-22 17:46:59'),
(6, 6, 33, 1.000, 1, 2, 3, '2026-12-22 17:47:21', '2026-12-22 17:47:21'),
(7, 7, 39, 1.000, 1, 2, 3, '2026-12-22 22:20:50', '2026-12-22 22:20:50'),
(8, 8, 41, 2.000, 1, 2, 3, '2026-12-23 20:25:04', '2026-12-23 20:25:04'),
(9, 9, 44, 3.000, 1, 2, 3, '2026-12-24 03:56:21', '2026-12-24 03:56:21'),
(10, 10, 43, 5.000, 1, 2, 3, '2026-12-24 04:29:23', '2026-12-24 04:29:23');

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
(9, 'PO-CABMAJ-20261213-000001', 3, 'delivery', '2026-12-13', '2026-12-14', 'cancelled', 1500.00, 0.00, 0.00, 1500.00, '[DIBATALKAN] coba saja', 1, 1, '2026-12-13 04:01:36', '2026-12-23 12:17:14', 2, 3, NULL, NULL),
(10, 'PO-CABMAJ-20261213-000002', 3, 'delivery', '2026-12-13', '2026-12-13', 'approved', 16800.00, 0.00, 0.00, 16800.00, NULL, 1, 1, '2026-12-13 04:17:22', '2026-12-13 10:58:07', 2, 3, NULL, NULL),
(11, 'PO-CABMAJ-20261213-000003', 2, 'delivery', '2026-12-13', '2026-12-18', 'partial', 4000.00, 0.00, 0.00, 4000.00, NULL, 1, 1, '2026-12-13 05:48:02', '2026-12-13 10:59:38', 2, 3, NULL, NULL),
(12, 'PO-CABMAJ-20261219-000001', 2, 'delivery', '2026-12-19', '2026-12-20', 'approved', 9000.00, 0.00, 0.00, 9000.00, NULL, 1, 1, '2026-12-19 16:56:35', '2026-12-19 16:56:49', 2, 3, NULL, NULL),
(13, 'PO-CABMAJ-20261222-000001', 4, 'delivery', '2026-12-22', '2026-12-22', 'partial', 50000.00, 5000.00, 0.00, 45000.00, 'Pembelian dengan diskon 10%', 1, 1, '2026-12-22 11:56:03', '2026-12-24 01:28:02', 2, 3, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `purchase_order_approval_events`
--

CREATE TABLE `purchase_order_approval_events` (
  `id` bigint UNSIGNED NOT NULL,
  `purchase_order_id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `event_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `from_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `to_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actor_id` bigint UNSIGNED DEFAULT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
(33, 11, 23, 5.000, 3, 1.000000, 800.00, 0.00, 4000.00, NULL, '2026-12-13 05:48:02', '2026-12-13 05:48:02'),
(34, 12, 22, 15.000, 3, 1.000000, 600.00, 0.00, 9000.00, NULL, '2026-12-19 16:56:35', '2026-12-19 16:56:35'),
(35, 13, 12, 100.000, 3, 1.000000, 500.00, 0.00, 50000.00, NULL, '2026-12-22 11:56:03', '2026-12-22 11:56:03');

-- --------------------------------------------------------

--
-- Table structure for table `purchase_order_workflow_configs`
--

CREATE TABLE `purchase_order_workflow_configs` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `workflow_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Default Purchase Order',
  `steps_json` json NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `purchase_order_workflow_steps`
--

CREATE TABLE `purchase_order_workflow_steps` (
  `id` bigint UNSIGNED NOT NULL,
  `purchase_order_id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `workflow_config_id` bigint UNSIGNED DEFAULT NULL,
  `workflow_round` smallint UNSIGNED NOT NULL DEFAULT '1',
  `step_order` smallint UNSIGNED NOT NULL,
  `step_key` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `step_label` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'waiting',
  `actor_id` bigint UNSIGNED DEFAULT NULL,
  `acted_at` datetime DEFAULT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
-- Table structure for table `purchase_return_invoice_allocations`
--

CREATE TABLE `purchase_return_invoice_allocations` (
  `id` bigint UNSIGNED NOT NULL,
  `purchase_return_item_id` bigint UNSIGNED NOT NULL,
  `goods_receipt_item_id` bigint UNSIGNED NOT NULL,
  `purchase_invoice_id` bigint UNSIGNED NOT NULL,
  `quantity_base_allocated` decimal(18,3) NOT NULL,
  `credit_amount` decimal(18,2) NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL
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
  `uninvoiced_quantity_base` decimal(18,3) DEFAULT NULL,
  `unit_cost` decimal(18,6) NOT NULL DEFAULT '0.000000',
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
  `cashier_shift_id` bigint UNSIGNED DEFAULT NULL,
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

--
-- Dumping data for table `sales`
--

INSERT INTO `sales` (`id`, `sale_number`, `organization_id`, `organization_unit_id`, `cashier_shift_id`, `location_id`, `customer_id`, `sale_date`, `status`, `subtotal`, `discount_amount`, `tax_amount`, `rounding_amount`, `total_amount`, `paid_amount`, `amount_received`, `change_amount`, `payment_status`, `settlement_mode`, `payment_method`, `reference_number`, `due_date`, `collateral_note`, `notes`, `created_by`, `updated_by`, `created_at`, `updated_at`) VALUES
(32, 'POS-CABMAJ-20261219-000003', 2, 3, NULL, 1, NULL, '2026-12-19 19:14:36', 'draft', 2400.00, 0.00, 0.00, 0.00, 2400.00, 0.00, 0.00, 0.00, 'unpaid', 'paid', NULL, NULL, NULL, NULL, NULL, 1, 1, '2026-12-19 19:14:36', '2026-12-19 19:15:57'),
(33, 'POS-CABMAJ-20261219-000004', 2, 3, NULL, 1, NULL, '2026-12-19 19:19:48', 'draft', 2400.00, 0.00, 0.00, 0.00, 2400.00, 0.00, 0.00, 0.00, 'unpaid', 'paid', NULL, NULL, NULL, NULL, NULL, 1, 1, '2026-12-19 19:19:48', '2026-12-19 19:20:35'),
(34, 'POS-CABMAJ-20261219-000005', 2, 3, NULL, 1, NULL, '2026-12-19 19:20:39', 'draft', 2400.00, 0.00, 0.00, 0.00, 2400.00, 0.00, 0.00, 0.00, 'unpaid', 'paid', NULL, NULL, NULL, NULL, NULL, 1, 1, '2026-12-19 19:20:39', '2026-12-19 19:53:57'),
(35, 'POS-CABMAJ-20261220-000002', 2, 3, 2, 1, NULL, '2026-12-20 20:39:53', 'posted', 2400.00, 0.00, 0.00, 0.00, 2400.00, 2400.00, 2400.00, 0.00, 'paid', 'paid', 'cash', NULL, NULL, NULL, NULL, 1, 1, '2026-12-20 20:39:53', '2026-12-20 20:39:53'),
(36, 'POS-CABMAJ-20261220-000003', 2, 3, 2, 1, NULL, '2026-12-20 21:05:34', 'posted', 1200.00, 0.00, 0.00, 0.00, 1200.00, 1200.00, 1200.00, 0.00, 'paid', 'paid', 'cash', NULL, NULL, NULL, NULL, 1, 1, '2026-12-20 21:05:34', '2026-12-20 21:05:34'),
(37, 'POS-CABMAJ-20261220-000004', 2, 3, 2, 1, NULL, '2026-12-20 22:32:54', 'posted', 1200.00, 0.00, 0.00, 0.00, 1200.00, 1200.00, 1200.00, 0.00, 'paid', 'paid', 'cash', NULL, NULL, NULL, NULL, 1, 1, '2026-12-20 22:32:54', '2026-12-20 22:32:55'),
(38, 'POS-CABMAJ-20261220-000005', 2, 3, 2, 1, NULL, '2026-12-20 23:14:39', 'posted', 1200.00, 0.00, 0.00, 0.00, 1200.00, 1200.00, 1200.00, 0.00, 'paid', 'paid', 'cash', NULL, NULL, NULL, NULL, 1, 1, '2026-12-20 23:14:39', '2026-12-20 23:14:39'),
(39, 'POS-CABMAJ-20261220-000006', 2, 3, 2, 1, NULL, '2026-12-20 23:25:27', 'posted', 1200.00, 1.00, 11.99, 0.00, 1210.99, 1210.99, 1210.99, 0.00, 'paid', 'paid', 'cash', NULL, NULL, NULL, NULL, 1, 1, '2026-12-20 23:25:27', '2026-12-20 23:25:27'),
(40, 'POS-CABMAJ-20261220-000007', 2, 3, 2, 1, NULL, '2026-12-20 23:36:09', 'posted', 22700.00, 0.00, 0.00, 0.00, 22700.00, 22700.00, 22700.00, 0.00, 'paid', 'paid', 'cash', NULL, NULL, NULL, NULL, 1, 1, '2026-12-20 23:36:09', '2026-12-20 23:36:09'),
(41, 'POS-CABMAJ-20261221-000001', 2, 3, 2, 1, NULL, '2026-12-21 00:02:30', 'posted', 1200.00, 0.00, 0.00, 0.00, 1200.00, 1200.00, 1200.00, 0.00, 'paid', 'paid', 'cash', NULL, NULL, NULL, NULL, 1, 1, '2026-12-21 00:02:30', '2026-12-21 00:02:30'),
(42, 'POS-CABMAJ-20261221-000002', 2, 3, 2, 1, NULL, '2026-12-21 00:03:20', 'posted', 1200.00, 1.00, 11.99, 0.00, 1233.99, 1233.99, 1233.99, 0.00, 'paid', 'paid', 'cash', NULL, NULL, NULL, 'test', 1, 1, '2026-12-21 00:03:20', '2026-12-21 00:03:20');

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

--
-- Dumping data for table `sales_audit_logs`
--

INSERT INTO `sales_audit_logs` (`id`, `sale_id`, `action`, `old_status`, `new_status`, `user_id`, `payload`, `created_at`) VALUES
(1, 35, 'posted', 'draft', 'posted', 1, '{\"paid_amount\": 2400, \"payment_method\": \"cash\", \"cashier_shift_id\": 2}', '2026-12-20 20:39:53'),
(2, 36, 'posted', 'draft', 'posted', 1, '{\"paid_amount\": 1200, \"payment_method\": \"cash\", \"cashier_shift_id\": 2}', '2026-12-20 21:05:34'),
(3, 37, 'posted', 'draft', 'posted', 1, '{\"paid_amount\": 1200, \"payment_method\": \"cash\", \"cashier_shift_id\": 2}', '2026-12-20 22:32:55'),
(4, 38, 'posted', 'draft', 'posted', 1, '{\"paid_amount\": 1200, \"payment_method\": \"cash\", \"cashier_shift_id\": 2}', '2026-12-20 23:14:39'),
(5, 39, 'posted', 'draft', 'posted', 1, '{\"paid_amount\": 1210.99, \"payment_method\": \"cash\", \"cashier_shift_id\": 2}', '2026-12-20 23:25:27'),
(6, 40, 'posted', 'draft', 'posted', 1, '{\"paid_amount\": 22700, \"payment_method\": \"cash\", \"cashier_shift_id\": 2}', '2026-12-20 23:36:09'),
(7, 41, 'posted', 'draft', 'posted', 1, '{\"paid_amount\": 1200, \"payment_method\": \"cash\", \"cashier_shift_id\": 2}', '2026-12-21 00:02:30'),
(8, 42, 'posted', 'draft', 'posted', 1, '{\"paid_amount\": 1233.99, \"payment_method\": \"cash\", \"cashier_shift_id\": 2}', '2026-12-21 00:03:20');

-- --------------------------------------------------------

--
-- Table structure for table `sales_number_reservations`
--

CREATE TABLE `sales_number_reservations` (
  `id` bigint UNSIGNED NOT NULL,
  `reservation_key` varchar(128) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sale_number` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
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
(59, 't2.u3.0dddb81c2925e2123744c0f38c4d04cec88cd56a960fd3c779da53ad76bda2b3', 'POS-CABMAJ-20261211-000002', 'CABMAJ', 2, 3, 1, NULL, 'reserved', '2026-12-11 19:47:52', '2026-12-11 19:47:52'),
(60, 't2.u3.326979a796cb496d644f16cdca8d136e8aa251763f7503c83cbccfce91dadfb8', 'POS-CABMAJ-20261218-000001', 'CABMAJ', 2, 3, 1, NULL, 'reserved', '2026-12-18 08:48:59', '2026-12-18 08:48:59'),
(61, 't2.u3.d01e1847bf576c3689fe205a3c6f27c99ff7a9bf2851746d79950c64b00976c5', 'POS-CABMAJ-20261218-000002', 'CABMAJ', 2, 3, 1, NULL, 'reserved', '2026-12-18 22:26:34', '2026-12-18 22:26:34'),
(62, 't2.u3.d11f4b999c860c3451b2842e3053adc541817b27247169217774b4a5d38afc6b', 'POS-CABMAJ-20261219-000001', 'CABMAJ', 2, 3, 1, NULL, 'reserved', '2026-12-19 14:22:25', '2026-12-19 14:22:25'),
(63, 't2.u3.609d2225d50190135a5fe1222a90c85022660b18ce1442940f7333bb1c1500d6', 'POS-CABMAJ-20261219-000002', 'CABMAJ', 2, 3, 1, NULL, 'reserved', '2026-12-19 15:30:21', '2026-12-19 15:30:21'),
(64, 't2.u3.a22078406f1914bed54825dc349aa7295a3882d9778632410472897d14798aad', 'POS-CABMAJ-20261219-000003', 'CABMAJ', 2, 3, 1, 32, 'consumed', '2026-12-19 17:41:50', '2026-12-19 19:14:36'),
(65, 't2.u3.3d6086d506ac520e290c340c911034289d3556afff961f126bdeee6370b442eb', 'POS-CABMAJ-20261219-000004', 'CABMAJ', 2, 3, 1, 33, 'consumed', '2026-12-19 19:19:43', '2026-12-19 19:19:48'),
(66, 't2.u3.14ad89c9b8b3f883f63605d05bd27afbab64cff94bb77959397db384d710106c', 'POS-CABMAJ-20261219-000005', 'CABMAJ', 2, 3, 1, 34, 'consumed', '2026-12-19 19:20:39', '2026-12-19 19:20:39'),
(67, 't2.u3.cb43b15be3c9de16c845f6d597e56f36170a2fc7b8abf811f402aca75ed74f8c', 'POS-CABMAJ-20261219-000006', 'CABMAJ', 2, 3, 1, NULL, 'reserved', '2026-12-19 19:46:51', '2026-12-19 19:46:51'),
(68, 't2.u3.e3bb15f18afc8b5735423f0db46046c88dd949329ba24ad9413794a782bb1df8', 'POS-CABMAJ-20261219-000007', 'CABMAJ', 2, 3, 1, NULL, 'reserved', '2026-12-19 19:54:05', '2026-12-19 19:54:05'),
(69, 't2.u3.81b47f2bd0b1c5a31d38791b8baba3709cbda90b285e2c5e7b2143738c09caf4', 'POS-CABMAJ-20261220-000001', 'CABMAJ', 2, 3, 1, NULL, 'reserved', '2026-12-20 14:16:12', '2026-12-20 14:16:12'),
(70, 't2.u3.e28bef6a141456fac7a8ceb05b8cf9e4145deaf0def66a0dfb5741bb0bba3d8b', 'POS-CABMAJ-20261220-000002', 'CABMAJ', 2, 3, 1, 35, 'consumed', '2026-12-20 19:35:07', '2026-12-20 20:39:53'),
(71, 't2.u3.8707dd86c3b69a6fec85b02b6e8b2111c6e510003388c2fff8e4a1f2144d7d24', 'POS-CABMAJ-20261220-000003', 'CABMAJ', 2, 3, 1, 36, 'consumed', '2026-12-20 21:04:36', '2026-12-20 21:05:34'),
(72, 't2.u3.9347dda8454f5bdc9fe979fbdd8102e505db2631be773aff69d85ae2b35faa6d', 'POS-CABMAJ-20261220-000004', 'CABMAJ', 2, 3, 1, 37, 'consumed', '2026-12-20 22:32:37', '2026-12-20 22:32:54'),
(73, 't2.u3.ff90c91e8f9f737751a39cb9d8e264bc6844f7292b4cb3954c982617662d834e', 'POS-CABMAJ-20261220-000005', 'CABMAJ', 2, 3, 1, 38, 'consumed', '2026-12-20 22:59:43', '2026-12-20 23:14:39'),
(74, 't2.u3.d61228fa0751b98d7a8e4fe43717c4bd60cf797f7d58a7c71745fe0e4fbba43a', 'POS-CABMAJ-20261220-000006', 'CABMAJ', 2, 3, 1, 39, 'consumed', '2026-12-20 23:25:07', '2026-12-20 23:25:27'),
(75, 't2.u3.c098035056c5df215c0a31b12ae48c8ebf173253414745a40a458dfac3f3b777', 'POS-CABMAJ-20261220-000007', 'CABMAJ', 2, 3, 1, 40, 'consumed', '2026-12-20 23:35:04', '2026-12-20 23:36:09'),
(76, 't2.u3.ed07f0c8086c23c75e5988e8241510bc3f96386590a8b420bc0775b1cc87832d', 'POS-CABMAJ-20261221-000001', 'CABMAJ', 2, 3, 1, 41, 'consumed', '2026-12-21 00:02:14', '2026-12-21 00:02:30'),
(77, 't2.u3.e2859c591900b75875367be3ed021bebaefdcec7581af70ebc2975bbcfcc115f', 'POS-CABMAJ-20261221-000002', 'CABMAJ', 2, 3, 1, 42, 'consumed', '2026-12-21 00:02:46', '2026-12-21 00:03:20'),
(78, 't2.u3.28fcde4ac4f3c7c063b019f810732a7546e7793040c75c65d631e79958494e6c', 'POS-CABMAJ-20261221-000003', 'CABMAJ', 2, 3, 1, NULL, 'reserved', '2026-12-21 00:09:21', '2026-12-21 00:09:21'),
(79, 't2.u3.a7f913c5644176ff5e599180b11055bf7d5ac09f79860fa8a5a127aa31e8c0ef', 'POS-CABMAJ-20261221-000004', 'CABMAJ', 2, 3, 1, NULL, 'reserved', '2026-12-21 14:22:52', '2026-12-21 14:22:52');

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

--
-- Dumping data for table `sale_additional_charges`
--

INSERT INTO `sale_additional_charges` (`id`, `sale_id`, `type`, `label`, `description`, `amount`, `created_at`, `updated_at`) VALUES
(3, 42, 'other', 'Biaya lainnya', 'a', 23.00, '2026-12-21 00:03:20', '2026-12-21 00:03:20');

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

--
-- Dumping data for table `sale_items`
--

INSERT INTO `sale_items` (`id`, `sale_id`, `organization_id`, `organization_unit_id`, `product_id`, `batch_id`, `quantity`, `unit_id`, `conversion_factor`, `unit_price`, `discount_amount`, `subtotal`, `unit_cost`, `notes`, `created_at`, `updated_at`) VALUES
(22, 32, 2, 3, 19, NULL, 2.000, 3, 1.000000, 1200.00, 0.00, 2400.00, 0.000000, NULL, '2026-12-19 19:14:36', '2026-12-19 19:14:36'),
(23, 33, 2, 3, 19, NULL, 2.000, 3, 1.000000, 1200.00, 0.00, 2400.00, 0.000000, NULL, '2026-12-19 19:19:48', '2026-12-19 19:19:48'),
(24, 34, 2, 3, 19, NULL, 2.000, 3, 1.000000, 1200.00, 0.00, 2400.00, 0.000000, NULL, '2026-12-19 19:20:39', '2026-12-19 19:20:39'),
(25, 35, 2, 3, 19, 48, 2.000, 3, 1.000000, 1200.00, 0.00, 2400.00, 700.000000, NULL, '2026-12-20 20:39:53', '2026-12-20 20:39:53'),
(26, 36, 2, 3, 19, 48, 1.000, 3, 1.000000, 1200.00, 0.00, 1200.00, 700.000000, NULL, '2026-12-20 21:05:34', '2026-12-20 21:05:34'),
(27, 37, 2, 3, 19, 48, 1.000, 3, 1.000000, 1200.00, 0.00, 1200.00, 700.000000, NULL, '2026-12-20 22:32:54', '2026-12-20 22:32:54'),
(28, 38, 2, 3, 19, 48, 1.000, 3, 1.000000, 1200.00, 0.00, 1200.00, 700.000000, NULL, '2026-12-20 23:14:39', '2026-12-20 23:14:39'),
(29, 39, 2, 3, 19, 48, 1.000, 3, 1.000000, 1200.00, 0.00, 1200.00, 700.000000, NULL, '2026-12-20 23:25:27', '2026-12-20 23:25:27'),
(30, 40, 2, 3, 23, 56, 1.000, 3, 1.000000, 1500.00, 0.00, 1500.00, 800.000000, NULL, '2026-12-20 23:36:09', '2026-12-20 23:36:09'),
(31, 40, 2, 3, 23, 56, 1.000, 5, 1.000000, 20000.00, 0.00, 20000.00, 800.000000, NULL, '2026-12-20 23:36:09', '2026-12-20 23:36:09'),
(32, 40, 2, 3, 19, 48, 1.000, 3, 1.000000, 1200.00, 0.00, 1200.00, 700.000000, NULL, '2026-12-20 23:36:09', '2026-12-20 23:36:09'),
(33, 41, 2, 3, 19, 48, 1.000, 3, 1.000000, 1200.00, 0.00, 1200.00, 700.000000, NULL, '2026-12-21 00:02:30', '2026-12-21 00:02:30'),
(34, 42, 2, 3, 19, 48, 1.000, 3, 1.000000, 1200.00, 0.00, 1200.00, 700.000000, NULL, '2026-12-21 00:03:20', '2026-12-21 00:03:20');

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

--
-- Dumping data for table `sale_sync_requests`
--

INSERT INTO `sale_sync_requests` (`id`, `user_id`, `idempotency_key`, `payload_hash`, `organization_id`, `organization_unit_id`, `sale_id`, `created_at`, `updated_at`) VALUES
(11, 1, 't2.u3.574873420662a13c0a0cb0528f1317df3ef16fcbdcf7d0406f577de7a408beae', '0abe6a99f68407e061a456165dcee3fa09bd630650381972b2f2abfda3bd0cb3', 2, 3, 35, '2026-12-20 20:39:53', '2026-12-20 20:39:54'),
(12, 1, 't2.u3.d5ff7e4fcb57e987ebff5b13602a311023cb5fcf549b16e69bc16bc0867c914e', '651fcc646921d392b19e36d06118520b985310e8abca59dc93e3f9f500580020', 2, 3, 36, '2026-12-20 21:05:34', '2026-12-20 21:05:34'),
(13, 1, 't2.u3.f7ea092592a1b125e29102327457e341a577ce59cb3ba44d0012b2850554cfc5', 'a883f48c08750cb4aa71705ecd9e709d27c185063787f3673a9d965a7c92141e', 2, 3, 37, '2026-12-20 22:32:54', '2026-12-20 22:32:55'),
(14, 1, 't2.u3.9a7c10cbc49d9b5d47fa84dedfe4f5dfaa240d4c5b3ea1e91c60449e3e39f7d0', '4791a0a86c59cdb8745031961719a155723782bcf374f7e66ce3089d08753c13', 2, 3, 38, '2026-12-20 23:14:39', '2026-12-20 23:14:39'),
(15, 1, 't2.u3.598561a315c991d00907c12d3e1ced1c290f4cea87097ea5f2d2448af1633bc4', 'd6844ada34ad7a75bf2f9043a8a92fad44996206a984764a8c7c1f1836ef8d5c', 2, 3, 39, '2026-12-20 23:25:27', '2026-12-20 23:25:27'),
(16, 1, 't2.u3.7854ae9c2f6f2a226ed0270312629e693a6e3577bab366dc3d80b9c4eef24a7e', 'b8ccfd0968df1ac0a1ce95a8232b38c9a29763499f20b913992d59a80dbe677b', 2, 3, 40, '2026-12-20 23:36:09', '2026-12-20 23:36:09'),
(17, 1, 't2.u3.a0dca5fa31d27bd7080abfd257c57d23c9c43945b626feea6d6e7242e40b8fe6', '31948bca652d3315117435ec28cb9fe98139b7169b2fcfac4e903a7257e79c82', 2, 3, 41, '2026-12-21 00:02:30', '2026-12-21 00:02:30'),
(18, 1, 't2.u3.e697ab146cb46b96eab49449897163e912bb6a5b75a9994468eaa51048773646', 'c7c262271b93b1d80da52e8f85dc47ad97ba4275cac66b656d212ca2b3986e67', 2, 3, 42, '2026-12-21 00:03:20', '2026-12-21 00:03:20');

-- --------------------------------------------------------

--
-- Table structure for table `stock_adjustments`
--

CREATE TABLE `stock_adjustments` (
  `id` bigint UNSIGNED NOT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL,
  `location_id` bigint UNSIGNED NOT NULL,
  `adjustment_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `adjustment_date` date NOT NULL,
  `status` enum('draft','posted','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `reason` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `total_gain_value` decimal(18,2) NOT NULL DEFAULT '0.00',
  `total_loss_value` decimal(18,2) NOT NULL DEFAULT '0.00',
  `created_by` bigint UNSIGNED NOT NULL,
  `posted_by` bigint UNSIGNED DEFAULT NULL,
  `cancelled_by` bigint UNSIGNED DEFAULT NULL,
  `posted_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_adjustment_items`
--

CREATE TABLE `stock_adjustment_items` (
  `id` bigint UNSIGNED NOT NULL,
  `stock_adjustment_id` bigint UNSIGNED NOT NULL,
  `product_id` bigint UNSIGNED NOT NULL,
  `batch_id` bigint UNSIGNED DEFAULT NULL,
  `serial_number` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `tracking_method` enum('none','lot','serial') COLLATE utf8mb4_unicode_ci NOT NULL,
  `direction` enum('in','out') COLLATE utf8mb4_unicode_ci NOT NULL,
  `quantity` decimal(18,3) NOT NULL,
  `unit_cost` decimal(18,6) DEFAULT NULL,
  `cost_amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `notes` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL
) ;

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
(13, 23, 56, '2026-12-13 00:00:00', 'in', 'goods_receipt', 16, 2.000, 0.000, 800.000000, 'Goods Receipt GR-CABMAJ-20261213-000002', 1, NULL, 2, 3, 1),
(14, 19, 48, '2026-12-20 20:39:53', 'out', 'sale', 35, 0.000, 2.000, 700.000000, 'Penjualan POS POS-CABMAJ-20261220-000002', 1, '2026-12-20 20:39:53', 2, 3, 1),
(15, 19, 48, '2026-12-20 21:05:34', 'out', 'sale', 36, 0.000, 1.000, 700.000000, 'Penjualan POS POS-CABMAJ-20261220-000003', 1, '2026-12-20 21:05:34', 2, 3, 1),
(16, 19, 48, '2026-12-20 22:32:54', 'out', 'sale', 37, 0.000, 1.000, 700.000000, 'Penjualan POS POS-CABMAJ-20261220-000004', 1, '2026-12-20 22:32:54', 2, 3, 1),
(17, 19, 48, '2026-12-20 23:14:39', 'out', 'sale', 38, 0.000, 1.000, 700.000000, 'Penjualan POS POS-CABMAJ-20261220-000005', 1, '2026-12-20 23:14:39', 2, 3, 1),
(18, 19, 48, '2026-12-20 23:25:27', 'out', 'sale', 39, 0.000, 1.000, 700.000000, 'Penjualan POS POS-CABMAJ-20261220-000006', 1, '2026-12-20 23:25:27', 2, 3, 1),
(19, 19, 48, '2026-12-20 23:36:09', 'out', 'sale', 40, 0.000, 1.000, 700.000000, 'Penjualan POS POS-CABMAJ-20261220-000007', 1, '2026-12-20 23:36:09', 2, 3, 1),
(20, 23, 56, '2026-12-20 23:36:09', 'out', 'sale', 40, 0.000, 1.000, 800.000000, 'Penjualan POS POS-CABMAJ-20261220-000007', 1, '2026-12-20 23:36:09', 2, 3, 1),
(21, 23, 56, '2026-12-20 23:36:09', 'out', 'sale', 40, 0.000, 1.000, 800.000000, 'Penjualan POS POS-CABMAJ-20261220-000007', 1, '2026-12-20 23:36:09', 2, 3, 1),
(22, 19, 48, '2026-12-21 00:02:30', 'out', 'sale', 41, 0.000, 1.000, 700.000000, 'Penjualan POS POS-CABMAJ-20261221-000001', 1, '2026-12-21 00:02:30', 2, 3, 1),
(23, 19, 48, '2026-12-21 00:03:20', 'out', 'sale', 42, 0.000, 1.000, 700.000000, 'Penjualan POS POS-CABMAJ-20261221-000002', 1, '2026-12-21 00:03:20', 2, 3, 1),
(24, 12, 57, '2026-12-22 00:00:00', 'in', 'goods_receipt', 19, 3.000, 0.000, 500.000000, 'Goods Receipt GR-CABMAJ-20261222-000001', 1, NULL, 2, 3, 1),
(25, 12, 58, '2026-12-22 00:00:00', 'in', 'goods_receipt', 21, 1.000, 0.000, 500.000000, 'Goods Receipt GR-CABMAJ-20261222-000003', 1, NULL, 2, 3, 1),
(26, 12, 59, '2026-12-22 00:00:00', 'in', 'goods_receipt', 22, 1.000, 0.000, 500.000000, 'Goods Receipt GR-CABMAJ-20261222-000004', 1, NULL, 2, 3, 1),
(27, 12, 60, '2026-12-23 00:00:00', 'in', 'goods_receipt', 23, 2.000, 0.000, 450.000000, 'Goods Receipt GR-CABMAJ-20261223-000001', 1, NULL, 2, 3, 1),
(28, 12, 61, '2026-12-23 00:00:00', 'in', 'goods_receipt', 24, 1.000, 0.000, 450.000000, 'Goods Receipt GR-CABMAJ-20261223-000002', 1, NULL, 2, 3, 1),
(29, 12, 62, '2026-12-22 00:00:00', 'in', 'goods_receipt', 20, 2.000, 0.000, 500.000000, 'Goods Receipt GR-CABMAJ-20261222-000002', 1, NULL, 2, 3, 1),
(30, 12, 63, '2026-12-24 00:00:00', 'in', 'goods_receipt', 25, 5.000, 0.000, 450.000000, 'Goods Receipt GR-CABMAJ-20261224-000001', 1, NULL, 2, 3, 1),
(31, 12, 64, '2026-12-24 00:00:00', 'in', 'goods_receipt', 26, 3.000, 0.000, 450.000000, 'Goods Receipt GR-CABMAJ-20261224-000002', 1, NULL, 2, 3, 1),
(32, 12, 65, '2026-12-24 00:00:00', 'in', 'goods_receipt', 27, 11.000, 0.000, 450.000000, 'Goods Receipt GR-CABMAJ-20261224-000003', 1, NULL, 2, 3, 1);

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
(3, 2, 'SUP-CNA-00002', 'KIMIA FARMA', '0812345678', 'farma@gmail.com', 'jkdjskdjsd', 1, 1, NULL, '2026-12-09 23:57:32', '2026-12-09 23:57:32'),
(4, 2, 'SUP-CNA-00003', 'PT Angkasa', '088888888', 'suppliar@gmail.com', 'luar jauhh', 1, 1, NULL, '2026-12-19 16:59:04', '2026-12-19 16:59:04');

-- --------------------------------------------------------

--
-- Table structure for table `supplier_payments`
--

CREATE TABLE `supplier_payments` (
  `id` bigint UNSIGNED NOT NULL,
  `payment_number` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `idempotency_key` char(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `supplier_id` bigint UNSIGNED NOT NULL,
  `purchase_order_id` bigint UNSIGNED DEFAULT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(18,2) NOT NULL DEFAULT '0.00',
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'posted',
  `void_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `voided_by` bigint UNSIGNED DEFAULT NULL,
  `voided_at` datetime DEFAULT NULL,
  `payment_method` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `organization_id` bigint UNSIGNED NOT NULL,
  `organization_unit_id` bigint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `supplier_payments`
--

INSERT INTO `supplier_payments` (`id`, `payment_number`, `idempotency_key`, `supplier_id`, `purchase_order_id`, `payment_date`, `amount`, `status`, `void_reason`, `voided_by`, `voided_at`, `payment_method`, `reference_number`, `notes`, `created_by`, `created_at`, `updated_at`, `organization_id`, `organization_unit_id`) VALUES
(1, 'SP-CABMAJ-20261222-000001', NULL, 3, NULL, '2026-12-22', 5600.00, 'posted', NULL, NULL, NULL, 'transfer', NULL, NULL, 1, NULL, NULL, 2, 3),
(2, 'SP-CABMAJ-20261222-000002', NULL, 3, NULL, '2026-12-22', 700.00, 'posted', NULL, NULL, NULL, 'transfer', '123', 'sas', 1, NULL, NULL, 2, 3),
(3, 'SP-CABMAJ-20261223-000001', NULL, 4, NULL, '2026-12-23', 500.00, 'posted', NULL, NULL, NULL, 'cash', '11111111111', 'tessssssssssssssss', 1, NULL, NULL, 2, 3),
(4, 'SP-CABMAJ-20261224-000001', '187ef228-040e-4c57-bc95-045317063a98', 4, NULL, '2026-12-24', 3600.00, 'posted', NULL, NULL, NULL, 'cash', 'uiuiu', 'monyet', 1, NULL, NULL, 2, 3);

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
  `updated_at` datetime DEFAULT NULL,
  `voided_at` datetime DEFAULT NULL,
  `voided_by` bigint UNSIGNED DEFAULT NULL,
  `void_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `supplier_payment_allocations`
--

INSERT INTO `supplier_payment_allocations` (`id`, `supplier_payment_id`, `purchase_invoice_id`, `allocated_amount`, `allocation_date`, `notes`, `created_by`, `organization_id`, `organization_unit_id`, `created_at`, `updated_at`, `voided_at`, `voided_by`, `void_reason`) VALUES
(1, 1, 2, 5600.00, '2026-12-22', NULL, 1, 2, 3, '2026-12-22 17:46:35', '2026-12-22 17:46:35', NULL, NULL, NULL),
(2, 2, 6, 700.00, '2026-12-22', 'sas', 1, 2, 3, '2026-12-22 22:20:18', '2026-12-22 22:20:18', NULL, NULL, NULL),
(3, 3, 4, 500.00, '2026-12-23', 'tessssssssssssssss', 1, 2, 3, '2026-12-23 11:44:45', '2026-12-23 11:44:45', NULL, NULL, NULL),
(4, 4, 9, 1350.00, '2026-12-24', 'monyet', 1, 2, 3, '2026-12-24 04:57:56', '2026-12-24 04:57:56', NULL, NULL, NULL),
(5, 4, 12, 2250.00, '2026-12-24', 'monyet', 1, 2, 3, '2026-12-24 04:57:56', '2026-12-24 04:57:56', NULL, NULL, NULL);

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
-- Indexes for table `accounting_account_mappings`
--
ALTER TABLE `accounting_account_mappings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_accounting_mapping_scope` (`organization_id`,`organization_unit_id`,`mapping_key`),
  ADD KEY `idx_accounting_mapping_account` (`account_id`),
  ADD KEY `fk_accounting_mapping_account_tenant` (`account_id`,`organization_id`);

--
-- Indexes for table `accounting_periods`
--
ALTER TABLE `accounting_periods`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_accounting_period` (`organization_id`,`organization_unit_id`,`period_year`,`period_month`),
  ADD UNIQUE KEY `uq_accounting_period_id_tenant` (`id`,`organization_id`,`organization_unit_id`),
  ADD KEY `idx_accounting_period_status` (`organization_id`,`organization_unit_id`,`status`,`start_date`,`end_date`);

--
-- Indexes for table `account_types`
--
ALTER TABLE `account_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_account_type_code` (`code`),
  ADD KEY `idx_account_type_active` (`is_active`,`sort_order`);

--
-- Indexes for table `active_ingredients`
--
ALTER TABLE `active_ingredients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_ai_name` (`name`);

--
-- Indexes for table `cashier_shifts`
--
ALTER TABLE `cashier_shifts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cashier_shift_number` (`organization_id`,`organization_unit_id`,`shift_number`),
  ADD UNIQUE KEY `uq_cashier_active_shift` (`organization_id`,`organization_unit_id`,`active_cashier_user_id`),
  ADD KEY `idx_cashier_shift_date` (`organization_id`,`organization_unit_id`,`opened_at`),
  ADD KEY `idx_cashier_shift_cashier` (`cashier_user_id`,`opened_at`),
  ADD KEY `idx_cashier_shift_status` (`status`);

--
-- Indexes for table `cash_transactions`
--
ALTER TABLE `cash_transactions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_ct_tenant_number` (`organization_id`,`transaction_number`),
  ADD KEY `transaction_date` (`transaction_date`),
  ADD KEY `transaction_type` (`transaction_type`),
  ADD KEY `reference_type_reference_id` (`reference_type`,`reference_id`),
  ADD KEY `idx_ct_org_unit_date` (`organization_id`,`organization_unit_id`,`transaction_date`),
  ADD KEY `idx_cash_transactions_cashier_shift` (`cashier_shift_id`);

--
-- Indexes for table `cash_transfers`
--
ALTER TABLE `cash_transfers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_cash_transfer_number` (`organization_id`,`organization_unit_id`,`transfer_number`),
  ADD KEY `idx_cash_transfer_date` (`organization_id`,`organization_unit_id`,`transfer_date`,`status`);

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
-- Indexes for table `chart_of_accounts`
--
ALTER TABLE `chart_of_accounts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_coa_organization_code` (`organization_id`,`code`),
  ADD UNIQUE KEY `uq_coa_id_org` (`id`,`organization_id`),
  ADD KEY `idx_coa_parent` (`organization_id`,`parent_id`),
  ADD KEY `idx_coa_type` (`organization_id`,`account_type`,`is_active`),
  ADD KEY `fk_coa_parent_tenant` (`parent_id`,`organization_id`),
  ADD KEY `fk_coa_account_type` (`account_type_id`),
  ADD KEY `idx_coa_account_type` (`organization_id`,`account_type_id`,`is_active`);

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
  ADD KEY `idx_cp_org_unit_date` (`organization_id`,`organization_unit_id`,`payment_date`),
  ADD KEY `idx_customer_payments_cashier_shift` (`cashier_shift_id`);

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
  ADD KEY `idx_expenses_tenant_unit` (`organization_id`,`organization_unit_id`),
  ADD KEY `idx_expenses_cashier_shift` (`cashier_shift_id`);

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
-- Indexes for table `goods_receipt_item_lines`
--
ALTER TABLE `goods_receipt_item_lines`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_grl_item` (`goods_receipt_item_id`);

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
  ADD KEY `fk_inventory_layers_batch_tenant` (`batch_id`,`product_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `idx_inventory_layer_source` (`organization_id`,`organization_unit_id`,`source_type`,`source_id`);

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
  ADD KEY `idx_inventory_locations_tenant` (`organization_id`,`organization_unit_id`,`is_active`),
  ADD KEY `idx_inventory_locations_parent` (`organization_id`,`organization_unit_id`,`parent_location_id`);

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
-- Indexes for table `journal_entries`
--
ALTER TABLE `journal_entries`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_journal_number` (`organization_id`,`organization_unit_id`,`journal_number`),
  ADD UNIQUE KEY `uq_journal_id_tenant` (`id`,`organization_id`,`organization_unit_id`),
  ADD UNIQUE KEY `uq_journal_source_event` (`organization_id`,`organization_unit_id`,`source_type`,`source_id`,`journal_code`),
  ADD KEY `idx_journal_date` (`organization_id`,`organization_unit_id`,`journal_date`,`status`),
  ADD KEY `idx_journal_source` (`organization_id`,`organization_unit_id`,`source_type`,`source_id`),
  ADD KEY `idx_journal_period` (`period_id`),
  ADD KEY `fk_journal_period_tenant` (`period_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `fk_journal_reversal_tenant` (`reversed_from_id`,`organization_id`,`organization_unit_id`);

--
-- Indexes for table `journal_lines`
--
ALTER TABLE `journal_lines`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_journal_line_number` (`journal_entry_id`,`line_number`),
  ADD KEY `idx_journal_lines_account` (`organization_id`,`organization_unit_id`,`account_id`,`journal_entry_id`),
  ADD KEY `idx_journal_lines_partner` (`organization_id`,`organization_unit_id`,`partner_type`,`partner_id`),
  ADD KEY `fk_journal_line_entry_tenant` (`journal_entry_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `fk_journal_line_account_tenant` (`account_id`,`organization_id`);

--
-- Indexes for table `managed_devices`
--
ALTER TABLE `managed_devices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_managed_device_key` (`organization_id`,`unit_id`,`device_key_hash`),
  ADD UNIQUE KEY `uq_managed_device_assigned_ip` (`organization_id`,`unit_id`,`assigned_ip`),
  ADD KEY `idx_managed_device_status` (`organization_id`,`unit_id`,`status`),
  ADD KEY `idx_managed_device_seen` (`organization_id`,`unit_id`,`last_seen_at`),
  ADD KEY `idx_managed_device_assigned_ip` (`organization_id`,`unit_id`,`assigned_ip`),
  ADD KEY `idx_managed_device_current_ip` (`organization_id`,`unit_id`,`current_ip`);

--
-- Indexes for table `managed_device_events`
--
ALTER TABLE `managed_device_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_managed_device_event_scope` (`organization_id`,`unit_id`,`device_id`,`created_at`),
  ADD KEY `idx_managed_device_event_type` (`organization_id`,`unit_id`,`event_type`,`created_at`);

--
-- Indexes for table `master_code_counters`
--
ALTER TABLE `master_code_counters`
  ADD PRIMARY KEY (`entity_type`,`organization_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_notifications_recipient_dedupe` (`organization_id`,`recipient_user_id`,`dedupe_key`),
  ADD KEY `idx_notifications_inbox` (`organization_id`,`recipient_user_id`,`archived_at`,`created_at`),
  ADD KEY `idx_notifications_unread` (`organization_id`,`recipient_user_id`,`read_at`,`archived_at`),
  ADD KEY `idx_notifications_unit` (`organization_id`,`organization_unit_id`,`recipient_user_id`),
  ADD KEY `idx_notifications_expiry` (`expires_at`);

--
-- Indexes for table `pharmacy_operating_settings`
--
ALTER TABLE `pharmacy_operating_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pharmacy_operating_settings_scope` (`organization_id`,`organization_unit_id`);

--
-- Indexes for table `pharmacy_replenishment_settings`
--
ALTER TABLE `pharmacy_replenishment_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pharmacy_replenishment_scope_product` (`organization_id`,`organization_unit_id`,`product_id`),
  ADD KEY `idx_pharmacy_replenishment_scope_active` (`organization_id`,`organization_unit_id`,`is_active`);

--
-- Indexes for table `pharmacy_ven_classifications`
--
ALTER TABLE `pharmacy_ven_classifications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pharmacy_ven_scope_product` (`organization_id`,`organization_unit_id`,`product_id`),
  ADD KEY `idx_pharmacy_ven_scope_class` (`organization_id`,`organization_unit_id`,`ven_class`,`is_active`);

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
-- Indexes for table `prescription_events`
--
ALTER TABLE `prescription_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_rx_events_tenant` (`organization_id`,`organization_unit_id`,`prescription_id`),
  ADD KEY `idx_rx_events_type_date` (`event_type`,`created_at`);

--
-- Indexes for table `prescription_items`
--
ALTER TABLE `prescription_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_prescription_items_prescription` (`prescription_id`),
  ADD KEY `idx_prescription_items_product_unit` (`product_id`,`unit_id`),
  ADD KEY `idx_prescription_items_sale_item` (`sale_item_id`);

--
-- Indexes for table `printer_device_configurations`
--
ALTER TABLE `printer_device_configurations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_printer_device_scope` (`organization_id`,`unit_id`,`device_key`),
  ADD KEY `idx_printer_device_unit` (`organization_id`,`unit_id`),
  ADD KEY `idx_printer_device_type` (`organization_id`,`unit_id`,`device_type`);

--
-- Indexes for table `print_templates`
--
ALTER TABLE `print_templates`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_print_templates_org_default` (`default_organization_id`,`type`),
  ADD KEY `idx_print_templates_org_type_active` (`organization_id`,`type`,`is_active`);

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
  ADD KEY `idx_pii_po_item` (`purchase_order_item_id`),
  ADD KEY `idx_purchase_invoice_items_account` (`account_id`);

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
-- Indexes for table `purchase_order_approval_events`
--
ALTER TABLE `purchase_order_approval_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_po_approval_tenant_order` (`organization_id`,`organization_unit_id`,`purchase_order_id`),
  ADD KEY `idx_po_approval_timeline` (`purchase_order_id`,`created_at`,`id`);

--
-- Indexes for table `purchase_order_items`
--
ALTER TABLE `purchase_order_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `purchase_order_id` (`purchase_order_id`),
  ADD KEY `idx_poi_product_unit` (`product_id`,`unit_id`);

--
-- Indexes for table `purchase_order_workflow_configs`
--
ALTER TABLE `purchase_order_workflow_configs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_po_workflow_config_tenant` (`organization_id`,`organization_unit_id`,`is_active`);

--
-- Indexes for table `purchase_order_workflow_steps`
--
ALTER TABLE `purchase_order_workflow_steps`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_po_workflow_step_order` (`organization_id`,`organization_unit_id`,`purchase_order_id`,`workflow_round`,`step_order`),
  ADD KEY `idx_po_workflow_step_current` (`purchase_order_id`,`status`,`step_order`);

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
-- Indexes for table `purchase_return_invoice_allocations`
--
ALTER TABLE `purchase_return_invoice_allocations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_purchase_return_invoice_line` (`purchase_return_item_id`,`purchase_invoice_id`),
  ADD KEY `idx_purchase_return_credit_invoice` (`purchase_invoice_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `idx_purchase_return_credit_receipt` (`goods_receipt_item_id`,`organization_id`,`organization_unit_id`);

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
  ADD KEY `fk_sales_location_tenant` (`location_id`,`organization_id`,`organization_unit_id`),
  ADD KEY `idx_sales_cashier_shift` (`cashier_shift_id`);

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
-- Indexes for table `stock_adjustments`
--
ALTER TABLE `stock_adjustments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_stock_adjustments_number` (`organization_id`,`organization_unit_id`,`adjustment_number`),
  ADD KEY `idx_stock_adjustments_tenant_date` (`organization_id`,`organization_unit_id`,`adjustment_date`),
  ADD KEY `idx_stock_adjustments_location_status` (`location_id`,`status`);

--
-- Indexes for table `stock_adjustment_items`
--
ALTER TABLE `stock_adjustment_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_stock_adjustment_items_header` (`stock_adjustment_id`,`id`),
  ADD KEY `idx_stock_adjustment_items_product` (`product_id`,`batch_id`);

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
  ADD UNIQUE KEY `uq_supplier_payment_idempotency` (`organization_id`,`organization_unit_id`,`idempotency_key`),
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
  ADD KEY `idx_spa_tenant` (`organization_id`,`organization_unit_id`),
  ADD KEY `idx_supplier_payment_allocations_active` (`purchase_invoice_id`,`organization_id`,`organization_unit_id`,`voided_at`);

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
-- AUTO_INCREMENT for table `accounting_account_mappings`
--
ALTER TABLE `accounting_account_mappings`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1533;

--
-- AUTO_INCREMENT for table `accounting_periods`
--
ALTER TABLE `accounting_periods`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `account_types`
--
ALTER TABLE `account_types`
  MODIFY `id` tinyint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `active_ingredients`
--
ALTER TABLE `active_ingredients`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `cashier_shifts`
--
ALTER TABLE `cashier_shifts`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `cash_transactions`
--
ALTER TABLE `cash_transactions`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `cash_transfers`
--
ALTER TABLE `cash_transfers`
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
-- AUTO_INCREMENT for table `chart_of_accounts`
--
ALTER TABLE `chart_of_accounts`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1383;

--
-- AUTO_INCREMENT for table `customers`
--
ALTER TABLE `customers`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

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
-- AUTO_INCREMENT for table `goods_receipts`
--
ALTER TABLE `goods_receipts`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT for table `goods_receipt_items`
--
ALTER TABLE `goods_receipt_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `goods_receipt_item_lines`
--
ALTER TABLE `goods_receipt_item_lines`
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
-- AUTO_INCREMENT for table `journal_entries`
--
ALTER TABLE `journal_entries`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT for table `journal_lines`
--
ALTER TABLE `journal_lines`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=71;

--
-- AUTO_INCREMENT for table `managed_devices`
--
ALTER TABLE `managed_devices`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `managed_device_events`
--
ALTER TABLE `managed_device_events`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pharmacy_operating_settings`
--
ALTER TABLE `pharmacy_operating_settings`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `pharmacy_replenishment_settings`
--
ALTER TABLE `pharmacy_replenishment_settings`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pharmacy_ven_classifications`
--
ALTER TABLE `pharmacy_ven_classifications`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `prescriptions`
--
ALTER TABLE `prescriptions`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `prescription_events`
--
ALTER TABLE `prescription_events`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `prescription_items`
--
ALTER TABLE `prescription_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `printer_device_configurations`
--
ALTER TABLE `printer_device_configurations`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `print_templates`
--
ALTER TABLE `print_templates`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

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
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `purchase_invoice_items`
--
ALTER TABLE `purchase_invoice_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `purchase_invoice_receipt_allocations`
--
ALTER TABLE `purchase_invoice_receipt_allocations`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `purchase_orders`
--
ALTER TABLE `purchase_orders`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `purchase_order_approval_events`
--
ALTER TABLE `purchase_order_approval_events`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `purchase_order_items`
--
ALTER TABLE `purchase_order_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `purchase_order_workflow_configs`
--
ALTER TABLE `purchase_order_workflow_configs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `purchase_order_workflow_steps`
--
ALTER TABLE `purchase_order_workflow_steps`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `purchase_returns`
--
ALTER TABLE `purchase_returns`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `purchase_return_invoice_allocations`
--
ALTER TABLE `purchase_return_invoice_allocations`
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
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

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
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `stock_adjustments`
--
ALTER TABLE `stock_adjustments`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stock_adjustment_items`
--
ALTER TABLE `stock_adjustment_items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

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
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `supplier_payments`
--
ALTER TABLE `supplier_payments`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `supplier_payment_allocations`
--
ALTER TABLE `supplier_payment_allocations`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `units`
--
ALTER TABLE `units`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `accounting_account_mappings`
--
ALTER TABLE `accounting_account_mappings`
  ADD CONSTRAINT `fk_accounting_mapping_account_tenant` FOREIGN KEY (`account_id`,`organization_id`) REFERENCES `chart_of_accounts` (`id`, `organization_id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `categories`
--
ALTER TABLE `categories`
  ADD CONSTRAINT `fk_categories_parent` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `chart_of_accounts`
--
ALTER TABLE `chart_of_accounts`
  ADD CONSTRAINT `fk_coa_account_type` FOREIGN KEY (`account_type_id`) REFERENCES `account_types` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_coa_parent_tenant` FOREIGN KEY (`parent_id`,`organization_id`) REFERENCES `chart_of_accounts` (`id`, `organization_id`) ON DELETE RESTRICT ON UPDATE CASCADE;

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
-- Constraints for table `goods_receipt_item_lines`
--
ALTER TABLE `goods_receipt_item_lines`
  ADD CONSTRAINT `fk_grl_item` FOREIGN KEY (`goods_receipt_item_id`) REFERENCES `goods_receipt_items` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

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
-- Constraints for table `journal_entries`
--
ALTER TABLE `journal_entries`
  ADD CONSTRAINT `fk_journal_period_tenant` FOREIGN KEY (`period_id`,`organization_id`,`organization_unit_id`) REFERENCES `accounting_periods` (`id`, `organization_id`, `organization_unit_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_journal_reversal_tenant` FOREIGN KEY (`reversed_from_id`,`organization_id`,`organization_unit_id`) REFERENCES `journal_entries` (`id`, `organization_id`, `organization_unit_id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `journal_lines`
--
ALTER TABLE `journal_lines`
  ADD CONSTRAINT `fk_journal_line_account_tenant` FOREIGN KEY (`account_id`,`organization_id`) REFERENCES `chart_of_accounts` (`id`, `organization_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_journal_line_entry_tenant` FOREIGN KEY (`journal_entry_id`,`organization_id`,`organization_unit_id`) REFERENCES `journal_entries` (`id`, `organization_id`, `organization_unit_id`) ON DELETE RESTRICT ON UPDATE CASCADE;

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
-- Constraints for table `purchase_order_approval_events`
--
ALTER TABLE `purchase_order_approval_events`
  ADD CONSTRAINT `fk_po_approval_order` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `purchase_order_items`
--
ALTER TABLE `purchase_order_items`
  ADD CONSTRAINT `fk_poi_product_unit` FOREIGN KEY (`product_id`,`unit_id`) REFERENCES `product_units` (`product_id`, `unit_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `purchase_order_items_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `purchase_order_items_purchase_order_id_foreign` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `purchase_order_workflow_steps`
--
ALTER TABLE `purchase_order_workflow_steps`
  ADD CONSTRAINT `fk_po_workflow_step_order` FOREIGN KEY (`purchase_order_id`) REFERENCES `purchase_orders` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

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
