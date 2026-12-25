<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Accounting\AccountingPeriodController;
use App\Http\Controllers\Api\V1\Accounting\ChartOfAccountController;
use App\Http\Controllers\Api\V1\Accounting\JournalController;
use App\Http\Controllers\Api\V1\AI\AiExtractionController;
use App\Http\Controllers\Api\V1\Assistant\AssistantController;
use App\Http\Controllers\Api\V1\Assistant\TelegramWebhookController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Documents\DocumentController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Identity\AuditLogController;
use App\Http\Controllers\Api\V1\Imports\ImportController;
use App\Http\Controllers\Api\V1\Ingestion\IngestionController;
use App\Http\Controllers\Api\V1\Integrations\GmailWebhookController;
use App\Http\Controllers\Api\V1\Integrations\IntegrationController;
use App\Http\Controllers\Api\V1\Planning\PlanningController;
use App\Http\Controllers\Api\V1\Reconciliation\ReconciliationController;
use App\Http\Controllers\Api\V1\Reports\ReportController;
use App\Http\Controllers\Api\V1\Transactions\CategoryController;
use App\Http\Controllers\Api\V1\Transactions\FinancialAccountController;
use App\Http\Controllers\Api\V1\Transactions\TransactionController;
use App\Http\Controllers\Api\V1\Wealth\WealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');
    Route::post('/integrations/gmail/webhook', GmailWebhookController::class)->name('api.v1.integrations.gmail.webhook');
    Route::post('/assistant/telegram/webhook', TelegramWebhookController::class)->name('api.v1.assistant.telegram.webhook');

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
            Route::get('/conversations', [AssistantController::class, 'index'])->name('api.v1.ai.conversations.index');
            Route::post('/conversations', [AssistantController::class, 'store'])->name('api.v1.ai.conversations.store');
            Route::get('/conversations/{aiConversation}', [AssistantController::class, 'show'])->name('api.v1.ai.conversations.show');
            Route::post('/conversations/{aiConversation}/messages', [AssistantController::class, 'ask'])->name('api.v1.ai.conversations.messages.store');
        });

        Route::prefix('reconciliation')->group(function (): void {
            Route::get('/matches', [ReconciliationController::class, 'index'])->name('api.v1.reconciliation.matches.index');
            Route::post('/extraction-items/{extractionItem}/evaluate', [ReconciliationController::class, 'evaluateItem'])->name('api.v1.reconciliation.evaluate');
            Route::post('/matches/{reconciliationMatch}/approve', [ReconciliationController::class, 'approve'])->name('api.v1.reconciliation.approve');
            Route::post('/matches/{reconciliationMatch}/create-new', [ReconciliationController::class, 'createNew'])->name('api.v1.reconciliation.create-new');
            Route::post('/matches/{reconciliationMatch}/reject', [ReconciliationController::class, 'reject'])->name('api.v1.reconciliation.reject');
        });

        Route::prefix('imports')->group(function (): void {
            Route::get('/', [ImportController::class, 'index'])->name('api.v1.imports.index');
            Route::post('/', [ImportController::class, 'store'])->name('api.v1.imports.store');
            Route::get('/{importBatch}', [ImportController::class, 'show'])->name('api.v1.imports.show');
            Route::post('/{importBatch}/upload', [ImportController::class, 'upload'])->name('api.v1.imports.upload');
            Route::post('/{importBatch}/preview', [ImportController::class, 'preview'])->name('api.v1.imports.preview');
            Route::put('/{importBatch}/mapping', [ImportController::class, 'mapping'])->name('api.v1.imports.mapping');
            Route::post('/{importBatch}/validate', [ImportController::class, 'validateBatch'])->name('api.v1.imports.validate');
            Route::post('/{importBatch}/commit', [ImportController::class, 'commit'])->name('api.v1.imports.commit');
            Route::post('/{importBatch}/cancel', [ImportController::class, 'cancel'])->name('api.v1.imports.cancel');
        });

        Route::prefix('reports')->group(function (): void {
            Route::get('/dashboard', [ReportController::class, 'dashboard'])->name('api.v1.reports.dashboard');
            Route::get('/income-statement', [ReportController::class, 'incomeStatement'])->name('api.v1.reports.income-statement');
            Route::get('/balance-sheet', [ReportController::class, 'balanceSheet'])->name('api.v1.reports.balance-sheet');
            Route::get('/cash-flow', [ReportController::class, 'cashFlow'])->name('api.v1.reports.cash-flow');
            Route::get('/net-worth', [ReportController::class, 'netWorth'])->name('api.v1.reports.net-worth');
            Route::get('/expenses', [ReportController::class, 'expenses'])->name('api.v1.reports.expenses');
        });

        Route::get('/budgets', [PlanningController::class, 'budgets'])->name('api.v1.budgets.index');
        Route::post('/budgets', [PlanningController::class, 'storeBudget'])->name('api.v1.budgets.store');
        Route::patch('/budgets/{budget}', [PlanningController::class, 'updateBudget'])->name('api.v1.budgets.update');
        Route::get('/financial-goals', [PlanningController::class, 'goals'])->name('api.v1.financial-goals.index');
        Route::post('/financial-goals', [PlanningController::class, 'storeGoal'])->name('api.v1.financial-goals.store');
        Route::patch('/financial-goals/{financialGoal}', [PlanningController::class, 'updateGoal'])->name('api.v1.financial-goals.update');
    });
});
