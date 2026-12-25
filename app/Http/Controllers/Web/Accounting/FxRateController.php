<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Accounting;

use App\Domains\Accounting\Services\FxRateService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class FxRateController extends Controller
{
    public function store(Request $request, FxRateService $fx): RedirectResponse
    {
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
