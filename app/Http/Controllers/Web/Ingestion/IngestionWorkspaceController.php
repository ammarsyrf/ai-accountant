<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Ingestion;

use App\Domains\Ingestion\Models\IngestionEvent;
use App\Domains\Ingestion\Models\SourceMessage;
use App\Domains\Integrations\Models\ConnectedAccount;
use App\Http\Controllers\Controller;
use App\Http\Resources\Ingestion\IngestionEventResource;
use App\Http\Resources\Ingestion\SourceMessageResource;
use App\Http\Resources\Integrations\ConnectedAccountResource;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class IngestionWorkspaceController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $accounts = ConnectedAccount::query()
            ->forOwner($user)
            ->orderBy('provider')
            ->orderBy('display_name')
            ->get();

        $messages = SourceMessage::query()
            ->with('connectedAccount')
            ->whereHas('connectedAccount', fn ($q) => $q->where('user_id', $user->id))
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $events = IngestionEvent::query()
            ->forOwner($user)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return Inertia::render('Ingestion/Index', [
            'accounts' => ConnectedAccountResource::collection($accounts)->resolve($request),
            'messages' => SourceMessageResource::collection($messages)->resolve($request),
            'events' => IngestionEventResource::collection($events)->resolve($request),
        ]);
    }
}
