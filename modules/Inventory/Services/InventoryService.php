<?php

declare(strict_types=1);

namespace Modules\Inventory\Services;

use Modules\Inventory\Services\Location\InventoryLocationService;
use Modules\Inventory\Services\Opname\StockOpnameService;
use Modules\Inventory\Services\Query\InventoryMovementQueryService;
use Modules\Inventory\Services\Query\InventoryQueryService;
use Modules\Inventory\Services\Receipt\GoodsReceiptPostingService;
use Modules\Inventory\Services\Transfer\InventoryTransferService;
use Modules\Inventory\Services\Adjustment\InventoryAdjustmentService;

class InventoryService
{
    private InventoryQueryService $query;
    private InventoryMovementQueryService $movements;
    private StockOpnameService $opname;
    private InventoryTransferService $transfer;
    private InventoryLocationService $locations;
    private GoodsReceiptPostingService $receipt;
    private InventoryPolicyService $inventoryPolicies;
    private InventoryAdjustmentService $adjustments;


    public function __construct()
    {
        $this->query = new InventoryQueryService();
        $this->movements = new InventoryMovementQueryService();
        $this->opname = new StockOpnameService();
        $this->transfer = new InventoryTransferService();
        $this->locations = new InventoryLocationService();
        $this->receipt = new GoodsReceiptPostingService();
        $this->adjustments = new InventoryAdjustmentService();

    }

    // ---- Query ----
    public function getStockOverview(array $filters = []): array
    {
        return $this->query->getStockOverview($filters);
    }

    public function getStockValuation(array $filters = []): array
    {
        return $this->query->getStockValuation($filters);
    }

    public function getProductPolicy(int $productId): array
    {
        return $this->query->getProductPolicy($productId);
    }

    public function getBatches(array $filters = []): array
    {
        return $this->query->getBatches($filters);
    }

    public function getBatchDetail(int $batchId): array
    {
        return $this->query->getBatchDetail($batchId);
    }

    public function getFefoAllocation(int $productId, float $quantity, ?int $locationId = null): array
    {
        return $this->query->getFefoAllocation($productId, $quantity, $locationId);
    }

    // ---- Movements ----
    public function getMovements(array $filters = []): array
    {
        return $this->movements->getMovements($filters);
    }

    // ---- Locations ----
    public function getInventoryLocations(array $filters = []): array
    {
        return $this->locations->getInventoryLocations($filters);
    }

    public function createInventoryLocation(array $data, int $userId): int
    {
        return $this->locations->createInventoryLocation($data, $userId);
    }

    // ---- Transfers ----
    public function getInventoryTransfers(array $filters = []): array
    {
        return $this->transfer->getInventoryTransfers($filters);
    }

    public function createInventoryTransfer(array $data, int $userId): int
    {
        return $this->transfer->createInventoryTransfer($data, $userId);
    }

    public function postInventoryTransfer(int $transferId, int $userId): array
    {
        return $this->transfer->postInventoryTransfer($transferId, $userId);
    }

    // ---- Stock Opname ----
    public function getOpnames(array $filters = []): array
    {
        return $this->opname->getOpnames($filters);
    }

    public function getOpnameDetail(int $id): array
    {
        return $this->opname->getOpnameDetail($id);
    }

    public function createStockOpname(array $data, int $userId): int
    {
        return $this->opname->createStockOpname($data, $userId);
    }

    public function saveStockOpnameCounts(int $opnameId, array $data, int $userId): array
    {
        return $this->opname->saveStockOpnameCounts($opnameId, $data, $userId);
    }

    public function postStockOpname(int $opnameId, int $userId): array
    {
        return $this->opname->postStockOpname($opnameId, $userId);
    }

    // ---- Generic Stock Adjustment ----
    public function getAdjustments(array $filters = []): array
    {
        return $this->adjustments->getAdjustments($filters);
    }

    public function getAdjustmentDetail(int $id): array
    {
        return $this->adjustments->getAdjustmentDetail($id);
    }

    public function createAdjustment(array $data, int $userId): int
    {
        return $this->adjustments->createAdjustment($data, $userId);
    }

    public function cancelAdjustment(int $id, int $userId): array
    {
        return $this->adjustments->cancelAdjustment($id, $userId);
    }

    public function postAdjustment(int $id, int $userId): array
    {
        return $this->adjustments->postAdjustment($id, $userId);
    }

    // ---- Goods Receipt ----
    public function postGoodsReceipt(int $receiptId, array $batchBreakdown, int $userId, array $serialBreakdown = []): array
    {
        return $this->receipt->postGoodsReceipt($receiptId, $batchBreakdown, $userId, $serialBreakdown);
    }
}
