<?php

declare(strict_types=1);

namespace Modules\Procurement\Models;

use Modules\Master\Models\MasterModel;

class GoodsReceiptItemModel extends MasterModel
{
    protected $table = 'goods_receipt_items';

  <?php

declare(strict_types=1);

namespace Modules\Procurement\Models;

use Modules\Master\Models\MasterModel;

class GoodsReceiptItemModel extends MasterModel
{
    protected $table = 'goods_receipt_items';

    protected $allowedFields = [
    'goods_receipt_id',
    'purchase_order_item_id',
    'product_id',
    'quantity_received',
    'unit_id',
    'conversion_factor',
    'batch_number',
    'expired_at',
    'unit_cost',
    'notes',
];

    protected $useTimestamps = true;
}


    protected $useTimestamps = true;
}
