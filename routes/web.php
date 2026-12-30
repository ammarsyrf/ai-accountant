<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Accounting\AccountingOverviewController;
use App\Http\Controllers\Web\Accounting\FxRateController;
use App\Http\Controllers\Web\AI\AiWorkspaceController;
use App\Http\Controllers\Web\Assistant\AssistantWorkspaceController;
use App\Http\Controllers\Web\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Web\Auth\GoogleAuthController;
use App\Http\Controllers\Web\Auth\OwnerSetupController;
use App\Http\Controllers\Web\Documents\DocumentWorkspaceController;
use App\Http\Controllers\Web\FoundationStatusController;
use App\Http\Controllers\Web\Imports\ImportWorkspaceController;
use App\Http\Controllers\Web\Ingestion\IngestionWorkspaceController;
use App\Http\Controllers\Web\Integrations\IntegrationWorkspaceController;
use App\Http\Controllers\Web\Planning\PlanningWorkspaceController;
use App\Http\Controllers\Web\Planning\UserRuleController;
use App\Http\Controllers\Web\Reconciliation\ReconciliationWorkspaceController;
use App\Http\Controllers\Web\Reports\ReportsWorkspaceController;
use App\Http\Controllers\Web\Settings\ProfileController;
use App\Http\Controllers\Web\Transactions\TransactionWorkspaceController;
use App\Http\Controllers\Web\Wealth\WealthWorkspaceController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', static function () {
    if (Auth::check()) {
        return app()->call([app(FoundationStatusController::class), '__invoke']);
    }

    return Inertia::render('Landing');
})->name('foundation.status');

Route::get('/privacy', static fn () => Inertia::render('Legal/Privacy'))->name('legal.privacy');
Route::get('/terms', static fn () => Inertia::render('Legal/Terms'))->name('legal.terms');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');

    Route::get('/register', [OwnerSetupController::class, 'create'])->name('register');
    Route::post('/register', [OwnerSetupController::class, 'store'])->name('register.store');

    Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
});

Route::middleware('auth')->group(function (): void {
    Route::get('/transactions', [TransactionWorkspaceController::class, 'index'])->name('transactions.index');
    Route::get('/transactions/export.csv', [TransactionWorkspaceController::class, 'exportCsv'])->name('transactions.export');
    Route::post('/transactions/accounts', [TransactionWorkspaceController::class, 'storeAccount'])->name('transactions.accounts.store');
    Route::put('/transactions/accounts/{financialAccount}', [TransactionWorkspaceController::class, 'updateAccount'])->name('transactions.accounts.update');
    Route::delete('/transactions/accounts/{financialAccount}', [TransactionWorkspaceController::class, 'destroyAccount'])->name('transactions.accounts.destroy');
    Route::post('/transactions', [TransactionWorkspaceController::class, 'storeTransaction'])->name('transactions.store');
    Route::put('/transactions/{transaction}', [TransactionWorkspaceController::class, 'updateTransaction'])->name('transactions.update');
    Route::post('/transactions/{transaction}/post', [TransactionWorkspaceController::class, 'postTransaction'])->name('transactions.post');
    Route::post('/transactions/{transaction}/reverse', [TransactionWorkspaceController::class, 'reverseTransaction'])->name('transactions.reverse');

    Route::get('/wealth', [WealthWorkspaceController::class, 'index'])->name('wealth.index');
    Route::post('/wealth/assets', [WealthWorkspaceController::class, 'storeAsset'])->name('wealth.assets.store');
    Route::post('/wealth/assets/{asset}/valuations', [WealthWorkspaceController::class, 'storeAssetValuation'])->name('wealth.assets.valuations.store');
    Route::post('/wealth/liabilities', [WealthWorkspaceController::class, 'storeLiability'])->name('wealth.liabilities.store');
    Route::post('/wealth/liabilities/{liability}/snapshots', [WealthWorkspaceController::class, 'storeLiabilitySnapshot'])->name('wealth.liabilities.snapshots.store');
    Route::post('/wealth/investments/transactions', [WealthWorkspaceController::class, 'storeInvestmentTransaction'])->name('wealth.investments.transactions.store');
    Route::post('/wealth/investments/holdings/{holdingId}/price', [WealthWorkspaceController::class, 'updateInvestmentPrice'])->name('wealth.investments.price.update');

    Route::get('/integrations', [IntegrationWorkspaceController::class, 'index'])->name('integrations.index');
    Route::post('/integrations/{connectedAccount}/sync', [IntegrationWorkspaceController::class, 'sync'])->name('integrations.sync');
    Route::post('/integrations/{connectedAccount}/disconnect', [IntegrationWorkspaceController::class, 'disconnect'])->name('integrations.disconnect');
    Route::post('/integrations/senders/{senderRegistry}/trust', [IntegrationWorkspaceController::class, 'trustSender'])->name('integrations.senders.trust');
    Route::post('/integrations/senders/{senderRegistry}/reject', [IntegrationWorkspaceController::class, 'rejectSender'])->name('integrations.senders.reject');

    Route::get('/ingestion', [IngestionWorkspaceController::class, 'index'])->name('ingestion.index');

    Route::get('/documents', [DocumentWorkspaceController::class, 'index'])->name('documents.index');
    Route::post('/documents', [DocumentWorkspaceController::class, 'store'])->name('documents.store');
    Route::get('/documents/{document}/download', [DocumentWorkspaceController::class, 'download'])->name('documents.download');
    Route::post('/documents/{document}/reprocess', [DocumentWorkspaceController::class, 'reprocess'])->name('documents.reprocess');

    Route::get('/ai', [AiWorkspaceController::class, 'index'])->name('ai.index');
    Route::post('/ai/documents/{document}/extract', [AiWorkspaceController::class, 'extractDocument'])->name('ai.documents.extract');

    Route::get('/reconciliation', [ReconciliationWorkspaceController::class, 'index'])->name('reconciliation.index');
    Route::post('/reconciliation/anomalies/dismiss', [ReconciliationWorkspaceController::class, 'dismissAnomalies'])->name('reconciliation.anomalies.dismiss');
    Route::post('/reconciliation/matches/{reconciliationMatch}/approve', [ReconciliationWorkspaceController::class, 'approve'])->name('reconciliation.approve');
    Route::post('/reconciliation/matches/{reconciliationMatch}/create-new', [ReconciliationWorkspaceController::class, 'createNew'])->name('reconciliation.create-new');
    Route::post('/reconciliation/matches/{reconciliationMatch}/reject', [ReconciliationWorkspaceController::class, 'reject'])->name('reconciliation.reject');
    Route::post('/reconciliation/transfers/link', [ReconciliationWorkspaceController::class, 'linkTransfer'])->name('reconciliation.transfers.link');

    Route::get('/imports', [ImportWorkspaceController::class, 'index'])->name('imports.index');
    Route::post('/imports', [ImportWorkspaceController::class, 'store'])->name('imports.store');
    Route::post('/imports/{importBatch}/mapping', [ImportWorkspaceController::class, 'mapping'])->name('imports.mapping');
    Route::post('/imports/{importBatch}/commit', [ImportWorkspaceController::class, 'commit'])->name('imports.commit');
    Route::post('/imports/{importBatch}/cancel', [ImportWorkspaceController::class, 'cancel'])->name('imports.cancel');

    Route::get('/reports', [ReportsWorkspaceController::class, 'index'])->name('reports.index');

    Route::get('/planning', [PlanningWorkspaceController::class, 'index'])->name('planning.index');
    Route::post('/planning/budgets', [PlanningWorkspaceController::class, 'storeBudget'])->name('planning.budgets.store');
    Route::post('/planning/goals', [PlanningWorkspaceController::class, 'storeGoal'])->name('planning.goals.store');
    Route::post('/planning/rules', [UserRuleController::class, 'store'])->name('planning.rules.store');
    Route::put('/planning/rules/{ruleId}', [UserRuleController::class, 'update'])->name('planning.rules.update');
    Route::delete('/planning/rules/{ruleId}', [UserRuleController::class, 'destroy'])->name('planning.rules.destroy');
    Route::post('/planning/bills/detect', [PlanningWorkspaceController::class, 'detectBills'])->name('planning.bills.detect');
    Route::post('/planning/manual-bills', [PlanningWorkspaceController::class, 'storeManualBill'])->name('planning.manual-bills.store');
    Route::post('/planning/manual-bills/{billId}/pay', [PlanningWorkspaceController::class, 'payManualBill'])->name('planning.manual-bills.pay');
    Route::post('/planning/manual-bills/{billId}/undo', [PlanningWorkspaceController::class, 'undoManualBillPayment'])->name('planning.manual-bills.undo');
    Route::post('/planning/manual-bills/{billId}/active', [PlanningWorkspaceController::class, 'setManualBillActive'])->name('planning.manual-bills.active');
    Route::patch('/planning/manual-bills/{billId}/reminder', [PlanningWorkspaceController::class, 'setManualBillReminder'])->name('planning.manual-bills.reminder');
    Route::post('/planning/manual-bills/{billId}/amount', [PlanningWorkspaceController::class, 'setManualBillAmount'])->name('planning.manual-bills.amount');
    Route::put('/planning/manual-bills/{billId}', [PlanningWorkspaceController::class, 'updateManualBill'])->name('planning.manual-bills.update');
    Route::post('/planning/bills/preferences', [PlanningWorkspaceController::class, 'updateReminderPreferences'])->name('planning.bills.preferences');
    Route::post('/planning/bills/{billId}/dismiss', [PlanningWorkspaceController::class, 'dismissReminder'])->name('planning.bills.dismiss');
    Route::post('/planning/bills/{billId}/visibility', [PlanningWorkspaceController::class, 'setBillHidden'])->name('planning.bills.visibility');
    Route::delete('/planning/bills/{billId}', [PlanningWorkspaceController::class, 'deleteHiddenBill'])->name('planning.bills.delete');
    Route::patch('/planning/bills/{billId}', [PlanningWorkspaceController::class, 'updateBillStatus'])->name('planning.bills.update');

    Route::get('/assistant', [AssistantWorkspaceController::class, 'index'])->name('assistant.index');
    Route::post('/assistant/ask', [AssistantWorkspaceController::class, 'ask'])->middleware('throttle:20,1')->name('assistant.ask');
    Route::post('/assistant/chat', [AssistantWorkspaceController::class, 'chat'])->middleware('throttle:20,1')->name('assistant.chat');
    Route::delete('/assistant/conversations/{aiConversation}', [AssistantWorkspaceController::class, 'destroyConversation'])->name('assistant.conversations.destroy');

    Route::get('/accounting', [AccountingOverviewController::class, 'index'])->name('accounting.index');
    Route::post('/accounting/accounts', [AccountingOverviewController::class, 'storeAccount'])->name('accounting.accounts.store');
    Route::post('/accounting/journals', [AccountingOverviewController::class, 'storeJournal'])->name('accounting.journals.store');
    Route::post('/accounting/journals/{journalEntry}/reverse', [AccountingOverviewController::class, 'reverseJournal'])->name('accounting.journals.reverse');
    Route::post('/accounting/periods/{accountingPeriod}/close', [AccountingOverviewController::class, 'closePeriod'])->name('accounting.periods.close');
    Route::post('/accounting/periods/{accountingPeriod}/reopen', [AccountingOverviewController::class, 'reopenPeriod'])->name('accounting.periods.reopen');
    Route::post('/accounting/fx-rates', [FxRateController::class, 'store'])->name('accounting.fx-rates.store');
    Route::get('/accounting/fx-rates/preview', [FxRateController::class, 'preview'])->name('accounting.fx-rates.preview');

    Route::get('/settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/settings/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/settings/locale', static function (Request $request) {
        $validated = $request->validate(['locale' => ['required', 'in:id,en']]);
        $request->user()->forceFill(['locale' => $validated['locale']])->save();
        app()->setLocale($validated['locale']);

        return back()->with('status', __('messages.locale_updated', [], $validated['locale']));
    })->name('settings.locale');
    Route::post('/settings/currency', static function (Request $request) {
        $allowed = config('ai.supported_currencies', ['IDR', 'USD', 'SGD', 'EUR']);
        $validated = $request->validate(['base_currency' => ['required', 'string', 'size:3']]);
        $currency = strtoupper($validated['base_currency']);
        abort_unless(in_array($currency, $allowed, true), 422, 'Unsupported currency.');

        $request->user()->updatePreferencesAtomically(static function (array $prefs) use ($currency): array {
            $prefs['base_currency'] = $currency;

            return $prefs;
        });

        return back()->with('status', "Mata uang dasar diperbarui ke {$currency}.");
    })->name('settings.currency');

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
