<?php

namespace VentureDrake\LaravelCrm\Http\Controllers\Api\V2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use VentureDrake\LaravelCrm\Models\CommissionEntry;
use VentureDrake\LaravelCrm\Models\CommissionPayout;
use VentureDrake\LaravelCrm\Services\CommissionService;

/** Komisi saya + peringkat performa. ?period=YYYY-MM (default bulan ini). */
class CommissionController extends ApiController
{
    public function __construct(private CommissionService $commissions)
    {
    }

    private function period(Request $request): string
    {
        $p = (string) $request->input('period', now()->format('Y-m'));

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p) ? $p : now()->format('Y-m');
    }

    // GET commissions/me
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $period = $this->period($request);

        $entries = CommissionEntry::where('user_id', $user->id)->where('period', $period)->with('invoice')->orderByDesc('id')->limit(100)->get();
        $payouts = CommissionPayout::where('user_id', $user->id)->orderByDesc('id')->limit(12)->get();

        return response()->json(['data' => [
            'summary' => $this->commissions->summary($user->id, $period),
            'entries' => $entries->map(fn (CommissionEntry $e) => [
                'id' => $e->external_id,
                'type' => $e->type,
                'note' => $e->note,
                'invoice' => $e->invoice?->invoice_id,
                'base' => round($e->base_amount / 100, 2),
                'rate' => $e->rate,
                'amount' => round($e->amount / 100, 2),
                'in_payout' => $e->commission_payout_id !== null,
                'at' => $e->created_at?->toIso8601String(),
            ])->values(),
            'payouts' => $payouts->map(fn (CommissionPayout $p) => [
                'id' => $p->external_id,
                'status' => $p->status,
                'total' => round($p->total / 100, 2),
                'period_to' => $p->period_to?->toDateString(),
                'paid_at' => $p->paid_at?->toIso8601String(),
                'reference' => $p->paid_reference,
            ])->values(),
        ]]);
    }

    // GET commissions/leaderboard
    public function leaderboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $manager = (bool) $user->can('edit crm settings');

        $rows = collect($this->commissions->leaderboard($this->period($request)))->map(function ($r) use ($user, $manager) {
            // Komisi orang lain hanya terlihat oleh pengelola.
            if (! $manager && (int) $r['user_id'] !== (int) $user->id) {
                unset($r['commission']);
            }

            $r['is_me'] = (int) $r['user_id'] === (int) $user->id;

            return $r;
        })->values();

        return response()->json(['data' => ['period' => $this->period($request), 'rows' => $rows]]);
    }
}
