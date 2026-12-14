<?php

namespace VentureDrake\LaravelCrm\Http\Controllers\Api\V2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use VentureDrake\LaravelCrm\Models\TeamCall;
use VentureDrake\LaravelCrm\Services\CallService;

/** Panggilan suara antar pengguna: sinyal WebRTC. Dipakai mobile (API) dan web (sesi). */
class CallController extends ApiController
{
    public function __construct(private CallService $calls)
    {
    }

    private function fail(\DomainException $e, int $code = 422): JsonResponse
    {
        return response()->json(['message' => $e->getMessage()], $code);
    }

    // GET calls/ice
    public function ice(Request $request): JsonResponse
    {
        return response()->json(['data' => ['ice_servers' => $this->calls->iceServers($request->user()->id)]]);
    }

    // POST calls {user_id}
    public function start(Request $request): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer']]);

        try {
            $call = $this->calls->start($request->user()->id, (int) $data['user_id']);
        } catch (\DomainException $e) {
            return $this->fail($e);
        }

        return response()->json(['data' => ['id' => $call->external_id, 'status' => $call->status, 'callee_id' => $call->callee_id]], 201);
    }

    // GET calls/poll?call_id=&after_id=
    public function poll(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->calls->poll(
            $request->user()->id,
            $request->filled('call_id') ? (string) $request->input('call_id') : null,
            (int) $request->input('after_id', 0)
        )]);
    }

    public function accept(Request $request, TeamCall $call): JsonResponse
    {
        try {
            $this->calls->accept($call, $request->user()->id);
        } catch (\DomainException $e) {
            return $this->fail($e, 409);
        }

        return response()->json(['data' => ['id' => $call->external_id, 'status' => $call->status]]);
    }

    public function decline(Request $request, TeamCall $call): JsonResponse
    {
        try {
            $this->calls->decline($call, $request->user()->id);
        } catch (\DomainException $e) {
            return $this->fail($e, 409);
        }

        return response()->json(['data' => ['id' => $call->external_id, 'status' => $call->status]]);
    }

    public function end(Request $request, TeamCall $call): JsonResponse
    {
        $this->calls->end($call, $request->user()->id);

        return response()->json(['data' => ['id' => $call->external_id, 'status' => $call->fresh()->status]]);
    }

    // POST calls/{call}/signal {type: offer|answer|ice, payload}
    public function signal(Request $request, TeamCall $call): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:offer,answer,ice'],
            'payload' => ['required', 'string', 'max:30000'],
        ]);

        try {
            $s = $this->calls->signal($call, $request->user()->id, $data['type'], $data['payload']);
        } catch (\DomainException $e) {
            return $this->fail($e, 409);
        }

        return response()->json(['data' => ['id' => $s->id]], 201);
    }
}
