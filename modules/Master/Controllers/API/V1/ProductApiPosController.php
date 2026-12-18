<?php

declare(strict_types=1);

namespace Modules\Master\Controllers\API\V1;

use App\Core\ApiController;
use Config\Database;
use DateTimeImmutable;
use Modules\Core\Services\OrganizationContextService;
use Modules\Master\Repositories\ProductUnitRepository;
use Modules\Master\Services\ProductPriceResolver;
use RuntimeException;
use Throwable;

class ProductApiPosController extends ApiController
{
    private $db;
    private ProductUnitRepository $productUnits;
    private ProductPriceResolver $priceResolver;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);

        $this->db = Database::connect('apps');
        $this->productUnits = new ProductUnitRepository();
        $this->priceResolver = new ProductPriceResolver();
    }

    private function currentTenant(): array
    {
        $userId = (int) (service('authResolver')->getAuthenticatedUser()?->id ?? 0);
        if ($userId < 1) {
            throw new RuntimeException('User tidak terautentikasi.');
        }
        $context = (new OrganizationContextService())->getCurrentContext($userId);
        $organizationId = (int) ($context['organization']['id'] ?? 0);
        $unitId = (int) ($context['unit']['id'] ?? 0);
        if ($organizationId < 1 || $unitId < 1) {
            throw new RuntimeException('Konteks organisasi dan unit aktif wajib dipilih.');
        }
        return [
            'organization_id' => $organizationId,
            'organization_unit_id' => $unitId,
        ];
    }

    public function index()
    {
        try {
            $page = max(
                1,
                (int) ($this->request->getGet('page') ?? 1)
            );

            $perPage = (int) ($this->request->getGet('per_page') ?? 20);
            $perPage = max(1, min($perPage, 100));

            $search = trim(
                (string) ($this->request->getGet('search') ?? '')
            );

            $tenant = $this->currentTenant();
            $organizationId = (int) $tenant['organization_id'];
            $unitId = (int) $tenant['organization_unit_id'];

            $requestedLocationId = $this->request->getGet('location_id');
            $locationQuery = $this->db->table('inventory_locations')
                ->select('id')
                ->where('organization_id', $organizationId)
                ->where('organization_unit_id', $unitId)
                ->where('is_active', 1);

            if ($requestedLocationId !== null && $requestedLocationId !== '') {
                $parsedLocationId = filter_var($requestedLocationId, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                if ($parsedLocationId === false) {
                    return $this->apiFail('Lokasi stok tidak valid.', 422);
                }
                $locationQuery->where('id', (int) $parsedLocationId);
            } else {
                $locationQuery->where('is_default', 1);
            }

            $locationRows = $locationQuery->get()->getResultArray();
            if (count($locationRows) !== 1) {
                return $this->apiFail(
                    'Lokasi stok aktif tidak ditemukan atau default unit tidak valid.',
                    422
                );
            }
            $locationId = (int) $locationRows[0]['id'];

            $saleDate = date('Y-m-d');

            // Validasi tanggal transaksi.
            $parsedDate = DateTimeImmutable::createFromFormat(
                '!Y-m-d',
                $saleDate
            );

            if (
                $parsedDate === false
                || $parsedDate->format('Y-m-d') !== $saleDate
            ) {
                return $this->apiFail(
                    'Tanggal transaksi tidak valid.',
                    400
                );
            }

            if (mb_strlen($search) > 100) {
                return $this->apiFail(
                    'Kata pencarian terlalu panjang.',
                    400
                );
            }

            /*
             * Subquery stok layak jual.
             *
             * Mengikuti aturan allocateStock():
             * - Batch aktif.
             * - Stok tersisa lebih dari nol.
             * - Belum kedaluwarsa pada tanggal transaksi.
             */
            $stockSubquery = '
                (
                    SELECT
                        ib.product_id,
                        SUM(ib.quantity_available) AS stock_available
                    FROM inventory_balances ib
                    LEFT JOIN product_batches pb
                        ON pb.id = ib.batch_id
                       AND pb.organization_id = ib.organization_id
                       AND pb.organization_unit_id = ib.organization_unit_id
                    WHERE ib.organization_id = ' . $organizationId . '
                      AND ib.organization_unit_id = ' . $unitId . '
                      AND ib.location_id = ' . $locationId . '
                      AND ib.quantity_available > 0
                      AND (
                          ib.batch_id IS NULL
                          OR (
                              pb.id IS NOT NULL
                              AND pb.status = ' . $this->db->escape('available') . '
                              AND (
                                  pb.expired_at IS NULL
                                  OR pb.expired_at >= ' . $this->db->escape($saleDate) . '
                              )
                          )
                      )
                    GROUP BY ib.product_id
                ) stock
            ';

            /*
             * Builder yang sama digunakan untuk menghitung
             * total data dan mengambil hasil pencarian.
             */
            $buildQuery = function () use (
                $stockSubquery,
                $search
            ) {
                $builder = $this->db->table('products');

                $builder->join(
                    $stockSubquery,
                    'stock.product_id = products.id',
                    'left',
                    false
                );

                $builder->join(
                    'categories',
                    'categories.id = products.category_id',
                    'left'
                );

                $builder->join(
                    'units',
                    'units.id = products.unit_id',
                    'left'
                );



                $builder->where('products.is_active', 1);

                if ($search !== '') {
                    $builder->groupStart()
                        ->like('products.name', $search)
                        ->orLike('products.sku', $search)
                        ->orLike('products.barcode', $search)
                        ->groupEnd();
                }

                return $builder;
            };

            // Hitung total produk yang memenuhi ketentuan POS.
            $total = $buildQuery()->countAllResults();
            // print_r($total);
            // exit;
            // Ambil data produk.
            $builder = $buildQuery();

            $builder->select([
                'products.id',
                'products.sku',
                'products.barcode',
                'products.name',
                'products.category_id',
                'products.unit_id',
                'products.is_active',
                'products.selling_price',
                'categories.name AS category_name',
                'units.name AS unit_name',
                'units.abbreviation AS unit_abbreviation',
                'COALESCE(stock.stock_available, 0) AS stock_available',
            ]);

            $items = $builder
                ->orderBy('products.name', 'ASC')
                ->limit($perPage, ($page - 1) * $perPage)
                ->get()
                ->getResultArray();

            // Sertakan seluruh satuan penjualan aktif beserta harga efektif.
            $priceAt = date('Y-m-d H:i:s');

            foreach ($items as &$item) {
                $productId = (int) $item['id'];
                $baseUnitId = (int) $item['unit_id'];
                $unitRows = $this->productUnits->getByProductId($productId);
                $saleUnits = [];

                foreach ($unitRows as $unitRow) {
                    if (
                        (int) ($unitRow['is_active'] ?? 0) !== 1
                        || (int) ($unitRow['is_sale_unit'] ?? 0) !== 1
                    ) {
                        continue;
                    }

                    $unitId = (int) $unitRow['unit_id'];
                    $effectivePrice = $this->priceResolver->resolve(
                        $productId,
                        $unitId,
                        '1.000',
                        null,
                        $priceAt
                    );

                    $saleUnits[] = [
                        'unit_id' => $unitId,
                        'unit_name' => (string) ($unitRow['unit_name'] ?? ''),
                        'abbreviation' => (string) ($unitRow['unit_abbreviation'] ?? ''),
                        'conversion_factor' => (float) ($unitRow['conversion_factor'] ?? 1),
                        'selling_price' => $effectivePrice !== null
                            ? (float) $effectivePrice['price']
                            : null,
                        'barcode' => $unitRow['barcode'] ?? null,
                    ];
                }

                // Kompatibilitas produk lama tanpa relasi product_units.
                if ($saleUnits === []) {
                    $saleUnits[] = [
                        'unit_id' => $baseUnitId,
                        'unit_name' => (string) ($item['unit_name'] ?? ''),
                        'abbreviation' => (string) ($item['unit_abbreviation'] ?? ''),
                        'conversion_factor' => 1,
                        'selling_price' => (float) ($item['selling_price'] ?? 0),
                        'barcode' => $item['barcode'] ?? null,
                    ];
                }

                foreach ($saleUnits as $saleUnit) {
                    if (
                        (int) $saleUnit['unit_id'] === $baseUnitId
                        && $saleUnit['selling_price'] !== null
                    ) {
                        $item['selling_price'] = $saleUnit['selling_price'];
                        break;
                    }
                }

                $item['units'] = $saleUnits;
            }
            unset($item);

            return $this->apiOk([
                'items' => $items,
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => (int) ceil($total / $perPage),
                ],
                'sale_date' => $saleDate,
                'location_id' => $locationId,
            ], 'Produk POS berhasil diambil.');
        } catch (Throwable $e) {
            log_message(
                'error',
                '[ProductApiPosController::index] ' . $e->getMessage()
            );

            return $this->apiFail(
                'Gagal mengambil produk POS.',
                500
            );
        }
    }

    // FileController::productImage()
    public function productImage($filename = null)
    {
        $filename = basename((string) $filename);
        $path = WRITEPATH . 'uploads/products/' . $filename;

        if (!$filename || !is_file($path)) {
            return $this->response->setStatusCode(404);
        }

        return $this->response
            ->setHeader('Content-Type', mime_content_type($path))
            ->setHeader('Cache-Control', 'public, max-age=86400')
            ->setBody(file_get_contents($path));
    }
}
