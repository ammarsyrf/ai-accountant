<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Integrations;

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

        $service->queueSync($user, $connectedAccount, $request);

        return back()->with('status', "Sync queued for {$connectedAccount->display_name}.");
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
