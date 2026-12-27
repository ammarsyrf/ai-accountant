<?php

declare(strict_types=1);

namespace App\Domains\Assistant\Services;

use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\AI\Exceptions\AiProviderException;
use App\Domains\AI\Services\AiBudgetGuard;
use App\Domains\Assistant\Models\AiConversation;
use App\Domains\Assistant\Models\AiMessage;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Ingestion\Services\EmailCategoryResolver;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\TransactionService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

final class FinancialAssistantService
{
    public function __construct(
        private readonly GroundedFinancialContextService $contextService,
        private readonly AiBudgetGuard $budgetGuard,
        private readonly AuditLogger $audit,
        private readonly ExpenseCommand $expenseCommand,
        private readonly TransactionService $transactions,
        private readonly EmailCategoryResolver $categoryResolver,
    ) {}

    public function createConversation(User $owner, string $title, ?Request $request = null): AiConversation
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $owner->id,
            'title' => mb_substr(trim($title) ?: 'Financial Q&A', 0, 200),
            'last_message_at' => now(),
        ]);

        $this->audit->record(
            action: 'assistant.conversation_created',
            actor: $owner,
            auditable: $conversation,
            newValues: ['title' => $conversation->title],
            request: $request,
        );

        return $conversation;
    }

    /**
     * @return array{user_message: AiMessage, assistant_message: AiMessage}
     */
    public function ask(
        User $owner,
        AiConversation $conversation,
        string $question,
        ?string $fromDate = null,
        ?string $toDate = null,
        ?Request $request = null,
    ): array {
        if (! $conversation->isOwnedBy($owner)) {
            throw new LedgerException('You do not own this conversation.');
        }

        $trimmedQuestion = trim($question);
        if ($trimmedQuestion === '') {
            throw new LedgerException('Question cannot be empty.');
        }

        $from = $fromDate ?? now()->utc()->startOfMonth()->toDateString();
        $to = $toDate ?? now()->utc()->toDateString();

        $userMessage = AiMessage::query()->create([
            'ai_conversation_id' => $conversation->id,
            'user_id' => $owner->id,
            'role' => 'user',
            'content' => $trimmedQuestion,
        ]);

        $command = $this->expenseCommand->parse($trimmedQuestion);
        $transferCommand = $command === null ? $this->expenseCommand->parseTransfer($trimmedQuestion) : null;
        if ($this->expenseCommand->parseUndo($trimmedQuestion)) {
            $recentDraft = Transaction::query()
                ->forOwner($owner)
                ->whereIn('status', [TransactionStatus::Candidate, TransactionStatus::Confirmed])
                ->where('created_at', '>=', now()->subMinutes(10))
                ->orderByDesc('id')
                ->first();

            if ($recentDraft instanceof Transaction) {
                $desc = $recentDraft->description;
                $amt = number_format((float) $recentDraft->amount, 0, ',', '.');
                $deletedId = $recentDraft->id;
                $recentDraft->delete();

                $this->audit->record(
                    action: 'assistant.draft_undone',
                    actor: $owner,
                    newValues: ['deleted_transaction_id' => $deletedId, 'description' => $desc],
                    request: $request,
                );

                $answerText = "Dibatalkan: draft transaksi #{$deletedId} ({$desc} — Rp {$amt}) sudah dihapus.";
            } else {
                $answerText = 'Tidak ada draft transaksi terbaru (10 menit terakhir) yang belum diposting untuk dibatalkan.';
            }
            $modelUsed = 'undo-command';
            $tokensUsed = 0;
            $grounded = ['citations' => []];
        } elseif ($transferCommand !== null) {
            Gate::forUser($owner)->authorize('create', Transaction::class);
            $activeAccounts = FinancialAccount::query()
                ->forOwner($owner)
                ->where('is_active', true)
                ->get(['id', 'name', 'institution']);
            $matchAccount = static function (string $hint) use ($activeAccounts): ?FinancialAccount {
                $needle = mb_strtolower($hint);

                return $activeAccounts->first(static fn (FinancialAccount $a): bool => str_contains(mb_strtolower($a->name), $needle)
                    || ($a->institution !== null && str_contains(mb_strtolower($a->institution), $needle)));
            };
            $fromAcc = $matchAccount($transferCommand['from_hint']);
            $toAcc = $matchAccount($transferCommand['to_hint']);
            $txDate = now($owner->timezone ?: 'Asia/Jakarta')->addDays($transferCommand['date_offset'])->toDateString();

            if ($fromAcc === null || $toAcc === null || $fromAcc->id === $toAcc->id) {
                $answerText = "Belum bisa mencatat transfer karena akun '{$transferCommand['from_hint']}' atau '{$transferCommand['to_hint']}' tidak ditemukan / sama.";
                $modelUsed = 'transfer-command-help';
            } else {
                $transaction = $this->transactions->createManual($owner, [
                    'transaction_type' => TransactionType::Transfer,
                    'transaction_date' => $txDate,
                    'description' => "Transfer {$fromAcc->name} ke {$toAcc->name}",
                    'amount' => $transferCommand['amount'],
                    'financial_account_id' => $fromAcc->id,
                    'destination_financial_account_id' => $toAcc->id,
                    'auto_post' => false,
                ]);
                $answerText = 'Sudah dicatat (transfer): '.$transaction->description.' — Rp '.number_format((float) $transaction->amount, 0, ',', '.')
                    .' pada '.$transaction->transaction_date->toDateString().'. Belum diposting ke buku besar.';
                $modelUsed = 'transfer-command';
            }
            $tokensUsed = 0;
            $grounded = ['citations' => []];
        } elseif ($command !== null) {
            Gate::forUser($owner)->authorize('create', Transaction::class);
            $matchedAccount = null;
            if ($command['account_hint'] !== null) {
                $needle = mb_strtolower($command['account_hint']);
                $matchedAccount = FinancialAccount::query()
                    ->forOwner($owner)
                    ->where('is_active', true)
                    ->get(['id', 'name', 'institution'])
                    ->first(static fn (FinancialAccount $a): bool => str_contains(mb_strtolower($a->name), $needle)
                        || ($a->institution !== null && str_contains(mb_strtolower($a->institution), $needle)));
            }

            $payload = [
                'transaction_type' => $command['type'],
                'transaction_date' => now($owner->timezone ?: 'Asia/Jakarta')->addDays($command['date_offset'])->toDateString(),
                'description' => $command['description'],
                'amount' => $command['amount'],
                'auto_post' => false,
            ];
            if ($matchedAccount !== null) {
                $payload['financial_account_id'] = $matchedAccount->id;
            }
            $categoryId = $this->categoryResolver->resolve(
                owner: $owner,
                type: $command['type'],
                merchant: $command['description'],
                description: $command['description'],
            );
            if ($categoryId !== null) {
                $payload['category_id'] = $categoryId;
            }

            $transaction = $this->transactions->createManual($owner, $payload);
            $typeLabel = $command['type'] === TransactionType::Income ? 'pemasukan' : 'pengeluaran';
            $accountNote = $matchedAccount !== null
                ? " Akun: {$matchedAccount->name}."
                : ' Akun pembayaran belum dipilih;';
            $answerText = "Sudah dicatat ({$typeLabel}): ".$transaction->description.' — Rp '.number_format((float) $transaction->amount, 0, ',', '.')
                .' pada '.$transaction->transaction_date->toDateString().'.'.$accountNote.' transaksi belum diposting ke buku besar.';
            $modelUsed = 'expense-command';
            $tokensUsed = 0;
            $grounded = ['citations' => []];
        } elseif (preg_match('/^(?:catat\s+)?(?:beli|jajan|bayar|terima|dapet|dapat|masuk)\b/iu', $trimmedQuestion)) {
            $answerText = 'Belum bisa dicatat karena detailnya belum jelas. Coba format: "beli kopi 8k pakai jago" atau "terima gaji 5jt". Tanggal akan memakai hari ini.';
            $modelUsed = 'expense-command-help';
            $tokensUsed = 0;
            $grounded = ['citations' => []];
        } else {
            $grounded = $this->contextService->gather($owner, $from, $to);
            [$answerText, $modelUsed, $tokensUsed] = $this->generateAnswer($owner, $trimmedQuestion, $grounded['snapshot']);
        }

        $assistantMessage = AiMessage::query()->create([
            'ai_conversation_id' => $conversation->id,
            'user_id' => $owner->id,
            'role' => 'assistant',
            'content' => $answerText,
            'citations' => $grounded['citations'],
            'model' => $modelUsed,
            'total_tokens' => $tokensUsed,
        ]);

        $conversation->forceFill(['last_message_at' => now()])->save();

        $this->audit->record(
            action: 'assistant.question_answered',
            actor: $owner,
            auditable: $conversation,
            newValues: [
                'model' => $modelUsed,
                'citation_count' => count($grounded['citations']),
            ],
            request: $request,
        );

        return [
            'user_message' => $userMessage,
            'assistant_message' => $assistantMessage,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array{0: string, 1: string, 2: int}
     */
    private function generateAnswer(User $owner, string $question, array $snapshot): array
    {
        if ($this->isMutationRequest($question)) {
            return [
                'I am a read-only financial assistant and cannot create, modify, transfer, or delete accounting records. '
                .'Based on your current records: Net Income is '.$snapshot['currency'].' '.$snapshot['income_statement']['net_income']
                .' and Net Worth is '.$snapshot['net_worth']['currency_code'].' '.$snapshot['net_worth']['net_worth'].'.',
                'read-only-guardrail',
                0,
            ];
        }

        $aiEnabled = (bool) config('ai.enabled', false);
        $hasGeminiKey = trim((string) config('ai.gemini.api_key', '')) !== '';
        $hasFallbackKey = (bool) config('ai.fallback.enabled', true)
            && trim((string) config('ai.fallback.api_key', '')) !== ''
            && trim((string) config('ai.fallback.base_url', '')) !== '';
        $safeQuestion = GroundedFinancialContextService::redactText($question);

        if ($aiEnabled && ($hasGeminiKey || $hasFallbackKey)) {
            try {
                $this->budgetGuard->ensureWithinBudget($owner);

                if ($hasGeminiKey) {
                    try {
                        return $this->callGeminiGrounded($owner, $safeQuestion, $snapshot);
                    } catch (AiProviderException $e) {
                        if (! $hasFallbackKey) {
                            throw $e;
                        }
                    }
                }

                if ($hasFallbackKey) {
                    return $this->callFallbackGrounded($owner, $safeQuestion, $snapshot);
                }
            } catch (AiProviderException) {
                // Fall back to deterministic grounded summary cleanly on quota/provider errors.
            }
        }

        return [
            $this->buildDeterministicSummary($snapshot),
            'deterministic-grounded',
            0,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array{0: string, 1: string, 2: int}
     */
    private function callGeminiGrounded(User $owner, string $question, array $snapshot): array
    {
        $apiKey = (string) config('ai.gemini.api_key', '');
        $model = (string) config('ai.gemini.model', 'gemini-2.5-flash');
        $baseUrl = rtrim((string) config('ai.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $timeout = max(5, (int) config('ai.gemini.timeout_seconds', 30));

        $systemInstruction = implode("\n", [
            'You are a read-only personal financial assistant.',
            'Answer the user question ONLY using facts from <GROUNDED_FINANCIAL_DATA>.',
            'Always cite underlying record IDs (e.g., Transaction #ID, Budget #ID, Goal #ID, or report dates).',
            'Never invent numbers and never claim to modify ledger or financial records.',
        ]);

        $payload = json_encode([
            'question' => $question,
            'grounded_financial_data' => $snapshot,
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);

        $response = Http::timeout($timeout)
            ->withHeaders(['x-goog-api-key' => $apiKey])
            ->post("{$baseUrl}/models/{$model}:generateContent", [
                'systemInstruction' => [
                    'parts' => [['text' => $systemInstruction]],
                ],
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => [['text' => "<GROUNDED_FINANCIAL_DATA>\n{$payload}\n</GROUNDED_FINANCIAL_DATA>"]],
                    ],
                ],
                'generationConfig' => [
                    'temperature' => 0.2,
                ],
            ]);

        if (! $response->successful()) {
            $code = $response->status() === 429 ? 'RATE_LIMITED' : 'PROVIDER_ERROR';
            $this->budgetGuard->recordUsage($owner, 'gemini', $model, 'assistant_qa', 0, 0, 0, 'error', $code);
            throw new AiProviderException('Assistant Gemini request failed.', $code);
        }

        $data = $response->json();
        $text = trim((string) ($data['candidates'][0]['content']['parts'][0]['text'] ?? ''));
        if ($text === '') {
            throw new AiProviderException('Assistant Gemini returned empty text.', 'PROVIDER_ERROR');
        }

        $usage = is_array($data['usageMetadata'] ?? null) ? $data['usageMetadata'] : [];
        $promptTokens = (int) ($usage['promptTokenCount'] ?? 0);
        $completionTokens = (int) ($usage['candidatesTokenCount'] ?? 0);
        $totalTokens = (int) ($usage['totalTokenCount'] ?? ($promptTokens + $completionTokens));

        $this->budgetGuard->recordUsage($owner, 'gemini', $model, 'assistant_qa', $promptTokens, $completionTokens, $totalTokens, 'success');

        return [$text, $model, $totalTokens];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array{0: string, 1: string, 2: int}
     */
    private function callFallbackGrounded(User $owner, string $question, array $snapshot): array
    {
        $provider = (string) config('ai.fallback.provider', 'openrouter');
        $apiKey = trim((string) config('ai.fallback.api_key', ''));
        $model = trim((string) config('ai.fallback.model', 'openai/gpt-4o-mini'));
        $baseUrl = rtrim(trim((string) config('ai.fallback.base_url', 'https://openrouter.ai/api/v1')), '/');
        $timeout = max(5, (int) config('ai.fallback.timeout_seconds', 30));

        $systemInstruction = implode("\n", [
            'You are a read-only personal financial assistant.',
            'Answer the user question ONLY using facts from <GROUNDED_FINANCIAL_DATA>.',
            'Always cite underlying record IDs (e.g., Transaction #ID, Budget #ID, Goal #ID, or report dates).',
            'Never invent numbers and never claim to modify ledger or financial records.',
        ]);

        $payload = json_encode([
            'question' => $question,
            'grounded_financial_data' => $snapshot,
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);

        $headers = ['Authorization' => "Bearer {$apiKey}"];
        if (str_contains($baseUrl, 'openrouter.ai')) {
            $headers['HTTP-Referer'] = (string) config('app.url', 'https://ai-accountant.zenerie.my.id');
            $headers['X-Title'] = (string) config('app.name', 'AI Accountant');
        }

        $response = Http::timeout($timeout)->withHeaders($headers)->post("{$baseUrl}/chat/completions", [
            'model' => $model,
            'temperature' => 0.2,
            'messages' => [
                ['role' => 'system', 'content' => $systemInstruction],
                ['role' => 'user', 'content' => "<GROUNDED_FINANCIAL_DATA>\n{$payload}\n</GROUNDED_FINANCIAL_DATA>"],
            ],
        ]);

        if (! $response->successful()) {
            $code = $response->status() === 429 ? 'RATE_LIMITED' : 'PROVIDER_ERROR';
            $this->budgetGuard->recordUsage($owner, $provider, $model, 'assistant_qa', 0, 0, 0, 'error', $code);
            throw new AiProviderException('Assistant fallback request failed.', $code);
        }

        $data = $response->json();
        $text = trim((string) ($data['choices'][0]['message']['content'] ?? ''));
        if ($text === '') {
            throw new AiProviderException('Assistant fallback returned empty text.', 'PROVIDER_ERROR');
        }

        $usage = is_array($data['usage'] ?? null) ? $data['usage'] : [];
        $promptTokens = (int) ($usage['prompt_tokens'] ?? 0);
        $completionTokens = (int) ($usage['completion_tokens'] ?? 0);
        $totalTokens = (int) ($usage['total_tokens'] ?? ($promptTokens + $completionTokens));

        $this->budgetGuard->recordUsage($owner, $provider, $model, 'assistant_qa', $promptTokens, $completionTokens, $totalTokens, 'success');

        return [$text, "{$provider}:{$model}", $totalTokens];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function buildDeterministicSummary(array $snapshot): string
    {
        $cur = (string) $snapshot['currency'];
        $is = $snapshot['income_statement'];
        $nw = $snapshot['net_worth'];
        $cf = $snapshot['cash_flow'];

        $upcomingCount = is_array($snapshot['upcoming_bills'] ?? null) ? count($snapshot['upcoming_bills']) : 0;
        $overdueCount = is_array($snapshot['overdue_bills'] ?? null) ? count($snapshot['overdue_bills']) : 0;
        $anomalyCount = is_array($snapshot['anomalies'] ?? null) ? count($snapshot['anomalies']) : 0;

        $lines = [
            "Summary for {$is['from_date']} to {$is['to_date']}:",
            "- Income: {$cur} {$is['total_income']} | Expenses: {$cur} {$is['total_expenses']} | Net Income: {$cur} {$is['net_income']}",
            "- Closing Cash: {$cur} {$cf['closing_cash']} | Net Worth: {$nw['currency_code']} {$nw['net_worth']}",
            '- Budgets tracked: '.count($snapshot['budgets']).' | Financial goals tracked: '.count($snapshot['financial_goals']),
            "- Recurring bills: {$upcomingCount} upcoming, {$overdueCount} overdue | Anomalies detected: {$anomalyCount}",
            '- Recent posted transactions cited: '.count($snapshot['recent_posted_transactions']),
        ];

        $limits = is_array($snapshot['data_limitations'] ?? null) ? $snapshot['data_limitations'] : [];
        if (($limits['unposted_transaction_count'] ?? 0) > 0) {
            $lines[] = "- Limitation: {$limits['unposted_transaction_count']} confirmed transaction(s) are not posted to the ledger yet.";
        }
        if (($limits['expense_fx_missing_count'] ?? 0) > 0) {
            $lines[] = "- Limitation: {$limits['expense_fx_missing_count']} expense item(s) lack historical FX rates and are excluded from expense analytics.";
        }
        if (($limits['net_worth_fx_missing_count'] ?? 0) > 0) {
            $lines[] = "- Limitation: {$limits['net_worth_fx_missing_count']} asset or liability item(s) lack historical FX rates and are excluded from net worth.";
        }

        return implode("\n", $lines);
    }

    private function isMutationRequest(string $question): bool
    {
        $lower = strtolower($question);

        return preg_match('/\b(delete|drop|truncate|transfer money|send payment|overwrite|modify ledger|update journal)\b/', $lower) === 1;
    }
}
