<?php

namespace VentureDrake\LaravelCrm\Http\Controllers\Api\V2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use VentureDrake\LaravelCrm\Models\Approval;
use VentureDrake\LaravelCrm\Services\ApprovalService;

/**
 * Persetujuan diskon. scope: pending (menunggu keputusan saya, default) | mine (yang saya ajukan) | all (semua status, untuk approver).
 */
class ApprovalController extends ApiController
{
    public function __construct(private ApprovalService $approvals)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $scope = $request->input('scope', 'pending');

        $query = Approval::query()->with(['rule', 'requester', 'decider', 'approvable'])->orderByDesc('id')->limit(100);

        if ($scope === 'mine') {
            $query->where('requested_by', $user->id);
        } elseif ($scope === 'pending') {
            $query->where('status', 'pending');
        }

        $items = $query->get();

        if ($scope === 'pending') {
            $items = $items->filter(fn (Approval $a) => $this->approvals->canDecide($a, $user))->values();
        } elseif ($scope === 'all') {
            $items = $items->filter(fn (Approval $a) => $a->requested_by === $user->id || ($a->rule && in_array((int) $user->id, $this->approvals->approverIds($a->rule), true)))->values();
        }

        return response()->json(['data' => $items->map(fn (Approval $a) => $this->row($a, $user))->values()]);
    }

    // GET approvals/count -> badge
    public function count(Request $request): JsonResponse
    {
        $user = $request->user();

        $n = Approval::where('status', 'pending')->with('rule')->get()->filter(fn ($a) => $this->approvals->canDecide($a, $user))->count();

        return response()->json(['data' => ['pending' => $n]]);
    }

    public function approve(Request $request, Approval $approval): JsonResponse
    {
        return $this->decide($request, $approval, true);
    }

    public function reject(Request $request, Approval $approval): JsonResponse
    {
        return $this->decide($request, $approval, false);
    }

    private function decide(Request $request, Approval $approval, bool $approve): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        try {
            $this->approvals->decide($approval, $request->user(), $approve, $data['note'] ?? null);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json(['data' => $this->row($approval->fresh(['rule', 'requester', 'decider', 'approvable']), $request->user())]);
    }

    private function row(Approval $a, $user): array
    {
        $doc = $a->approvable;
        $type = $doc ? $this->approvals->typeOf($doc) : null;

        return [
            'id' => $a->external_id,
            'status' => $a->status,
            'document_type' => $type,
            'document_id' => $doc?->external_id,
            'document_label' => $doc ? strtoupper((string) $type).' '.($doc->quote_id ?? $doc->order_id ?? $doc->invoice_id ?? '') : null,
            'action' => $a->action,
            'discount_percent' => (float) $a->discount_percent,
            'threshold_percent' => $a->rule ? (float) $a->rule->threshold_percent : null,
            'discount' => round($a->discount_amount / 100, 2),
            'subtotal' => round($a->subtotal / 100, 2),
            'requested_by' => $a->requester?->name,
            'requested_at' => $a->created_at?->toIso8601String(),
            'decided_by' => $a->decider?->name,
            'decided_at' => $a->decided_at?->toIso8601String(),
            'decision_note' => $a->decision_note,
            'can_decide' => $this->approvals->canDecide($a, $user),
        ];
    }
}
