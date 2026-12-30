<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Transactions;

use App\Domains\Transactions\Enums\FinancialAccountType;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Category;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\FinancialAccountService;
use App\Domains\Transactions\Services\TransactionBootstrapper;
use App\Domains\Transactions\Services\TransactionPostingService;
use App\Domains\Transactions\Services\TransactionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transactions\ReverseTransactionRequest;
use App\Http\Requests\Transactions\StoreFinancialAccountRequest;
use App\Http\Requests\Transactions\StoreTransactionRequest;
use App\Http\Resources\Transactions\CategoryResource;
use App\Http\Resources\Transactions\FinancialAccountResource;
use App\Http\Resources\Transactions\TransactionResource;
use App\Models\User;
use App\Support\Security\SensitiveDataRedactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class TransactionWorkspaceController extends Controller
{
    public function index(Request $request, TransactionBootstrapper $bootstrapper): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (! Category::query()->forOwner($user)->exists()) {
            $bootstrapper->bootstrapOwner($user);
        }

        $accounts = FinancialAccount::query()
            ->forOwner($user)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $categories = Category::query()
            ->forOwner($user)
            ->orderBy('category_type')
            ->orderBy('name')
            ->get();

        $transactionsPaginator = Transaction::query()
            ->forOwner($user)
            ->with(['financialAccount', 'destinationFinancialAccount', 'category', 'merchant', 'sources.extractionItem.extractionResult', 'journalEntries'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return Inertia::render('Transactions/Index', [
            'financialAccounts' => FinancialAccountResource::collection($accounts)->resolve($request),
            'categories' => CategoryResource::collection($categories)->resolve($request),
            'transactions' => TransactionResource::collection($transactionsPaginator->items())->resolve($request),
            'pagination' => [
                'current_page' => $transactionsPaginator->currentPage(),
                'last_page' => $transactionsPaginator->lastPage(),
                'per_page' => $transactionsPaginator->perPage(),
                'total' => $transactionsPaginator->total(),
                'from' => $transactionsPaginator->firstItem(),
                'to' => $transactionsPaginator->lastItem(),
            ],
            'accountTypes' => array_map(
                static fn (FinancialAccountType $t): string => $t->value,
                FinancialAccountType::cases(),
            ),
            'transactionTypes' => array_map(
                static fn (TransactionType $t): string => $t->value,
                TransactionType::cases(),
            ),
            'todayUtc' => now()->utc()->toDateString(),
        ]);
    }

    public function storeAccount(StoreFinancialAccountRequest $request, FinancialAccountService $service): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $account = $service->create($user, [
            'name' => $validated['name'],
            'account_type' => FinancialAccountType::from($validated['account_type']),
            'institution' => $validated['institution'] ?? null,
            'account_number' => $validated['account_number'] ?? null,
            'opening_balance' => isset($validated['opening_balance']) ? (string) $validated['opening_balance'] : null,
            'opening_balance_date' => $validated['opening_balance_date'] ?? null,
        ]);

        return back()->with('status', "Account {$account->name} created.");
    }

    public function updateAccount(Request $request, FinancialAccount $financialAccount): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($financialAccount->isOwnedBy($user), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'institution' => ['nullable', 'string', 'max:120'],
            'account_number' => ['nullable', 'string', 'max:64'],
        ]);

        $financialAccount->name = trim($validated['name']);
        $financialAccount->institution = isset($validated['institution']) && trim((string) $validated['institution']) !== ''
            ? trim((string) $validated['institution'])
            : null;

        if (array_key_exists('account_number', $validated) && trim((string) ($validated['account_number'] ?? '')) !== '') {
            $financialAccount->account_number_masked = SensitiveDataRedactor::maskAccountNumber((string) $validated['account_number']);
        }

        $financialAccount->save();

        return back()->with('status', 'Rekening berhasil diperbarui.');
    }

    public function destroyAccount(Request $request, FinancialAccount $financialAccount, FinancialAccountService $service): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($financialAccount->isOwnedBy($user), 403);

        $outcome = $service->remove($user, $financialAccount);

        return back()->with(
            'status',
            $outcome === 'deleted'
                ? 'Rekening berhasil dihapus.'
                : 'Rekening dinonaktifkan (riwayat transaksi & jurnal tetap tersimpan).',
        );
    }

    public function storeTransaction(StoreTransactionRequest $request, TransactionService $service): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $service->createManual($user, [
            'transaction_type' => TransactionType::from($validated['transaction_type']),
            'transaction_date' => $validated['transaction_date'],
            'description' => $validated['description'],
            'amount' => (string) $validated['amount'],
            'financial_account_id' => (int) $validated['financial_account_id'],
            'destination_financial_account_id' => isset($validated['destination_financial_account_id'])
                ? (int) $validated['destination_financial_account_id']
                : null,
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'merchant_name' => $validated['merchant_name'] ?? null,
            'external_reference' => $validated['external_reference'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'auto_post' => (bool) ($validated['auto_post'] ?? false),
        ]);

        return back()->with('status', 'Transaction recorded.');
    }

    public function updateTransaction(
        Request $request,
        Transaction $transaction,
        TransactionService $transactions,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $transaction);

        $validated = $request->validate([
            'transaction_date' => ['sometimes', 'date'],
            'amount' => ['sometimes', 'numeric', 'gt:0'],
            'description' => ['nullable', 'string', 'max:255'],
            'financial_account_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'external_reference' => ['nullable', 'string', 'max:191'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $transactions->updateUnposted($user, $transaction, $validated);
        } catch (\Throwable $e) {
            return back()->withErrors(['transaction' => $e->getMessage()]);
        }

        return back()->with('status', 'Transaksi berhasil diperbarui.');
    }

    public function postTransaction(
        Request $request,
        Transaction $transaction,
        TransactionPostingService $postingService,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('post', $transaction);

        $postingService->post($user, $transaction);

        return back()->with('status', 'Transaction posted to ledger.');
    }

    public function reverseTransaction(
        ReverseTransactionRequest $request,
        Transaction $transaction,
        TransactionPostingService $postingService,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $postingService->reverse($user, $transaction, $request->string('reason')->toString());

        return back()->with('status', 'Transaction reversed.');
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        $filename = 'transaksi-'.now($user->timezone ?: 'Asia/Jakarta')->format('Y-m-d').'.csv';

        return response()->streamDownload(static function () use ($user): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fputcsv($out, ['date', 'type', 'status', 'description', 'merchant', 'category', 'account', 'currency', 'amount', 'reference']);

            $safeCell = static function (?string $value): string {
                $str = (string) ($value ?? '');
                if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                    return "'".$str;
                }

                return $str;
            };

            Transaction::query()
                ->with(['merchant', 'category', 'financialAccount'])
                ->forOwner($user)
                ->orderByDesc('transaction_date')
                ->orderByDesc('id')
                ->chunk(200, static function ($rows) use ($out, $safeCell): void {
                    foreach ($rows as $txn) {
                        fputcsv($out, [
                            $txn->transaction_date?->toDateString() ?? '',
                            $txn->transaction_type->value,
                            $txn->status->value,
                            $safeCell($txn->description),
                            $safeCell($txn->merchant?->name),
                            $safeCell($txn->category?->name),
                            $safeCell($txn->financialAccount?->name),
                            $txn->currency_code,
                            (string) $txn->amount,
                            $safeCell($txn->external_reference),
                        ]);
                    }
                });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
