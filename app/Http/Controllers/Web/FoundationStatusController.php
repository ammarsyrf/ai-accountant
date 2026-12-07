<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

final class FoundationStatusController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('Foundation/Status', [
            'appName' => (string) config('app.name', 'AI Accountant'),
            'milestone' => 'M0 Foundation',
            'baseCurrency' => (string) config('accountant.base_currency', 'IDR'),
            'storageTimezone' => (string) config('app.timezone', 'UTC'),
            'displayTimezone' => (string) config('accountant.display_timezone', 'Asia/Jakarta'),
            'queueDriver' => (string) config('queue.default', 'database'),
            'aiEnabled' => (bool) config('accountant.ai_enabled', false),
        ]);
    }
}
