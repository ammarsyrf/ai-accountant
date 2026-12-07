<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

final class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success([
            'status' => 'ok',
            'milestone' => 'M14',
            'currency' => (string) config('accountant.base_currency', 'IDR'),
            'timezone' => (string) config('app.timezone', 'UTC'),
        ]);
    }
}
