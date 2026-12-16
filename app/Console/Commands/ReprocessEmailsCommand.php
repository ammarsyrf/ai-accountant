<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\AI\Models\ExtractionItem;
use App\Domains\AI\Models\ExtractionResult;
use App\Domains\Ingestion\Enums\SourceMessageStatus;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Ingestion\Services\EmailTransactionProcessor;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Reconciliation\Models\ReconciliationMatch;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Models\TransactionSource;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Re-parse already-synced emails with the current parsers. Email-sourced
 * transactions without a ledger posting are rebuilt; manual and posted ones
 * are left untouched. Safe to re-run.
 */
final class ReprocessEmailsCommand extends Command
{
    protected $signature = 'accountant:reprocess-emails {--account= : Only this connected account id} {--dry-run}';

    protected $description = 'Rebuild email-sourced transactions from stored emails using the current parsers.';

    public function handle(EmailTransactionProcessor $processor): int
    {
        $accounts = ConnectedAccount::query()
            ->when($this->option('account') !== null, fn ($q) => $q->whereKey((int) $this->option('account')))
            ->get();

        foreach ($accounts as $account) {
            $messageIds = SourceMessage::query()->where('connected_account_id', $account->id)->pluck('id');
            $txnIds = TransactionSource::query()
                ->where('source_type', 'source_message')->whereIn('source_id', $messageIds)
                ->pluck('transaction_id')->unique();
            $deletable = Transaction::query()->whereIn('id', $txnIds)->whereDoesntHave('journalEntries')->pluck('id');

            $this->info("Account {$account->id}: {$messageIds->count()} emails, {$deletable->count()} email transactions to rebuild.");
            if ($this->option('dry-run')) {
                continue;
            }

            DB::transaction(function () use ($messageIds, $deletable): void {
                $resultIds = ExtractionResult::query()->whereIn('source_message_id', $messageIds)->pluck('id');
                $itemIds = ExtractionItem::query()->whereIn('extraction_result_id', $resultIds)->pluck('id');
                ReconciliationMatch::query()->whereIn('extraction_item_id', $itemIds)->delete();
                TransactionSource::query()->whereIn('transaction_id', $deletable)->delete();
                Transaction::query()->whereIn('id', $deletable)->delete();
                ExtractionItem::query()->whereIn('id', $itemIds)->delete();
                ExtractionResult::query()->whereIn('id', $resultIds)->delete();
                SourceMessage::query()->whereIn('id', $messageIds)->update(['processing_status' => SourceMessageStatus::Queued->value]);
            });

            $this->info('  processed: '.$processor->processQueuedForAccount($account));
        }

        return self::SUCCESS;
    }
}
