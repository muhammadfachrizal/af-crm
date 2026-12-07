<?php

namespace VentureDrake\LaravelCrm\Http\Controllers\Api\V2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use VentureDrake\LaravelCrm\Models\Invoice;
use VentureDrake\LaravelCrm\Services\PaymentService;

/** Laporan piutang (aging). ?mine=1 = hanya invoice milik saya. */
class ReceivableController extends ApiController
{
    public function index(Request $request, PaymentService $payments): JsonResponse
    {
        $this->authorize('viewAny', Invoice::class);

        return response()->json(['data' => $payments->receivables(
            $request->boolean('mine') ? $request->user()->id : null,
            min(max((int) $request->input('limit', 200), 1), 500)
        )]);
    }
}
