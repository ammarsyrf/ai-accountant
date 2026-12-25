<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Integrations;

use App\Domains\Integrations\Enums\ConnectionStatus;
use App\Domains\Integrations\Enums\SyncRunStatus;
use App\Domains\Integrations\Jobs\SyncConnectedAccountJob;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Domains\Integrations\Models\SyncRun;
use App\Domains\Integrations\Services\IntegrationService;
use App\Http\Controllers\Controller;
use App\Http\Resources\Integrations\ConnectedAccountResource;
use App\Http\Resources\Integrations\SyncRunResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class IntegrationWorkspaceController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $accounts = ConnectedAccount::query()
            ->forOwner($user)
            ->orderBy('provider')
            ->orderBy('display_name')
            ->get();

        $accountIds = $accounts->pluck('id')->all();
        $recentRuns = $accountIds === []
            ? collect()
            : SyncRun::query()->whereIn('connected_account_id', $accountIds)->latest('id')->limit(15)->get();

        return Inertia::render('Integrations/Index', [
            'integrations' => ConnectedAccountResource::collection($accounts)->resolve($request),
            'recentSyncRuns' => SyncRunResource::collection($recentRuns)->resolve($request),
            'providersConfigured' => [
                'gmail' => (string) config('services.gmail.client_id') !== '',
                'outlook' => (string) config('services.outlook.client_id') !== '',
            ],
        ]);
    }

    public function sync(
        Request $request,
        ConnectedAccount $connectedAccount,
        IntegrationService $service,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $connectedAccount);

        if ($connectedAccount->status !== ConnectionStatus::Active) {
            return back()->with('status', "Akun {$connectedAccount->display_name} belum aktif.");
        }

        $correlationId = $request->attributes->get('correlation_id');
        $syncRun = SyncRun::query()->create([
            'connected_account_id' => $connectedAccount->id,
            'status' => SyncRunStatus::Queued,
            'correlation_id' => is_string($correlationId) ? $correlationId : null,
        ]);

        // Run inline so manual sync finishes immediately on shared hosting without waiting for cron queue:work.
        SyncConnectedAccountJob::dispatchSync($syncRun->id);
        $syncRun->refresh();

        return back()->with(
            'status',
            $syncRun->status === SyncRunStatus::Completed
                ? "Sinkronisasi {$connectedAccount->display_name} selesai ({$syncRun->items_scanned} dipindai, {$syncRun->items_processed} baru)."
                : "Sinkronisasi {$connectedAccount->display_name} gagal: ".($syncRun->error_message ?? 'periksa log.'),
        );
    }

    public function disconnect(
        Request $request,
        ConnectedAccount $connectedAccount,
        IntegrationService $service,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('update', $connectedAccount);

        $service->disconnect($user, $connectedAccount, $request);

        return back()->with('status', "Disconnected {$connectedAccount->display_name}.");
    }
}
