<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Accounting\AccountingPeriodController;
use App\Http\Controllers\Api\V1\Accounting\ChartOfAccountController;
use App\Http\Controllers\Api\V1\Accounting\JournalController;
use App\Http\Controllers\Api\V1\AI\AiExtractionController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Documents\DocumentController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Identity\AuditLogController;
use App\Http\Controllers\Api\V1\Ingestion\IngestionController;
use App\Http\Controllers\Api\V1\Integrations\IntegrationController;
use App\Http\Controllers\Api\V1\Transactions\CategoryController;
use App\Http\Controllers\Api\V1\Transactions\FinancialAccountController;
use App\Http\Controllers\Api\V1\Transactions\TransactionController;
use App\Http\Controllers\Api\V1\Wealth\WealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/auth/user', [AuthController::class, 'user'])->name('api.v1.auth.user');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');

        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('api.v1.audit-logs.index');
        Route::get('/audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('api.v1.audit-logs.show');

        Route::prefix('integrations')->group(function (): void {
            Route::get('/', [IntegrationController::class, 'index'])->name('api.v1.integrations.index');
            Route::get('/oauth/{provider}/callback', [IntegrationController::class, 'callback'])
                ->middleware('web')
                ->name('api.v1.integrations.callback');
            Route::get('/{provider}/connect', [IntegrationController::class, 'connect'])
                ->middleware('web')
                ->name('api.v1.integrations.connect');
            Route::get('/{connectedAccount}', [IntegrationController::class, 'show'])->name('api.v1.integrations.show');
            Route::post('/{connectedAccount}/sync', [IntegrationController::class, 'sync'])->name('api.v1.integrations.sync');
            Route::get('/{connectedAccount}/sync-runs', [IntegrationController::class, 'syncRuns'])->name('api.v1.integrations.sync-runs');
            Route::post('/{connectedAccount}/disconnect', [IntegrationController::class, 'disconnect'])->name('api.v1.integrations.disconnect');
        });

        Route::prefix('accounting')->group(function (): void {
            Route::get('/chart-of-accounts', [ChartOfAccountController::class, 'index'])->name('api.v1.accounting.accounts.index');
            Route::post('/chart-of-accounts', [ChartOfAccountController::class, 'store'])->name('api.v1.accounting.accounts.store');

            Route::get('/journals', [JournalController::class, 'index'])->name('api.v1.accounting.journals.index');
            Route::post('/journals', [JournalController::class, 'store'])->name('api.v1.accounting.journals.store');
            Route::get('/journals/{journalEntry}', [JournalController::class, 'show'])->name('api.v1.accounting.journals.show');
            Route::post('/journals/{journalEntry}/reverse', [JournalController::class, 'reverse'])->name('api.v1.accounting.journals.reverse');

            Route::get('/periods', [AccountingPeriodController::class, 'index'])->name('api.v1.accounting.periods.index');
            Route::post('/periods/{accountingPeriod}/close', [AccountingPeriodController::class, 'close'])->name('api.v1.accounting.periods.close');
            Route::post('/periods/{accountingPeriod}/reopen', [AccountingPeriodController::class, 'reopen'])->name('api.v1.accounting.periods.reopen');
        });

        Route::get('/financial-accounts', [FinancialAccountController::class, 'index'])->name('api.v1.financial-accounts.index');
        Route::post('/financial-accounts', [FinancialAccountController::class, 'store'])->name('api.v1.financial-accounts.store');
        Route::get('/categories', [CategoryController::class, 'index'])->name('api.v1.categories.index');

        Route::get('/transactions', [TransactionController::class, 'index'])->name('api.v1.transactions.index');
        Route::post('/transactions', [TransactionController::class, 'store'])->name('api.v1.transactions.store');
        Route::get('/transactions/{transaction}', [TransactionController::class, 'show'])->name('api.v1.transactions.show');
        Route::patch('/transactions/{transaction}', [TransactionController::class, 'update'])->name('api.v1.transactions.update');
        Route::post('/transactions/{transaction}/confirm', [TransactionController::class, 'confirm'])->name('api.v1.transactions.confirm');
        Route::post('/transactions/{transaction}/post', [TransactionController::class, 'post'])->name('api.v1.transactions.post');
        Route::post('/transactions/{transaction}/reverse', [TransactionController::class, 'reverse'])->name('api.v1.transactions.reverse');
        Route::post('/transactions/{transaction}/exclude', [TransactionController::class, 'exclude'])->name('api.v1.transactions.exclude');

        Route::prefix('wealth')->group(function (): void {
            Route::get('/overview', [WealthController::class, 'overview'])->name('api.v1.wealth.overview');
            Route::get('/assets', [WealthController::class, 'assets'])->name('api.v1.wealth.assets.index');
            Route::post('/assets', [WealthController::class, 'storeAsset'])->name('api.v1.wealth.assets.store');
            Route::patch('/assets/{asset}', [WealthController::class, 'updateAsset'])->name('api.v1.wealth.assets.update');
            Route::post('/assets/{asset}/valuations', [WealthController::class, 'storeAssetValuation'])->name('api.v1.wealth.assets.valuations.store');
            Route::get('/liabilities', [WealthController::class, 'liabilities'])->name('api.v1.wealth.liabilities.index');
            Route::post('/liabilities', [WealthController::class, 'storeLiability'])->name('api.v1.wealth.liabilities.store');
            Route::post('/liabilities/{liability}/snapshots', [WealthController::class, 'storeLiabilitySnapshot'])->name('api.v1.wealth.liabilities.snapshots.store');
            Route::get('/net-worth/history', [WealthController::class, 'netWorthHistory'])->name('api.v1.wealth.net-worth.history');
        });

        Route::prefix('ingestion')->group(function (): void {
            Route::get('/messages', [IngestionController::class, 'messages'])->name('api.v1.ingestion.messages.index');
            Route::get('/events', [IngestionController::class, 'events'])->name('api.v1.ingestion.events.index');
        });

        Route::prefix('documents')->group(function (): void {
            Route::get('/', [DocumentController::class, 'index'])->name('api.v1.documents.index');
            Route::post('/', [DocumentController::class, 'store'])->name('api.v1.documents.store');
            Route::get('/{document}', [DocumentController::class, 'show'])->name('api.v1.documents.show');
            Route::get('/{document}/download', [DocumentController::class, 'download'])->name('api.v1.documents.download');
            Route::post('/{document}/reprocess', [DocumentController::class, 'reprocess'])->name('api.v1.documents.reprocess');
        });

        Route::prefix('ai')->group(function (): void {
            Route::get('/extractions', [AiExtractionController::class, 'index'])->name('api.v1.ai.extractions.index');
            Route::post('/documents/{document}/extract', [AiExtractionController::class, 'extractDocument'])->name('api.v1.ai.documents.extract');
            Route::get('/usage', [AiExtractionController::class, 'usage'])->name('api.v1.ai.usage');
        });
    });
});
