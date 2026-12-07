<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Identity\Models\AuditLog;
use App\Http\Controllers\Controller;
use App\Http\Resources\Identity\AuditLogResource;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class FoundationStatusController extends Controller
{
    public function __invoke(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $recentAuditLogs = AuditLog::query()
            ->forOwner($user)
            ->latest('id')
            ->limit(5)
            ->get();

        return Inertia::render('Foundation/Status', [
            'appName' => (string) config('app.name', 'AI Accountant'),
            'milestone' => 'M14 V1 Release Candidate',
            'baseCurrency' => (string) config('accountant.base_currency', 'IDR'),
            'storageTimezone' => (string) config('app.timezone', 'UTC'),
            'displayTimezone' => (string) ($user->timezone ?? config('accountant.display_timezone', 'Asia/Jakarta')),
            'queueDriver' => (string) config('queue.default', 'database'),
            'aiEnabled' => (bool) config('accountant.ai_enabled', false),
            'recentAuditLogs' => AuditLogResource::collection($recentAuditLogs)->resolve($request),
        ]);
    }
}
