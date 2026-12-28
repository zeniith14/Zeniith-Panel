<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MobileAccessToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TechnicianAuthenticationController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string'], 'device_name' => ['required', 'string', 'max:120']]);
        $user = User::query()->where('email', $data['email'])->first();
        abort_unless($user !== null && Hash::check($data['password'], $user->password), 422, 'Credenziali non valide.');
        $plainTextToken = Str::random(80);
        MobileAccessToken::query()->create(['user_id' => $user->id, 'token_hash' => hash('sha256', $plainTextToken), 'device_name' => $data['device_name'], 'last_used_at' => now(), 'expires_at' => now()->addDays(30)]);

        return response()->json(['token' => $plainTextToken, 'user' => ['id' => $user->id, 'name' => $user->name]]);
    }
}
