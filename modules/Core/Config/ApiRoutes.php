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


// Organization-scoped RBAC administration (owner / platform superadmin enforced by controller).
$organizationRolesController = '\\Modules\\Core\\Controllers\\API\\V1\\OrganizationRolesController::';
$routes->get('organization-roles', $organizationRolesController . 'index');
$routes->get('organization-roles/permissions', $organizationRolesController . 'permissions');
$routes->post('organization-roles', $organizationRolesController . 'create');
$routes->put('organization-roles/(:num)/permissions', $organizationRolesController . 'updatePermissions/$1');
$routes->patch('organization-roles/(:num)/permissions', $organizationRolesController . 'updatePermissions/$1');
$routes->put('organization-roles/memberships/(:num)', $organizationRolesController . 'assignMembership/$1');
$routes->get('organization-roles/memberships', $organizationRolesController . 'memberships');
$routes->get('organization-roles/memberships/(:num)', $organizationRolesController . 'membershipRoles/$1');
$routes->patch('organization-roles/memberships/(:num)', $organizationRolesController . 'assignMembership/$1');

// Persistent in-app notification inbox.
$notificationController = '\\Modules\\Core\\Controllers\\API\\V1\\NotificationsController::';
$routes->get('notifications', $notificationController . 'index');
$routes->get('notifications/unread-count', $notificationController . 'unreadCount');
$routes->patch('notifications/(:num)/read', $notificationController . 'markRead/$1');
$routes->post('notifications/read-all', $notificationController . 'markAllRead');


 
 // Managed devices: enrollment and heartbeat are authenticated; admin operations use RBAC.
$deviceController = '\\Modules\\Core\\Controllers\\API\\V1\\DeviceManagementController::';
$routes->get('device-management/current', $deviceController . 'current');
$routes->post('device-management/register', $deviceController . 'register');
$routes->post('device-management/heartbeat', $deviceController . 'heartbeat');
$routes->get('device-management', $deviceController . 'index');
$routes->get('device-management/(:num)/events', $deviceController . 'events/$1');
$routes->put('device-management/(:num)/status', $deviceController . 'changeStatus/$1');
$routes->put('device-management/(:num)/network', $deviceController . 'updateNetworkAssignment/$1');
$routes->put('device-management/(:num)/identity', $deviceController . 'updateDeviceIdentity/$1');

// Per-terminal printer configuration (organization + active unit are resolved server-side).
$printerDeviceController = '\\Modules\\Core\\Controllers\\API\\V1\\PrinterDevicesController::';
$routes->get('printer-devices/current', $printerDeviceController . 'current');
$routes->put('printer-devices/current', $printerDeviceController . 'save');
