<?php

declare(strict_types=1);

namespace Modules\Master\Controllers\API\V1;

use App\Core\ApiController;
use Modules\Master\Models\DoctorModel;
use Throwable;

class DoctorApiController extends ApiController
{
    private DoctorModel $doctorModel;

    private const TEXT_FIELDS = [
        'name' => 100,
        'sip_number' => 100,
        'specialization' => 100,
        'phone' => 30,
        'address' => 500,
        'notes' => 1000,
    ];

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->doctorModel = new DoctorModel();
    }

    /**
     * GET /master/doctor-api
     */
    public function index()
    {
        try {
            $page = max(1, (int) ($this->request->getGet('page') ?? 1));
            $perPage = max(1, min(100, (int) ($this->request->getGet('per_page') ?? 10)));
            $search = trim((string) ($this->request->getGet('search') ?? ''));
            $activeOnly = $this->request->getGet('active_only');

            $model = clone $this->doctorModel;
            if ($search !== '') {
                $model->groupStart()
                    ->like('name', $search)
                    ->orLike('sip_number', $search)
                    ->orLike('specialization', $search)
                    ->orLike('phone', $search)
                    ->groupEnd();
            }
            if ($activeOnly !== null && $activeOnly !== '') {
                $model->where('is_active', filter_var($activeOnly, FILTER_VALIDATE_BOOLEAN) ? 1 : 0);
            }

            $total = $model->countAllResults(false);
            $items = $model
                ->orderBy('name', 'ASC')
                ->findAll($perPage, ($page - 1) * $perPage);

            return $this->apiOk([
                'items' => $items,
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => (int) ceil($total / $perPage),
                ],
            ], 'Data dokter berhasil diambil.');
        } catch (Throwable $e) {
            log_message('error', '[DoctorApiController::index] {message}', ['message' => $e->getMessage()]);
            return $this->apiFail('Gagal mengambil data dokter.', 500);
        }
    }

    /**
     * GET /master/doctor-api/show/{id}
     */
    public function show($id = null)
    {
        try {
            $doctor = $this->doctorModel->find((int) $id);
            if ((int) $id < 1 || !$doctor) {
                return $this->apiFail('Dokter tidak ditemukan.', 404);
            }

            return $this->apiOk($doctor, 'Detail dokter berhasil diambil.');
        } catch (Throwable $e) {
            log_message('error', '[DoctorApiController::show] {message}', ['message' => $e->getMessage()]);
            return $this->apiFail('Gagal mengambil detail dokter.', 500);
        }
    }

    /**
     * POST /master/doctor-api/create
     */
    public function create()
    {
        try {
            $data = $this->request->getJSON(true);
            if (!is_array($data)) {
                return $this->apiFail('Format request tidak valid.', 400);
            }

            $payload = $this->normalizePayload($data, true);
            if ($payload instanceof \CodeIgniter\HTTP\ResponseInterface) {
                return $payload;
            }

            $id = $this->doctorModel->insert($payload);
            if (!$id) {
                return $this->apiFail('Gagal menyimpan data dokter.', 422, $this->doctorModel->errors());
            }

            return $this->apiOk($this->doctorModel->find($id), 'Dokter berhasil ditambahkan.', 201);
        } catch (Throwable $e) {
            log_message('error', '[DoctorApiController::create] {message}', ['message' => $e->getMessage()]);
            return $this->handleException($e, 'create');
        }
    }

    /**
     * PUT /master/doctor-api/update/{id}
     */
    public function update($id = null)
    {
        try {
            $id = (int) $id;
            if ($id < 1 || !$this->doctorModel->find($id)) {
                return $this->apiFail('Dokter tidak ditemukan.', 404);
            }

            $data = $this->request->getJSON(true);
            if (!is_array($data) || $data === []) {
                return $this->apiFail('Data perubahan wajib diisi.', 400);
            }

            $payload = $this->normalizePayload($data, false);
            if ($payload instanceof \CodeIgniter\HTTP\ResponseInterface) {
                return $payload;
            }
            if ($payload === []) {
                return $this->apiFail('Tidak ada field dokter yang dapat diperbarui.', 400);
            }

            if (!$this->doctorModel->update($id, $payload)) {
                return $this->apiFail('Gagal memperbarui data dokter.', 422, $this->doctorModel->errors());
            }

            return $this->apiOk($this->doctorModel->find($id), 'Data dokter berhasil diperbarui.');
        } catch (Throwable $e) {
            log_message('error', '[DoctorApiController::update] {message}', ['message' => $e->getMessage()]);
            return $this->handleException($e, 'update');
        }
    }

    /**
     * DELETE /master/doctor-api/delete/{id}
     */
    public function delete($id = null)
    {
        try {
            $id = (int) $id;
            if ($id < 1 || !$this->doctorModel->find($id)) {
                return $this->apiFail('Dokter tidak ditemukan.', 404);
            }

            // Nonaktifkan agar histori resep/transaksi tetap dapat ditelusuri.
            if (!$this->doctorModel->update($id, ['is_active' => 0])) {
                return $this->apiFail('Gagal menonaktifkan dokter.', 422, $this->doctorModel->errors());
            }

            return $this->apiOk(['id' => $id, 'is_active' => 0], 'Dokter berhasil dinonaktifkan.');
        } catch (Throwable $e) {
            log_message('error', '[DoctorApiController::delete] {message}', ['message' => $e->getMessage()]);
            return $this->handleException($e, 'delete');
        }
    }

    /**
     * Only persist fields supported by DoctorModel. Unknown keys are ignored.
     */
    private function normalizePayload(array $data, bool $creating): array|\CodeIgniter\HTTP\ResponseInterface
    {
        $payload = [];
        foreach (self::TEXT_FIELDS as $field => $maxLength) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            if ($data[$field] !== null && !is_string($data[$field])) {
                return $this->apiFail("Field {$field} harus berupa teks.", 422);
            }
            $value = trim((string) ($data[$field] ?? ''));
            if (mb_strlen($value) > $maxLength) {
                return $this->apiFail("Field {$field} maksimal {$maxLength} karakter.", 422);
            }
            $payload[$field] = $value === '' ? null : $value;
        }

        if ($creating && trim((string) ($payload['name'] ?? '')) === '') {
            return $this->apiFail('Nama dokter wajib diisi.', 422);
        }
        if (array_key_exists('name', $payload) && trim((string) $payload['name']) === '') {
            return $this->apiFail('Nama dokter tidak boleh kosong.', 422);
        }

        if (array_key_exists('is_active', $data)) {
            $value = $data['is_active'];
            if (!in_array($value, [0, 1, '0', '1', true, false], true)) {
                return $this->apiFail('Status aktif dokter harus bernilai 0 atau 1.', 422);
            }
            $payload['is_active'] = (int) (bool) filter_var($value, FILTER_VALIDATE_BOOLEAN);
        } elseif ($creating) {
            $payload['is_active'] = 1;
        }

        return $payload;
    }
}
