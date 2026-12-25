<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Imports;

use App\Domains\Imports\Models\ImportBatch;
use App\Domains\Imports\Services\CsvImportService;
use App\Domains\Transactions\Models\FinancialAccount;
use App\Http\Controllers\Controller;
use App\Http\Resources\Imports\ImportBatchResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class ImportWorkspaceController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $batches = ImportBatch::query()
            ->with('rows')
            ->forOwner($user)
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $accounts = FinancialAccount::query()
            ->forOwner($user)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'currency_code', 'opening_balance']);

        return Inertia::render('Imports/Index', [
            'batches' => ImportBatchResource::collection($batches)->resolve($request),
            'accounts' => $accounts->map(fn (FinancialAccount $a): array => [
                'id' => $a->id,
                'name' => $a->name,
                'currency_code' => $a->currency_code,
                'opening_balance' => (string) $a->opening_balance,
            ])->values()->all(),
        ]);
    }

    public function store(Request $request, CsvImportService $imports): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('create', ImportBatch::class);

        $validated = $request->validate([
            'source_account_id' => ['nullable', 'integer'],
            'opening_balance_amount' => ['nullable', 'string', 'max:32'],
            'opening_balance_date' => ['nullable', 'date_format:Y-m-d'],
            'file' => ['required', 'file'],
        ]);

        $batch = $imports->createBatch(
            owner: $user,
            sourceAccountId: isset($validated['source_account_id']) && $validated['source_account_id'] !== '' ? (int) $validated['source_account_id'] : null,
            openingBalanceAmount: $validated['opening_balance_amount'] ?? null,
            openingBalanceDate: $validated['opening_balance_date'] ?? null,
            request: $request,
        );

        $imports->uploadCsv($user, $batch, $validated['file'], $request);

        return back()->with('status', 'File mutasi berhasil diunggah. Petakan kolom dan validasi baris.');
    }

    public function mapping(Request $request, ImportBatch $importBatch, CsvImportService $imports): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $importBatch);

        $validated = $request->validate([
            'date' => ['required', 'string', 'max:128'],
            'description' => ['required', 'string', 'max:128'],
            'amount' => ['required', 'string', 'max:128'],
            'type' => ['nullable', 'string', 'max:128'],
            'reference' => ['nullable', 'string', 'max:128'],
        ]);

        $imports->saveMapping($user, $importBatch, $validated, $request);
        $imports->validateBatch($user, $importBatch);

        return back()->with('status', 'Mapping saved and rows validated.');
    }

    public function commit(Request $request, ImportBatch $importBatch, CsvImportService $imports): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $importBatch);

        $imports->commitBatch($user, $importBatch, autoPost: false, request: $request);

        return back()->with('status', 'Valid rows committed idempotently.');
    }

    public function cancel(Request $request, ImportBatch $importBatch, CsvImportService $imports): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $importBatch);

        $imports->cancelBatch($user, $importBatch, $request);

        return back()->with('status', 'Import batch cancelled.');
    }
}
