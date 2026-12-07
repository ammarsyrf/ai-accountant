<?php

declare(strict_types=1);

arch('AI and Assistant domains never depend directly on Accounting models or DB writes')
    ->expect(['App\Domains\AI', 'App\Domains\Assistant'])
    ->not->toUse([
        'App\Domains\Accounting\Models',
        'Illuminate\Support\Facades\DB',
    ]);

arch('Money support helper uses strict types and avoids float helpers')
    ->expect('App\Support\Money')
    ->toUseStrictTypes()
    ->not->toUse(['floatval', 'doubleval']);

arch('Identity domain and Security support use strict types')
    ->expect(['App\Domains\Identity', 'App\Support\Security'])
    ->toUseStrictTypes();

arch('Accounting, Transactions, Wealth, Integrations, Ingestion, Documents, AI, Reconciliation, Imports, Reports, Planning, and Assistant domains use strict types and avoid float helpers')
    ->expect(['App\Domains\Accounting', 'App\Domains\Transactions', 'App\Domains\Wealth', 'App\Domains\Integrations', 'App\Domains\Ingestion', 'App\Domains\Documents', 'App\Domains\AI', 'App\Domains\Reconciliation', 'App\Domains\Imports', 'App\Domains\Reports', 'App\Domains\Planning', 'App\Domains\Assistant'])
    ->toUseStrictTypes()
    ->not->toUse(['floatval', 'doubleval']);
