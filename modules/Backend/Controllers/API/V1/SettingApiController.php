<?php

declare(strict_types=1);

namespace Modules\Backend\Controllers\API\V1;

use App\Core\ApiController;
use InvalidArgumentException;
use Modules\Core\Services\ConfigurationRegistry;
use JsonException;
use RuntimeException;
use Throwable;

class SettingApiController extends ApiController
{
    private function settingsConfig(): object
    {
        return config('Settings');
    }

    private function settingsTable(): string
    {
        $table = $this->settingsConfig()->database['table'] ?? 'settings';

        if (
            ! is_string($table)
            || preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1
        ) {
            throw new RuntimeException('Nama tabel Settings tidak valid.');
        }

        return $table;
    }

    private function db()
    {
        return db_connect('default');
    }

    private function displayGroup(string $class): string
    {
        return str_starts_with($class, 'Config\\')
            ? substr($class, strlen('Config\\'))
            : $class;
    }

    private function databaseClass(string $group): string
    {
        $group = trim($group);

        if (
            $group === ''
            || preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]*$/', $group) !== 1
        ) {
            throw new InvalidArgumentException('Nama class tidak valid.');
        }

        $config = config($group);

        return is_object($config) ? $config::class : $group;
    }

    private function validProperty(string $property): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $property) === 1;
    }

    private function normalizeType(?string $type): string
    {
        return ConfigurationRegistry::normalizeType($type);
    }

    /**
     * Convert request input through the shared configuration type registry.
     */
    private function parseValue(mixed $value, string $type): mixed
    {
        return ConfigurationRegistry::parseValue($value, $type);
    }


    /**
     * Convert persisted field metadata to the stable frontend contract.
     *
     * @return array<string, mixed>|null
     */
    private function fieldMetadata(array $row): ?array
    {
        $input = $row['field_input'] ?? null;
        $label = $row['field_label'] ?? null;
        $options = null;
        $rawOptions = $row['field_options'] ?? null;

        if (is_string($rawOptions) && trim($rawOptions) !== '') {
            try {
                $decoded = json_decode($rawOptions, true, 512, JSON_THROW_ON_ERROR);
                $options = is_array($decoded) ? $decoded : null;
            } catch (JsonException) {
                log_message(
                    'warning',
                    '[Backend Settings] Invalid field_options JSON for {class}.{key}.',
                    ['class' => $row['class'] ?? '', 'key' => $row['key'] ?? '']
                );
            }
        }

        $hasMetadata = $input !== null
            || $label !== null
            || $options !== null
            || ($row['field_rows'] ?? null) !== null
            || ($row['field_placeholder'] ?? null) !== null
            || (int) ($row['field_multiple'] ?? 0) === 1
            || ($row['field_description'] ?? null) !== null;

        if (!$hasMetadata) {
            return null;
        }

        $metadata = [];

        if (
            is_string($input)
            && in_array($input, ConfigurationRegistry::supportedFieldInputTypes(), true)
        ) {
            $metadata['input'] = $input;
        }

        if (is_string($label) && trim($label) !== '') {
            $metadata['label'] = $label;
        }

        if ($options !== null) {
            $metadata['options'] = $options;
        }

        if (($row['field_rows'] ?? null) !== null) {
            $metadata['rows'] = (int) $row['field_rows'];
        }

        if (is_string($row['field_placeholder'] ?? null)) {
            $metadata['placeholder'] = $row['field_placeholder'];
        }

        if (is_string($row['field_description'] ?? null)) {
            $metadata['description'] = $row['field_description'];
        }

        if (array_key_exists('field_multiple', $row)) {
            $metadata['multiple'] = (bool) $row['field_multiple'];
        }

        return $metadata === [] ? null : $metadata;
    }


    /**
     * Validate optional field metadata from a global setting editor payload.
     *
     * @return array<string, mixed> Database column values.
     */
    private function normalizeFieldMetadata(array $row): array
    {
        $field = $row['field'] ?? [];

        if ($field === null || $field === []) {
            return [];
        }

        if (!is_array($field)) {
            throw new InvalidArgumentException('Metadata field setting tidak valid.');
        }

        $allowed = [
            'input', 'label', 'options', 'rows',
            'placeholder', 'multiple', 'description',
        ];
        $unknown = array_diff(array_keys($field), $allowed);

        if ($unknown !== []) {
            throw new InvalidArgumentException(
                'Metadata field tidak diizinkan: ' . implode(', ', $unknown)
            );
        }

        $metadata = [];

        if (array_key_exists('input', $field)) {
            if (
                !is_string($field['input'])
                || !in_array($field['input'], ConfigurationRegistry::supportedFieldInputTypes(), true)
            ) {
                throw new InvalidArgumentException('Jenis input setting tidak didukung.');
            }
            $metadata['field_input'] = $field['input'];
        }

        if (array_key_exists('label', $field)) {
            if (!is_string($field['label']) || strlen($field['label']) > 128) {
                throw new InvalidArgumentException('Label field setting tidak valid.');
            }
            $metadata['field_label'] = $field['label'];
        }

        if (array_key_exists('options', $field)) {
            if (!is_array($field['options']) || count($field['options']) > 200) {
                throw new InvalidArgumentException('Pilihan field setting tidak valid.');
            }

            foreach ($field['options'] as $option) {
                if (
                    !is_array($option)
                    || !array_key_exists('label', $option)
                    || !array_key_exists('value', $option)
                    || !is_string($option['label'])
                    || (!is_string($option['value']) && !is_int($option['value']) && !is_float($option['value']) && !is_bool($option['value']))
                    || strlen($option['label']) > 128
                ) {
                    throw new InvalidArgumentException('Format opsi field setting tidak valid.');
                }

                foreach (['icon', 'color'] as $optional) {
                    if (
                        array_key_exists($optional, $option)
                        && $option[$optional] !== null
                        && (!is_string($option[$optional]) || strlen($option[$optional]) > 64)
                    ) {
                        throw new InvalidArgumentException("Metadata opsi {$optional} tidak valid.");
                    }
                }
            }

            $metadata['field_options'] = json_encode(
                array_values($field['options']),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
            );
        }

        if (array_key_exists('rows', $field)) {
            $rows = filter_var($field['rows'], FILTER_VALIDATE_INT);
            if ($rows === false || $rows < 1 || $rows > 100) {
                throw new InvalidArgumentException('Jumlah baris field setting tidak valid.');
            }
            $metadata['field_rows'] = $rows;
        }

        if (array_key_exists('placeholder', $field)) {
            if (!is_string($field['placeholder']) || strlen($field['placeholder']) > 255) {
                throw new InvalidArgumentException('Placeholder field setting tidak valid.');
            }
            $metadata['field_placeholder'] = $field['placeholder'];
        }

        if (array_key_exists('multiple', $field)) {
            if (!is_bool($field['multiple'])) {
                throw new InvalidArgumentException('Multiple field setting harus boolean.');
            }
            $metadata['field_multiple'] = $field['multiple'] ? 1 : 0;
        }

        if (array_key_exists('description', $field)) {
            if (!is_string($field['description']) || strlen($field['description']) > 2000) {
                throw new InvalidArgumentException('Deskripsi field setting tidak valid.');
            }
            $metadata['field_description'] = $field['description'];
        }

        return $metadata;
    }

    private function saveFieldMetadata(
        $db,
        string $table,
        string $class,
        string $property,
        ?string $context,
        array $metadata
    ): void {
        if ($metadata === []) {
            return;
        }

        if (!$db->fieldExists('field_input', $table)) {
            throw new RuntimeException(
                'Metadata field global belum dimigrasikan. Jalankan migration settings terlebih dahulu.'
            );
        }

        $query = $this->contextWhere(
            $db->table($table)
                ->where('class', $class)
                ->where('key', $property),
            $context
        );

        if (!$query->update($metadata + ['updated_at' => date('Y-m-d H:i:s')])) {
            throw new RuntimeException(
                "Metadata field {$class}.{$property} gagal disimpan."
            );
        }
    }

    private function inputString(mixed $value, string $field): string
    {
        if (
            ! is_string($value)
            && ! is_int($value)
            && ! is_float($value)
        ) {
            throw new InvalidArgumentException(
                "Field {$field} tidak valid."
            );
        }

        return (string) $value;
    }

    private function contextValue(array $data): ?string
    {
        $context = $data['context'] ?? null;

        if ($context === null || $context === '') {
            return null;
        }

        return trim($this->inputString($context, 'context'));
    }

    private function contextWhere($builder, ?string $context)
    {
        return $context === null
            ? $builder->where('context', null)
            : $builder->where('context', $context);
    }

    private function jsonBody(): array
    {
        $data = $this->request->getJSON(true);

        if (! is_array($data)) {
            throw new InvalidArgumentException('Body JSON tidak valid.');
        }

        return $data;
    }

    /**
     * GET /api/v1/backend/settings
     * Daftar pengaturan berdasarkan class dan context.
     */
    public function index()
    {
        try {
            $db = $this->db();
            $table = $this->settingsTable();

            $columns = 'class, key, type, context';
            if ($db->fieldExists('field_input', $table)) {
                $columns .= ', field_input, field_label, field_options, field_rows'
                    . ', field_placeholder, field_multiple, field_description';
            }

            $rows = $db->table($table)
                ->select($columns)
                ->orderBy('class', 'ASC')
                ->orderBy('context', 'ASC')
                ->orderBy('key', 'ASC')
                ->limit(2000)
                ->get()
                ->getResultArray();

            $settings = service('settings');
            $groups = [];

            foreach ($rows as $row) {
                $databaseClass = (string) $row['class'];
                $groupName = $this->displayGroup($databaseClass);

                $context = $row['context'] === null
                    || $row['context'] === ''
                    ? null
                    : (string) $row['context'];

                $property = (string) $row['key'];

                $groupId = hash(
                    'sha256',
                    $databaseClass . "\0" . ($context ?? '')
                );

                if (! isset($groups[$groupId])) {
                    $groups[$groupId] = [
                        'id' => $groupId,
                        'name' => $groupName,
                        'class' => $databaseClass,
                        'context' => $context,
                        'items' => [],
                    ];
                }

                $groups[$groupId]['items'][] = [
                    'property' => $property,
                    'key' => $groupName . '.' . $property,
                    'type' => $this->normalizeType(
                        (string) $row['type']
                    ),
                    'value' => $settings->get(
                        $groupName . '.' . $property,
                        $context
                    ),
                    'field' => $this->fieldMetadata($row),
                ];
            }

            return $this->apiOk([
                'groups' => array_values($groups),
                'label' => 'Pengaturan Aplikasi',
            ], 'Pengaturan berhasil dimuat.');
        } catch (Throwable $e) {
            log_message(
                'error',
                '[Backend Settings][getIndex] ' . $e->getMessage()
            );

            return $this->apiFail(
                'Gagal memuat pengaturan aplikasi.',
                500
            );
        }
    }

    /**
     * POST /api/v1/backend/settings/add-class
     * Menambahkan class melalui properti awal.
     */
    public function addClass()
    {
        $transactionStarted = false;
        $db = null;

        try {
            $data = $this->jsonBody();

            $classInput = trim($this->inputString(
                $data['class'] ?? '',
                'class'
            ));

            $property = trim($this->inputString(
                $data['property'] ?? '',
                'property'
            ));

            $type = strtolower(trim($this->inputString(
                $data['type'] ?? 'string',
                'type'
            )));

            $rawValue = $data['value'] ?? '';
            $context = $this->contextValue($data);

            if (! $this->validProperty($property)) {
                throw new InvalidArgumentException(
                    'Nama properti tidak valid.'
                );
            }

            if (! in_array($type, ConfigurationRegistry::supportedTypes(), true)) {
                throw new InvalidArgumentException(
                    'Tipe data tidak didukung.'
                );
            }

            $databaseClass = $this->databaseClass($classInput);
            $groupName = $this->displayGroup($databaseClass);
            $value = $this->parseValue($rawValue, $type);
            $fieldMetadata = $this->normalizeFieldMetadata($data);

            if (! empty($this->settingsConfig()->database['deferWrites'])) {
                return $this->apiFail(
                    'Tambah class memerlukan deferWrites=false.',
                    409
                );
            }

            $db = $this->db();
            $table = $this->settingsTable();

            $duplicateQuery = $this->contextWhere(
                $db->table($table)
                    ->where('class', $databaseClass)
                    ->where('key', $property),
                $context
            );

            if ($duplicateQuery->countAllResults() > 0) {
                throw new InvalidArgumentException(
                    'Properti tersebut sudah ada pada class/context ini.'
                );
            }

            $db->transBegin();
            $transactionStarted = true;

            service('settings')->set(
                $groupName . '.' . $property,
                $value,
                $context
            );

            $this->saveFieldMetadata(
                $db,
                $table,
                $databaseClass,
                $property,
                $context,
                $fieldMetadata
            );

            if ($db->transStatus() === false) {
                throw new RuntimeException(
                    'Penyimpanan class baru gagal.'
                );
            }

            if ($db->transCommit() === false) {
                throw new RuntimeException(
                    'Transaksi class baru gagal di-commit.'
                );
            }

            $transactionStarted = false;

            return $this->apiOk([
                'class' => $databaseClass,
                'property' => $property,
                'context' => $context,
            ], 'Class dan properti awal berhasil ditambahkan.', 201);
        } catch (InvalidArgumentException | JsonException $e) {
            if ($transactionStarted && $db !== null) {
                $db->transRollback();
            }

            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            if ($transactionStarted && $db !== null) {
                $db->transRollback();
            }

            log_message(
                'error',
                '[Backend Settings][addClass] ' . $e->getMessage()
            );

            return $this->apiFail(
                'Class baru gagal disimpan. Periksa konfigurasi dan log aplikasi.',
                500
            );
        }
    }

    /**
     * PUT /api/v1/backend/settings/bulk-save
     * Menyimpan perubahan pada satu kelompok class/context.
     */
    public function bulkSave()
    {
        $transactionStarted = false;
        $db = null;

        try {
            $data = $this->jsonBody();

            $group = trim($this->inputString(
                $data['group'] ?? '',
                'group'
            ));

            $context = $this->contextValue($data);
            $rows = $data['rows'] ?? [];
            $forgetPost = $data['forget'] ?? [];

            if (! is_array($rows) || ! is_array($forgetPost)) {
                throw new InvalidArgumentException(
                    'Format data pengaturan tidak valid.'
                );
            }

            if (
                $group === ''
                || preg_match('~^[A-Za-z_][A-Za-z0-9_\\\\]*$~', $group) !== 1
            ) {
                throw new InvalidArgumentException('Nama class tidak valid.');
            }

            $databaseClass = $group;
            $groupName = $this->displayGroup($databaseClass);

            if (! empty($this->settingsConfig()->database['deferWrites'])) {
                return $this->apiFail(
                    'Bulk save memerlukan deferWrites=false.',
                    409
                );
            }

            $db = $this->db();
            $table = $this->settingsTable();

            $groupQuery = $this->contextWhere(
                $db->table($table)->where('class', $databaseClass),
                $context
            );

            if ($groupQuery->countAllResults() === 0) {
                throw new InvalidArgumentException(
                    'Kelompok pengaturan tidak ditemukan.'
                );
            }

            $existingQuery = $this->contextWhere(
                $db->table($table)
                    ->select('key')
                    ->where('class', $databaseClass),
                $context
            );

            $existingProperties = array_map(
                static fn (array $row): string => (string) $row['key'],
                $existingQuery->get()->getResultArray()
            );

            $existingByLower = [];

            foreach ($existingProperties as $property) {
                $existingByLower[strtolower($property)] = $property;
            }

            $values = [];
            $submitted = [];
            $fieldMetadataUpdates = [];

            foreach ($rows as $row) {
                if (! is_array($row)) {
                    throw new InvalidArgumentException(
                        'Format baris pengaturan tidak valid.'
                    );
                }

                $property = trim($this->inputString(
                    $row['property'] ?? '',
                    'property'
                ));

                $type = strtolower(trim($this->inputString(
                    $row['type'] ?? 'string',
                    'type'
                )));

                $rawValue = $row['value'] ?? '';

                // Abaikan baris baru yang belum diisi.
                if (
                    $property === ''
                    && ($rawValue === '' || $rawValue === null)
                ) {
                    continue;
                }

                if (! $this->validProperty($property)) {
                    throw new InvalidArgumentException(
                        'Nama properti tidak valid.'
                    );
                }

                if (! in_array($type, ConfigurationRegistry::supportedTypes(), true)) {
                    throw new InvalidArgumentException(
                        "Tipe data untuk {$property} tidak valid."
                    );
                }

                $normalized = strtolower($property);

                if (isset($submitted[$normalized])) {
                    throw new InvalidArgumentException(
                        "Properti {$property} dikirim lebih dari sekali."
                    );
                }

                $submitted[$normalized] = true;

                // Pertahankan kapitalisasi key yang sudah ada.
                $actualProperty = $existingByLower[$normalized] ?? $property;

                $values[$groupName . '.' . $actualProperty] =
                    $this->parseValue($rawValue, $type);

                $fieldMetadata = $this->normalizeFieldMetadata($row);
                if ($fieldMetadata !== []) {
                    $fieldMetadataUpdates[$actualProperty] = $fieldMetadata;
                }
            }

            $forgetKeys = [];

            foreach ($forgetPost as $rawProperty) {
                $property = trim($this->inputString(
                    $rawProperty,
                    'forget'
                ));

                if (! $this->validProperty($property)) {
                    throw new InvalidArgumentException(
                        'Nama properti yang dihapus tidak valid.'
                    );
                }

                $normalized = strtolower($property);

                if (isset($submitted[$normalized])) {
                    throw new InvalidArgumentException(
                        "Properti {$property} tidak dapat disimpan dan dihapus sekaligus."
                    );
                }

                if (! isset($existingByLower[$normalized])) {
                    throw new InvalidArgumentException(
                        "Properti {$property} tidak ditemukan pada tab ini."
                    );
                }

                $forgetKeys[] = $groupName . '.'
                    . $existingByLower[$normalized];
            }

            $db->transBegin();
            $transactionStarted = true;

            $settings = service('settings');

            if ($forgetKeys !== []) {
                $settings->forgetMany($forgetKeys, $context);
            }

            if ($values !== []) {
                $settings->setMany($values, $context);
            }

            foreach ($fieldMetadataUpdates as $property => $fieldMetadata) {
                $this->saveFieldMetadata(
                    $db,
                    $table,
                    $databaseClass,
                    $property,
                    $context,
                    $fieldMetadata
                );
            }

            if ($db->transStatus() === false) {
                throw new RuntimeException(
                    'Database menolak perubahan pengaturan.'
                );
            }

            if ($db->transCommit() === false) {
                throw new RuntimeException(
                    'Transaksi pengaturan gagal di-commit.'
                );
            }

            $transactionStarted = false;

            return $this->apiOk([
                'group' => $databaseClass,
                'context' => $context,
                'saved' => count($values),
                'deleted' => count($forgetKeys),
            ], 'Semua perubahan pada tab berhasil disimpan.');
        } catch (InvalidArgumentException | JsonException $e) {
            if ($transactionStarted && $db !== null) {
                $db->transRollback();
            }

            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            if ($transactionStarted && $db !== null) {
                $db->transRollback();
            }

            log_message(
                'error',
                '[Backend Settings][bulkSave] ' . $e->getMessage()
            );

            return $this->apiFail(
                'Pengaturan gagal disimpan. Periksa log aplikasi.',
                500
            );
        }
    }

    /**
     * DELETE /api/v1/backend/settings/delete
     * Menghapus override agar nilai konfigurasi default digunakan.
     */
    public function deleteAction()
    {
        $transactionStarted = false;
        $db = null;

        try {
            $data = $this->jsonBody();

            $group = trim($this->inputString(
                $data['group'] ?? '',
                'group'
            ));

            $property = trim($this->inputString(
                $data['property'] ?? '',
                'property'
            ));

            $context = $this->contextValue($data);

            if (! $this->validProperty($property)) {
                throw new InvalidArgumentException('Nama properti tidak valid.');
            }

            $databaseClass = $this->databaseClass($group);
            $groupName = $this->displayGroup($databaseClass);

            $db = $this->db();
            $table = $this->settingsTable();

            $exists = $this->contextWhere(
                $db->table($table)
                    ->where('class', $databaseClass)
                    ->where('key', $property),
                $context
            )->countAllResults();

            if ($exists === 0) {
                throw new InvalidArgumentException(
                    'Properti tidak ditemukan pada class/context ini.'
                );
            }

            $db->transBegin();
            $transactionStarted = true;

            service('settings')->forget(
                $groupName . '.' . $property,
                $context
            );

            if ($db->transStatus() === false || $db->transCommit() === false) {
                throw new RuntimeException('Penghapusan override gagal disimpan.');
            }

            $transactionStarted = false;

            return $this->apiOk([
                'group' => $databaseClass,
                'property' => $property,
                'context' => $context,
            ], 'Override pengaturan berhasil dihapus.');
        } catch (InvalidArgumentException | JsonException $e) {
            if ($transactionStarted && $db !== null) {
                $db->transRollback();
            }

            return $this->apiFail($e->getMessage(), 422);
        } catch (Throwable $e) {
            if ($transactionStarted && $db !== null) {
                $db->transRollback();
            }

            log_message(
                'error',
                '[Backend Settings][delete] ' . $e->getMessage()
            );

            return $this->apiFail(
                'Pengaturan gagal dihapus.',
                500
            );
        }
    }
}
