<?php

/**
 * What each role may do. Every API route names one of these abilities.
 */
$inventory = ['dashboard.view', 'catalog.view', 'inventory.view', 'inventory.manage', 'recipes.manage', 'purchases.manage', 'reports.stock'];
$manager = [...$inventory, 'products.manage', 'deals.manage', 'sales.view', 'sales.cancel', 'expenses.manage', 'finance.view', 'reports.finance', 'settings.manage', 'activity.view'];

return [
    'roles' => [
        'admin' => [...$manager, 'sales.create', 'users.manage', 'backups.manage'],
        'manager' => $manager,
        'cashier' => ['catalog.view', 'sales.create', 'sales.view'],
        'inventory_manager' => $inventory,
    ],
];
