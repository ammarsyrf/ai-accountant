<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Accounting\Models\AccountingPeriod;
use App\Domains\Accounting\Models\ChartOfAccount;
use App\Domains\Accounting\Models\JournalEntry;
use App\Domains\Accounting\Policies\AccountingPeriodPolicy;
use App\Domains\Accounting\Policies\ChartOfAccountPolicy;
use App\Domains\Accounting\Policies\JournalEntryPolicy;
use App\Domains\AI\Contracts\AiProviderContract;
use App\Domains\AI\Models\ExtractionResult;
use App\Domains\AI\Policies\ExtractionResultPolicy;
use App\Domains\AI\Providers\FallbackAiProvider;
use App\Domains\AI\Providers\GeminiProvider;
use App\Domains\AI\Providers\OpenAiCompatibleProvider;
use App\Domains\Assistant\Models\AiConversation;
use App\Domains\Assistant\Policies\AiConversationPolicy;
use App\Domains\Documents\Contracts\OcrEngineContract;
use App\Domains\Documents\Extractors\TesseractOcrEngine;
use App\Domains\Documents\Models\Document;
use App\Domains\Documents\Policies\DocumentPolicy;
use App\Domains\Identity\Models\AuditLog;
use App\Domains\Identity\Policies\AuditLogPolicy;
use App\Domains\Identity\Policies\UserPolicy;
use App\Domains\Imports\Models\ImportBatch;
use App\Domains\Imports\Policies\ImportBatchPolicy;
use App\Domains\Ingestion\Models\IngestionEvent;
use App\Domains\Ingestion\Parsers\BankAlertParser;
use App\Domains\Ingestion\Parsers\BcaJournalParser;
use App\Domains\Ingestion\Parsers\EwalletReceiptParser;
use App\Domains\Ingestion\Parsers\GojekReceiptParser;
use App\Domains\Ingestion\Parsers\JagoPaymentParser;
use App\Domains\Ingestion\Parsers\OcbcCardAlertParser;
use App\Domains\Ingestion\Parsers\ParserPipeline;
use App\Domains\Ingestion\Parsers\SteamReceiptParser;
use App\Domains\Ingestion\Policies\IngestionEventPolicy;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Policies\ConnectedAccountPolicy;
use App\Domains\Planning\Models\Budget;
use App\Domains\Planning\Models\FinancialGoal;
use App\Domains\Planning\Notifications\BillReminderNotification;
use App\Domains\Planning\Policies\BudgetPolicy;
use App\Domains\Planning\Policies\FinancialGoalPolicy;
use App\Domains\Planning\Services\BillReminderDeliveryService;
use App\Domains\Reconciliation\Models\ReconciliationMatch;
use App\Domains\Reconciliation\Policies\ReconciliationMatchPolicy;
use App\Domains\Transactions\Models\Category;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Merchant;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Policies\CategoryPolicy;
use App\Domains\Transactions\Policies\FinancialAccountPolicy;
use App\Domains\Transactions\Policies\MerchantPolicy;
use App\Domains\Transactions\Policies\TransactionPolicy;
use App\Domains\Wealth\Models\Asset;
use App\Domains\Wealth\Models\Liability;
use App\Domains\Wealth\Policies\AssetPolicy;
use App\Domains\Wealth\Policies\LiabilityPolicy;
use App\Models\User;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OcrEngineContract::class, TesseractOcrEngine::class);
        $this->app->bind(AiProviderContract::class, static fn (): AiProviderContract => new FallbackAiProvider(
            new GeminiProvider,
            new OpenAiCompatibleProvider,
        ));

        $this->app->singleton(ParserPipeline::class, static fn (): ParserPipeline => new ParserPipeline([
            // Sender-specific parsers first; generic ones only catch the rest.
            new SteamReceiptParser,
            new BcaJournalParser,
            new JagoPaymentParser,
            new OcbcCardAlertParser,
            new GojekReceiptParser,
            new EwalletReceiptParser,
            new BankAlertParser,
        ]));
    }

    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(ConnectedAccount::class, ConnectedAccountPolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(ExtractionResult::class, ExtractionResultPolicy::class);
        Gate::policy(AiConversation::class, AiConversationPolicy::class);
        Gate::policy(ImportBatch::class, ImportBatchPolicy::class);
        Gate::policy(Budget::class, BudgetPolicy::class);
        Gate::policy(FinancialGoal::class, FinancialGoalPolicy::class);
        Gate::policy(ReconciliationMatch::class, ReconciliationMatchPolicy::class);
        Gate::policy(IngestionEvent::class, IngestionEventPolicy::class);
        Gate::policy(ChartOfAccount::class, ChartOfAccountPolicy::class);
        Gate::policy(AccountingPeriod::class, AccountingPeriodPolicy::class);
        Gate::policy(JournalEntry::class, JournalEntryPolicy::class);
        Gate::policy(FinancialAccount::class, FinancialAccountPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Merchant::class, MerchantPolicy::class);
        Gate::policy(Transaction::class, TransactionPolicy::class);
        Gate::policy(Asset::class, AssetPolicy::class);
        Gate::policy(Liability::class, LiabilityPolicy::class);

        Event::listen(NotificationSent::class, static function (NotificationSent $event): void {
            if (
                $event->notification instanceof BillReminderNotification
                && $event->notifiable instanceof User
                && $event->channel === 'mail'
                && $event->notification->dedupKey !== ''
            ) {
                app(BillReminderDeliveryService::class)->markSent($event->notifiable, $event->notification->dedupKey);
            }
        });
    }
}
