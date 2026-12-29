<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TechnicianShift;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class TechnicianShiftController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function current(Request $request): JsonResponse
    {
        $shift = TechnicianShift::query()->where('user_id', $request->user()->id)->whereBetween('started_at', $this->todayRange())->latest('started_at')->first();

        return response()->json(['data' => $shift]);
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate(['signature' => ['required', 'string'], 'photo' => ['required', 'image', 'max:10240']]);
        $existing = TechnicianShift::query()->where('user_id', $request->user()->id)->whereBetween('started_at', $this->todayRange())->latest('started_at')->first();
        if ($existing !== null) {
            return response()->json(['data' => $existing]);
        }
        $path = $request->file('photo')->store('technician-shifts');
        $shift = TechnicianShift::query()->create(['user_id' => $request->user()->id, 'started_at' => now(), 'signature' => $data['signature'], 'presence_photo_path' => $path]);

        return response()->json(['data' => $shift], 201);
    }

    /** @return array{0: Carbon, 1: Carbon} Il giorno locale di oggi, in UTC. */
    private function todayRange(): array
    {
        $now = now()->toDisplayTimezone();

        return [$now->copy()->startOfDay()->utc(), $now->copy()->endOfDay()->utc()];
    }
}
