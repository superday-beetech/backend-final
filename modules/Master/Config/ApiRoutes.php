<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

$routes->get(
    'master-code-api/next/(:segment)',
    '\\Modules\\Master\\Controllers\\API\\V1\\MasterCodeApiController::next/$1'
);

$routes->get(
    'print-templates/(:num)/render.pdf',
    '\Modules\Master\Controllers\API\V1\PrintTemplatesController::renderPdf/$1'
);
$routes->get(
    'print-templates/(:num)/render',
    '\Modules\Master\Controllers\API\V1\PrintTemplatesController::render/$1'
);

$printTemplateController = '\\Modules\\Master\\Controllers\\API\\V1\\PrintTemplatesController::';
$routes->get('print-templates', $printTemplateController . 'index');
$routes->post('print-templates', $printTemplateController . 'create');
$routes->get('print-templates/(:num)', $printTemplateController . 'show/$1');
$routes->put('print-templates/(:num)', $printTemplateController . 'update/$1');
$routes->patch('print-templates/(:num)', $printTemplateController . 'update/$1');
$routes->delete('print-templates/(:num)', $printTemplateController . 'delete/$1');
$routes->put('print-templates/(:num)/default', $printTemplateController . 'setDefault/$1');
