<?php

declare(strict_types=1);

namespace Modules\Sales\Services;

use Config\Database;
use Modules\Core\Config\DatabaseConnect;
use Modules\Core\Services\OrganizationContextService;
use RuntimeException;

final class SalesInvoiceService
{
    private $db;

    public function __construct()
    {
        $config = config(DatabaseConnect::class);
        $this->db = Database::connect($config->con);
    }

    private function tenant(): array
    {
        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        if ($userId < 1) throw new RuntimeException('Autentikasi diperlukan.');
        $ctx = (new OrganizationContextService())->getCurrentContext($userId);
        $org = (int) ($ctx['organization']['id'] ?? 0);
        $unit = (int) ($ctx['unit']['id'] ?? 0);
        if ($org < 1 || $unit < 1) throw new RuntimeException('Organisasi dan unit aktif wajib dipilih.');
        return ['organization_id' => $org, 'organization_unit_id' => $unit];
    }

    public function list(array $filters = []): array
    {
        $t = $this->tenant();
        $builder = $this->db->table('sales_invoices si')
            ->select('si.*, so.order_number, c.name AS customer_name')
            ->join('sales_orders so', 'so.id=si.sales_order_id AND so.organization_id=si.organization_id AND so.organization_unit_id=si.organization_unit_id')
            ->join('customers c', 'c.id=si.customer_id AND (c.organization_id IS NULL OR c.organization_id=si.organization_id)', 'left')
            ->where('si.organization_id', $t['organization_id'])
            ->where('si.organization_unit_id', $t['organization_unit_id']);
        if (!empty($filters['status'])) $builder->where('si.status', $filters['status']);
        if (!empty($filters['search'])) $builder->groupStart()->like('si.invoice_number', $filters['search'])->orLike('so.order_number', $filters['search'])->orLike('c.name', $filters['search'])->groupEnd();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));
        $total = (clone $builder)->countAllResults();
        $items = $builder->orderBy('si.id', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        $summary = $this->db->query(
            "SELECT COALESCE(SUM(total_amount), 0) AS invoiced_total,
                    COALESCE(SUM(paid_amount), 0) AS paid_total,
                    COALESCE(SUM(total_amount - paid_amount), 0) AS outstanding_total,
                    COALESCE(SUM(CASE WHEN status IN ('unpaid', 'partial') THEN 1 ELSE 0 END), 0) AS open_count
               FROM sales_invoices
              WHERE organization_id=? AND organization_unit_id=?",
            [$t['organization_id'], $t['organization_unit_id']]
        )->getRowArray();
        return [
            'items' => $items,
            'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => (int) ceil($total / $perPage)],
            'summary' => $summary ?? ['invoiced_total' => '0.00', 'paid_total' => '0.00', 'outstanding_total' => '0.00', 'open_count' => 0],
        ];
    }

    public function detail(int $id): ?array
    {
        $t = $this->tenant();
        $invoice = $this->db->table('sales_invoices si')
            ->select('si.*, c.name AS customer_name, so.order_number')
            ->join('customers c', 'c.id=si.customer_id AND (c.organization_id IS NULL OR c.organization_id=si.organization_id)', 'left')
            ->join('sales_orders so', 'so.id=si.sales_order_id AND so.organization_id=si.organization_id AND so.organization_unit_id=si.organization_unit_id', 'left')
            ->where('si.id', $id)->where('si.organization_id', $t['organization_id'])
            ->where('si.organization_unit_id', $t['organization_unit_id'])->get()->getRowArray();
        if (!$invoice) return null;
        $invoice['items'] = $this->db->table('sales_invoice_items sii')
            ->select('sii.*, p.name AS product_name, p.sku AS sku')
            ->join('products p', 'p.id=sii.product_id', 'left')
            ->where('sii.sales_invoice_id', $id)->where('sii.organization_id', $t['organization_id'])
            ->where('sii.organization_unit_id', $t['organization_unit_id'])->get()->getResultArray();
        $invoice['payments'] = $this->db->table('customer_payment_allocations cpa')
            ->select('cpa.*, cp.payment_number, cp.payment_date, cp.payment_method')
            ->join('customer_payments cp', 'cp.id=cpa.customer_payment_id AND cp.organization_id=cpa.organization_id AND cp.organization_unit_id=cpa.organization_unit_id')
            ->where('cpa.sales_invoice_id', $id)->where('cpa.organization_id', $t['organization_id'])
            ->where('cpa.organization_unit_id', $t['organization_unit_id'])->orderBy('cpa.id', 'ASC')->get()->getResultArray();
        return $invoice;
    }
}
