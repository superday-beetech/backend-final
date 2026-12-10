<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Explicit controller namespace: custom API routes are loaded in the router namespace.
$routes->get(
    'organization-settings/preview/(:num)',
    '\\Modules\\Core\\Controllers\\API\\V1\\OrganizationSettingsController::preview/$1'
);

// Organization unit type catalog (system defaults + organization-specific types).

$unitTypeController = '\\Modules\\Core\\Controllers\\API\\V1\\OrganizationUnitTypesController::';
$routes->get('organization-unit-types', $unitTypeController . 'index');
$routes->post('organization-unit-types', $unitTypeController . 'create');
$routes->put('organization-unit-types/(:num)', $unitTypeController . 'update/$1');
$routes->patch('organization-unit-types/(:num)', $unitTypeController . 'update/$1');
$routes->put('organization-unit-types/(:num)/deactivate', $unitTypeController . 'deactivate/$1');
$routes->put('organization-unit-types/(:num)/activate', $unitTypeController . 'activate/$1');
