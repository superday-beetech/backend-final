<?php

declare(strict_types=1);

namespace Modules\Sales\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Modules\Sales\Services\SalesService;

class SalesMaintenance extends BaseCommand
{
    protected $group = 'Sales';
    protected $name = 'sales:maintenance';
    protected $description = 'Batalkan reservasi nomor basi dan bersihkan kunci idempotensi lama.';

    public function run(array $params)
    {
        $service = new SalesService();

        CLI::write('Reservasi dibatalkan: ' . $service->abandonStaleReservations());
        CLI::write('Kunci idempotensi dihapus: ' . $service->purgeOldSyncRequests());
    }
}
