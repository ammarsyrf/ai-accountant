<?php

declare(strict_types=1);

namespace App\Domains\Assistant\Services;

use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\AI\Exceptions\AiProviderException;
use App\Domains\AI\Services\AiBudgetGuard;
use App\Domains\Assistant\Models\AiConversation;
use App\Domains\Assistant\Models\AiMessage;
use App\Domains\Identity\Services\AuditLogger;
use App\Domains\Transactions\Enums\TransactionType;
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
        if ($command !== null) {
            Gate::forUser($owner)->authorize('create', Transaction::class);
            $transaction = $this->transactions->createManual($owner, [
                'transaction_type' => TransactionType::Expense,
                'transaction_date' => now($owner->timezone ?: 'Asia/Jakarta')->toDateString(),
                'description' => $command['description'],
                'amount' => $command['amount'],
                'auto_post' => false,
            ]);
            $answerText = 'Sudah dicatat: '.$transaction->description.' — Rp '.number_format((float) $transaction->amount, 0, ',', '.')
                .' pada '.$transaction->transaction_date->toDateString().'. Akun pembayaran belum dipilih; transaksi belum diposting ke buku besar.';
            $modelUsed = 'expense-command';
            $tokensUsed = 0;
            $grounded = ['citations' => []];
        } elseif (preg_match('/^(?:catat\s+)?(?:beli|jajan|bayar)\b/iu', $trimmedQuestion)) {
            $answerText = 'Belum bisa dicatat karena detailnya belum jelas. Coba satu transaksi dengan format: beli kopi 8k. Tanggal akan memakai hari ini.';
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

        $aiEnabled = (bool) config('ai.enabled', false)
            && (string) config('ai.gemini.api_key', '') !== '';

        if ($aiEnabled) {
            try {
                $this->budgetGuard->ensureWithinBudget($owner);

                return $this->callGeminiGrounded($owner, $question, $snapshot);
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
        ], JSON_THROW_ON_ERROR);

        $response = Http::timeout($timeout)->post("{$baseUrl}/models/{$model}:generateContent?key={$apiKey}", [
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
     */
    private function buildDeterministicSummary(array $snapshot): string
    {
        $cur = (string) $snapshot['currency'];
        $is = $snapshot['income_statement'];
        $nw = $snapshot['net_worth'];
        $cf = $snapshot['cash_flow'];

        $lines = [
            "Summary for {$is['from_date']} to {$is['to_date']}:",
            "- Income: {$cur} {$is['total_income']} | Expenses: {$cur} {$is['total_expenses']} | Net Income: {$cur} {$is['net_income']}",
            "- Closing Cash: {$cur} {$cf['closing_cash']} | Net Worth: {$nw['currency_code']} {$nw['net_worth']}",
            '- Budgets tracked: '.count($snapshot['budgets']).' | Financial goals tracked: '.count($snapshot['financial_goals']),
            '- Recent posted transactions cited: '.count($snapshot['recent_posted_transactions']),
        ];

        return implode("\n", $lines);
    }

    private function isMutationRequest(string $question): bool
    {
        $lower = strtolower($question);

        return preg_match('/\b(delete|drop|truncate|transfer money|send payment|overwrite|modify ledger|update journal)\b/', $lower) === 1;
    }
}
