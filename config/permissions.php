<?php

/**
 * What each role may do. Every API route names one of these abilities.
 */
$inventory = ['dashboard.view', 'catalog.view', 'inventory.view', 'inventory.manage', 'recipes.manage', 'purchases.manage', 'reports.stock'];
$manager = [...$inventory, 'products.manage', 'deals.manage', 'sales.view', 'sales.cancel', 'orders.view', 'areas.manage', 'expenses.manage', 'finance.view', 'reports.finance', 'settings.manage', 'activity.view'];

return [
    'roles' => [
        'admin' => [...$manager, 'sales.create', 'orders.manage', 'users.manage', 'backups.manage'],
        'manager' => $manager,
        'cashier' => ['catalog.view', 'sales.create', 'sales.view', 'orders.view', 'orders.manage'],
        'inventory_manager' => $inventory,
    ],
];
