<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Accounting;

use App\Domains\Accounting\Services\FxRateService;
use App\Domains\Identity\Enums\UserRole;
use App\Domains\Identity\Services\AuditLogger;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class FxRateController extends Controller
{
    public function store(Request $request, FxRateService $fx, AuditLogger $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        // fx_rates is shared globally: allow in single-owner mode, otherwise require Admin/Superadmin.
        $isAdmin = in_array($user->role, [UserRole::Superadmin, UserRole::Admin], true);
        abort_unless($isAdmin || User::query()->count() <= 1, 403, 'Only administrators can update global FX rates.');

        $validated = $request->validate([
            'base_currency' => ['required', 'string', 'size:3'],
            'quote_currency' => ['required', 'string', 'size:3'],
            'rate' => ['required', 'numeric', 'gt:0'],
            'rate_date' => ['required', 'date_format:Y-m-d'],
            'source' => ['nullable', 'string', 'max:40'],
        ]);

        $fx->recordRate(
            $validated['base_currency'],
            $validated['quote_currency'],
            (string) $validated['rate'],
            $validated['rate_date'],
            $validated['source'] ?? 'manual',
        );

        $audit->record(
            action: 'fx_rate.recorded',
            actor: $user,
            newValues: [
                'base_currency' => strtoupper($validated['base_currency']),
                'quote_currency' => strtoupper($validated['quote_currency']),
                'rate' => (string) $validated['rate'],
                'rate_date' => $validated['rate_date'],
                'source' => $validated['source'] ?? 'manual',
            ],
            request: $request,
        );

        return back()->with('status', 'Kurs historis berhasil disimpan.');
    }

    public function preview(Request $request, FxRateService $fx): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'from' => ['required', 'string', 'size:3'],
            'to' => ['required', 'string', 'size:3'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $result = $fx->convert(
            (string) $validated['amount'],
            $validated['from'],
            $validated['to'],
            $validated['date'],
        );

        if ($result === null) {
            return response()->json([
                'available' => false,
                'message' => 'Kurs historis tidak tersedia untuk pasangan mata uang dan tanggal tersebut.',
            ], 200);
        }

        return response()->json([
            'available' => true,
            'data' => $result,
        ]);
    }
}
