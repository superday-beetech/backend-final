-- ACN ERP
-- Migration: FixCustomerPaymentAllocationTargetValidation
-- Compatible with: MySQL 5.7+ (InnoDB; SIGNAL in triggers)
-- Purpose:
--   Enforce exactly one allocation target and a strictly positive amount.
--   The active schema is selected by the deployment operator/connection.
--   Do not add a hard-coded database name or USE statement here.
--
-- Apply this script to the same schema that contains
-- customer_payment_allocations, after the matching CodeIgniter migration
-- has been reviewed (or as the manual equivalent when migrations are run
-- outside the application).
--
-- Safe to re-run: existing triggers are dropped and recreated.

DROP TRIGGER IF EXISTS trg_cpa_validate_before_insert;
DROP TRIGGER IF EXISTS trg_cpa_validate_before_update;

DELIMITER $$

CREATE TRIGGER trg_cpa_validate_before_insert
BEFORE INSERT ON customer_payment_allocations
FOR EACH ROW
BEGIN
    IF (
        (NEW.sale_id IS NOT NULL)
        + (NEW.distribution_order_id IS NOT NULL)
        + (NEW.sales_invoice_id IS NOT NULL)
    ) <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Allocation must reference exactly one target';
    END IF;

    IF NEW.allocated_amount <= 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Allocated amount must be greater than zero';
    END IF;
END$$

CREATE TRIGGER trg_cpa_validate_before_update
BEFORE UPDATE ON customer_payment_allocations
FOR EACH ROW
BEGIN
    IF (
        (NEW.sale_id IS NOT NULL)
        + (NEW.distribution_order_id IS NOT NULL)
        + (NEW.sales_invoice_id IS NOT NULL)
    ) <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Allocation must reference exactly one target';
    END IF;

    IF NEW.allocated_amount <= 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Allocated amount must be greater than zero';
    END IF;
END$$

DELIMITER ;

-- Verification: both triggers should be listed for the active schema.
SHOW TRIGGERS
WHERE `Trigger` IN (
    'trg_cpa_validate_before_insert',
    'trg_cpa_validate_before_update'
);

-- Rollback:
-- Intentionally no rollback statements. The prior trigger definition rejects
-- valid sales_invoice_id allocations. Dropping these triggers would remove
-- the invariant entirely; the matching PHP migration down() therefore also
-- intentionally retains the corrected triggers.
