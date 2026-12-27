<?php

namespace VentureDrake\LaravelCrm\Http\Controllers\Api\V2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use VentureDrake\LaravelCrm\Support\Realtime;

/** Konfigurasi & otorisasi channel realtime (WebSocket protokol Pusher). */
class RealtimeController extends ApiController
{
    // GET realtime/config
    public function config(Request $request): JsonResponse
    {
        $c = Realtime::clientConfig($request->getHost());

        return response()->json(['data' => $c ? ['enabled' => true] + $c : ['enabled' => false]]);
    }

    protected function authorizeChannel(Request $request): ?array
    {
        $request->validate(['socket_id' => ['required', 'string'], 'channel_name' => ['required', 'string']]);

        try {
            $result = Broadcast::auth($request);
        } catch (\Throwable $e) {
            return null;
        }

        if (is_string($result)) {
            $result = json_decode($result, true);
        } elseif ($result instanceof \Symfony\Component\HttpFoundation\Response) {
            $result = json_decode($result->getContent(), true);
        }

        return is_array($result) ? $result : null;
    }

    // POST realtime/auth  (mobile; respons dibungkus "data")
    public function auth(Request $request): JsonResponse
    {
        $r = $this->authorizeChannel($request);

        return $r ? response()->json(['data' => $r]) : response()->json(['message' => 'Tidak diizinkan.'], 403);
    }

    // POST tc/realtime/auth  (web; bentuk mentah yang diminta pusher-js)
    public function authRaw(Request $request): JsonResponse
    {
        $r = $this->authorizeChannel($request);

        return $r ? response()->json($r) : response()->json(['message' => 'Tidak diizinkan.'], 403);
    }
}
