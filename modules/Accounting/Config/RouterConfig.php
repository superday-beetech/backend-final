<?php

declare(strict_types=1);

return [
    'requiredPermissions' => [
        'AccountingApiController::setup' => ['accounting.view'],
        'AccountingApiController::chartOfAccounts' => ['accounting.view'],
        'AccountingApiController::createAccount' => ['accounting.manage'],
        'AccountingApiController::accountMappings' => ['accounting.view'],
        'AccountingApiController::updateAccountMapping' => ['accounting.manage'],
        'AccountingApiController::closePeriod' => ['accounting.close-period'],
        'AccountingApiController::backfillPurchaseCycle' => ['accounting.manage'],
        'AccountingApiController::backfillSalesCycle' => ['accounting.manage'],
        'AccountingApiController::journalEntries' => ['accounting.view'],
        'AccountingApiController::journalDetail' => ['accounting.view'],
        'AccountingApiController::trialBalance' => ['accounting.view'],
        'AccountingApiController::generalLedger' => ['accounting.view'],
        'AccountingApiController::reconciliation' => ['accounting.view'],
        'AccountingApiController::taxReport' => ['accounting.view'],
    ],
];
