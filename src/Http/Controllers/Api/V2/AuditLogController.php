<?php

namespace VentureDrake\LaravelCrm\Http\Controllers\Api\V2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use VentureDrake\LaravelCrm\Models\AuditLog;

/** Riwayat perubahan sebuah record: GET audit-logs?type=invoice&id={external_id} */
class AuditLogController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'type' => ['required', 'in:'.implode(',', array_keys(AuditLog::TYPES))],
            'id' => ['required', 'string'],
        ]);

        $class = AuditLog::TYPES[$request->input('type')];
        $subject = $class::where('external_id', $request->input('id'))->firstOrFail();

        $this->authorize('view', $subject);

        $page = AuditLog::query()
            ->where('auditable_type', $subject->getMorphClass())
            ->where('auditable_id', $subject->getKey())
            ->with('user')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return response()->json([
            'data' => $page->getCollection()->map(fn (AuditLog $l) => [
                'id' => $l->id,
                'event' => $l->event,
                'by' => $l->user?->name ?? 'Sistem',
                'at' => $l->created_at?->toIso8601String(),
                'changes' => collect($l->changes ?? [])->map(fn ($pair, $field) => [
                    'field' => $field,
                    'old' => $pair[0] ?? null,
                    'new' => $pair[1] ?? null,
                ])->values(),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
