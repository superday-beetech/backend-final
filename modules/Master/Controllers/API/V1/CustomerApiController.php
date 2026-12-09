<?php

declare(strict_types=1);

namespace Modules\Master\Controllers\API\V1;

use App\Core\ApiController;
use Modules\Core\Services\OrganizationContextService;
use Modules\Master\Models\CustomerModel;
use Modules\Master\Services\MasterCodeGeneratorService;
use RuntimeException;
use Throwable;

class CustomerApiController extends ApiController
{
    private CustomerModel $customerModel;
    private MasterCodeGeneratorService $codeGenerator;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);

        $this->customerModel = new CustomerModel();
        $this->codeGenerator = new MasterCodeGeneratorService();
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
        $organizationCode = (string) ($context['organization']['code'] ?? '');
        if ($organizationId < 1 || $unitId < 1 || $organizationCode === '') {
            throw new RuntimeException('Konteks organisasi dan unit aktif wajib dipilih.');
        }
        return ['organization_id' => $organizationId, 'organization_unit_id' => $unitId, 'organization_code' => $organizationCode];
    }

    private function resolveCustomerType($value, int $organizationId, bool $allowInactive = false): ?array
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $builder = db_connect('apps')->table('customer_types')
            ->groupStart()
                ->where('organization_id', null)
                ->orWhere('organization_id', $organizationId)
            ->groupEnd();

        if (is_numeric($value)) {
            $builder->where('id', (int) $value);
        } else {
            $builder->where('name', trim((string) $value));
        }

        if (!$allowInactive) {
            $builder->where('is_active', 1);
        }

        $type = $builder->get()->getRowArray();
        if (!$type) {
            throw new RuntimeException('Jenis customer tidak ditemukan atau sudah dinonaktifkan.');
        }

        return $type;
    }

    /**
     * GET /customer-api
     */
    public function index()
    {
        try {
            $tenant = $this->currentTenant();
            $page = max(1, (int) ($this->request->getGet('page') ?? 1));

            $perPage = (int) ($this->request->getGet('per_page') ?? 10);
            $perPage = max(1, min($perPage, 100));

            $search = trim((string) ($this->request->getGet('search') ?? ''));

            $customerTypeId = trim((string) ($this->request->getGet('customer_type_id') ?? ''));
            $customerType = trim((string) ($this->request->getGet('customer_type') ?? ''));

            $isActive = $this->request->getGet('is_active');
            $organizationId = (int) $tenant['organization_id'];

            if (
                $isActive !== null &&
                $isActive !== '' &&
                !in_array((string) $isActive, ['0', '1'], true)
            ) {
                return $this->apiFail(
                    'Status customer tidak valid.',
                    400
                );
            }

            $applyFilters = static function ($builder) use (
                $search,
                $customerTypeId,
                $customerType,
                $isActive,
                $organizationId
            ): void {
                $builder->groupStart()
                    ->where('customers.organization_id', null)
                    ->orWhere('customers.organization_id', $organizationId)
                    ->groupEnd();

                if ($search !== '') {
                    $builder->groupStart()
                        ->like('customers.code', $search)
                        ->orLike('customers.name', $search)
                        ->orLike('customers.phone', $search)
                        ->orLike('customers.member_number', $search)
                        ->orLike('customers.barcode', $search)
                        ->orLike('customers.email', $search)
                        ->groupEnd();
                }

                if ($customerTypeId !== '') {
                    $builder->where('customers.customer_type_id', (int) $customerTypeId);
                } elseif ($customerType !== '') {
                    $builder->where('customers.customer_type', $customerType);
                }

                if ($isActive !== null && $isActive !== '') {
                    $builder->where(
                        'customers.is_active',
                        (int) $isActive
                    );
                }
            };

            // Hitung total data.
            $countBuilder = $this->customerModel->builder();

            $applyFilters($countBuilder);

            $total = $countBuilder->countAllResults();

            // Ambil data customer.
            $builder = $this->customerModel->builder();

            $applyFilters($builder);

            $items = $builder
                ->select('customers.*')
                ->orderBy('customers.name', 'ASC')
                ->get($perPage, ($page - 1) * $perPage)
                ->getResultArray();

            return $this->apiOk([
                'items' => $items,
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => (int) ceil($total / $perPage),
                ],
            ], 'Data customer berhasil diambil.');
        } catch (Throwable $e) {
            log_message(
                'error',
                '[CustomerApiController::index] ' . $e->getMessage()
            );

            return $this->apiFail(
                'Gagal mengambil data customer.',
                500
            );
        }
    }

    /**
     * GET /customer-api/show/{id}
     */
    public function show($id = null)
    {
        $customerId = $this->validId($id);

        if (!$customerId) {
            return $this->apiFail('ID customer tidak valid.', 400);
        }
        try {

            if ($customerId <= 0) {
                return $this->apiFail(
                    'ID customer tidak valid.',
                    400
                );
            }

            $tenant = $this->currentTenant();
            $customer = $this->customerModel
                ->groupStart()
                    ->where('organization_id', null)
                    ->orWhere('organization_id', $tenant['organization_id'])
                ->groupEnd()
                ->find($customerId);

            if (!$customer) {
                return $this->apiFail(
                    'Customer tidak ditemukan.',
                    404
                );
            }

            return $this->apiOk(
                $customer,
                'Detail customer berhasil diambil.'
            );
        } catch (Throwable $e) {
            log_message(
                'error',
                '[CustomerApiController::show] ' . $e->getMessage()
            );

            return $this->apiFail(
                'Gagal mengambil detail customer.',
                500
            );
        }
    }

    /**
     * POST /customer-api/create
     */
    public function create()
    {
        try {
            $data = $this->getRequestData();

            if (empty($data)) {
                return $this->apiFail('Tidak ada data yang diperbarui.', 400);
            }

            $tenant = $this->currentTenant();
            $autoCode = filter_var($data['code_auto'] ?? false, FILTER_VALIDATE_BOOLEAN)
                || trim((string) ($data['code'] ?? '')) === '';
            $code = $autoCode ? '' : strtoupper(trim((string) ($data['code'] ?? '')));
            $name = trim((string) ($data['name'] ?? ''));

            $customerType = $this->resolveCustomerType(
                $data['customer_type_id'] ?? ($data['customer_type'] ?? null),
                (int) $tenant['organization_id']
            );

            if ($customerType === null) {
                return $this->apiFail('Jenis customer wajib dipilih.', 422);
            }

            $phone = trim((string) ($data['phone'] ?? ''));
            $email = trim((string) ($data['email'] ?? ''));
            $address = trim((string) ($data['address'] ?? ''));

            if ((!$autoCode && $code === '') || (!$autoCode && strlen($code) > 50)) {
                return $this->apiFail(
                    'Kode customer wajib diisi dan maksimal 50 karakter.',
                    422
                );
            }

            if ($name === '' || mb_strlen($name) > 150) {
                return $this->apiFail(
                    'Nama customer wajib diisi dan maksimal 150 karakter.',
                    422
                );
            }


            if (strlen($phone) > 30) {
                return $this->apiFail(
                    'Nomor telepon maksimal 30 karakter.',
                    422
                );
            }

            if (
                strlen($email) > 150 ||
                ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))
            ) {
                return $this->apiFail(
                    'Format email tidak valid.',
                    422
                );
            }

            $isActive = $data['is_active'] ?? 1;

            if (!in_array((string) $isActive, ['0', '1'], true)) {
                return $this->apiFail(
                    'Status customer tidak valid.',
                    422
                );
            }

            if ($autoCode) {
                $code = $this->codeGenerator->nextCode('customer', (int) $tenant['organization_id'], (string) $tenant['organization_code']);
            }

            if (!$this->codeGenerator->isAvailable('customer', $code)) {
                return $this->apiFail(
                    'Kode customer sudah digunakan.',
                    409
                );
            }

            $insertData = [
                'organization_id' => $tenant['organization_id'],
                'code'          => $code,
                'name'          => $name,
                'customer_type_id' => $customerType['id'] ?? null,
                'customer_type' => $customerType['name'] ?? null,
                'phone'         => $phone !== '' ? $phone : null,
                'email'         => $email !== '' ? $email : null,
                'address'       => $address !== '' ? $address : null,
                'is_active'     => (int) $isActive,
                'created_by'    => auth()->id(),
            ];

            if (!$this->customerModel->insert($insertData)) {
                return $this->apiFail(
                    $this->customerModel->errors()
                        ?: 'Gagal menyimpan customer.',
                    422
                );
            }

            $id = (int) $this->customerModel->getInsertID();

            return $this->apiOk(
                $this->customerModel
                    ->where('organization_id', $tenant['organization_id'])
                    ->find($id),
                'Customer berhasil ditambahkan.',
                201
            );
        } catch (Throwable $e) {
            log_message(
                'error',
                '[CustomerApiController::create] ' . $e->getMessage()
            );

            $invalidType = str_contains($e->getMessage(), 'Jenis customer');
            return $this->apiFail(
                $invalidType ? $e->getMessage() : 'Gagal menambahkan customer.',
                $invalidType ? 422 : 500
            );
        }
    }

    /**
     * PUT /customer-api/update/{id}
     */
    public function update($id = null)
    {
        $customerId = $this->validId($id);

        if (!$customerId) {
            return $this->apiFail('ID customer tidak valid.', 400);
        }

        try {

            if ($customerId <= 0) {
                return $this->apiFail(
                    'ID customer tidak valid.',
                    400
                );
            }

            $tenant = $this->currentTenant();
            $customer = $this->customerModel
                ->where('organization_id', $tenant['organization_id'])
                ->find($customerId);

            if (!$customer) {
                return $this->apiFail(
                    'Customer tidak ditemukan.',
                    404
                );
            }

            $data = $this->getRequestData();

            if (empty($data)) {
                return $this->apiFail(
                    'Tidak ada data yang diperbarui.',
                    400
                );
            }

            $allowedFields = [
                'code',
                'name',
                'customer_type',
                'customer_type_id',
                'phone',
                'email',
                'address',
                'is_active',
            ];

            $updateData = array_intersect_key(
                $data,
                array_flip($allowedFields)
            );

            if (empty($updateData)) {
                return $this->apiFail(
                    'Tidak ada field yang valid.',
                    400
                );
            }

            if (array_key_exists('code', $updateData)) {
                $code = strtoupper(trim((string) $updateData['code']));

                if ($code === '' || strlen($code) > 50) {
                    return $this->apiFail(
                        'Kode customer wajib diisi dan maksimal 50 karakter.',
                        422
                    );
                }

                if (!$this->codeGenerator->isAvailable('customer', $code, null, $customerId)) {
                    return $this->apiFail(
                        'Kode customer sudah digunakan.',
                        409
                    );
                }

                $updateData['code'] = $code;
            }

            if (array_key_exists('name', $updateData)) {
                $name = trim((string) $updateData['name']);

                if ($name === '' || mb_strlen($name) > 150) {
                    return $this->apiFail(
                        'Nama customer wajib diisi dan maksimal 150 karakter.',
                        422
                    );
                }

                $updateData['name'] = $name;
            }

            if (array_key_exists('customer_type_id', $updateData) || array_key_exists('customer_type', $updateData)) {
                $typeValue = $updateData['customer_type_id'] ?? $updateData['customer_type'];
                $type = $this->resolveCustomerType(
                    $typeValue,
                    (int) $tenant['organization_id']
                );
                $updateData['customer_type_id'] = $type['id'] ?? null;
                $updateData['customer_type'] = $type['name'] ?? null;
            }

            if (array_key_exists('phone', $updateData)) {
                $phone = trim((string) ($updateData['phone'] ?? ''));

                if (strlen($phone) > 30) {
                    return $this->apiFail(
                        'Nomor telepon maksimal 30 karakter.',
                        422
                    );
                }

                $updateData['phone'] = $phone !== '' ? $phone : null;
            }

            if (array_key_exists('email', $updateData)) {
                $email = trim((string) ($updateData['email'] ?? ''));

                if (
                    strlen($email) > 150 ||
                    ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))
                ) {
                    return $this->apiFail(
                        'Format email tidak valid.',
                        422
                    );
                }

                $updateData['email'] = $email !== '' ? $email : null;
            }

            if (array_key_exists('address', $updateData)) {
                $address = trim((string) ($updateData['address'] ?? ''));

                $updateData['address'] = $address !== '' ? $address : null;
            }

            if (array_key_exists('is_active', $updateData)) {
                if (!in_array((string) $updateData['is_active'], ['0', '1'], true)) {
                    return $this->apiFail(
                        'Status customer tidak valid.',
                        422
                    );
                }

                $updateData['is_active'] = (int) $updateData['is_active'];
            }

            $updateData['updated_by'] = auth()->id();

            if (!$this->customerModel->update($id, $updateData)) {
                return $this->apiFail(
                    $this->customerModel->errors()
                        ?: 'Gagal memperbarui customer.',
                    422
                );
            }

            return $this->apiOk(
                $this->customerModel
                    ->where('organization_id', $tenant['organization_id'])
                    ->find($id),
                'Customer berhasil diperbarui.'
            );
        } catch (Throwable $e) {
            log_message(
                'error',
                '[CustomerApiController::update] ' . $e->getMessage()
            );

            $invalidType = str_contains($e->getMessage(), 'Jenis customer');
            return $this->apiFail(
                $invalidType ? $e->getMessage() : 'Gagal memperbarui customer.',
                $invalidType ? 422 : 500
            );
        }
    }

    /**
     * DELETE /customer-api/delete/{id}
     */
    public function delete($id = null)
    {
        try {
            $id = (int) $id;

            if ($id <= 0) {
                return $this->apiFail(
                    'ID customer tidak valid.',
                    400
                );
            }

            $tenant = $this->currentTenant();
            $customer = $this->customerModel
                ->where('organization_id', $tenant['organization_id'])
                ->find($id);

            if (!$customer) {
                return $this->apiFail(
                    'Customer tidak ditemukan.',
                    404
                );
            }

            if (!$this->customerModel->delete($id)) {
                return $this->apiFail(
                    'Gagal menghapus customer.',
                    500
                );
            }

            return $this->apiOk(
                null,
                'Customer berhasil dihapus.'
            );
        } catch (Throwable $e) {
            log_message(
                'error',
                '[CustomerApiController::delete] ' . $e->getMessage()
            );

            return $this->apiFail(
                'Gagal menghapus customer.',
                500
            );
        }
    }

}
