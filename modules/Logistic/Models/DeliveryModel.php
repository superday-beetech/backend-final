<?php

declare(strict_types=1);

namespace Modules\Logistic\Models;

use Modules\Master\Models\MasterModel;

class DeliveryModel extends MasterModel
{
    protected $table = 'deliveries';

    protected $allowedFields = [
        'organization_id',
        'organization_unit_id',
        'delivery_number',
        'distribution_order_id',
        'sales_fulfillment_id',
        'idempotency_key',
        'request_hash',
        'location_id',
        'delivery_date',
        'status',
        'recipient_name',
        'recipient_phone',
        'carrier_name',
        'tracking_number',
        'shipped_at',
        'delivered_at',
        'received_by',
        'proof_of_delivery',
        'shipping_address',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $useTimestamps = true;
}
