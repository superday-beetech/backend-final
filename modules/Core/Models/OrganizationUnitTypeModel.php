<?php

declare(strict_types=1);

namespace Modules\Core\Models;

use CodeIgniter\Model;

class OrganizationUnitTypeModel extends Model
{
    protected $table = 'core_organization_unit_types';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useAutoIncrement = true;
    protected $useSoftDeletes = true;
    protected $useTimestamps = true;
    protected $dateFormat = 'datetime';
    protected $allowedFields = [
        'organization_id', 'code', 'name', 'description',
        'is_system', 'status', 'sort_order',
    ];
}
