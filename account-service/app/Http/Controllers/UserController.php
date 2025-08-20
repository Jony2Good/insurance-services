<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserUpdateRequest;
use App\Models\User;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Tymon\JWTAuth\Facades\JWTAuth;

class UserController extends Controller
{
    public function getUserIdFromJwt(Request $request): ?int
    {
        $authHeader = $request->header('Authorization');

        if (!$authHeader || !str_starts_with($authHeader, 'Bearer ')) {
            return null;
        }

        $token = substr($authHeader, 7);
        $payload = JWTAuth::setToken($token)->getPayload();

        return $payload->get('sub');
    }

    public function me(Request $request)
    {
        $userId = $this->getUserIdFromJwt($request);
        $user = $user = User::with(['docs', 'driverLicense'])->findOrFail($userId);
        
        return response()->json([
            'message' => 'Данные пользователя',
            'user' => new UserResource($user)
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UserUpdateRequest $request)
    {
        $userId = $this->getUserIdFromJwt($request);
        $validated = $request->validated();

        $user = User::findOrFail($userId);

        $user->update([
            'name' => $validated['user_data']['name'],
            'birth_date' => $validated['user_data']['birth_date'],
        ]);

        $user->docs()->delete();
        $user->driverLisense()->delete();

        $user->docs()->create($validated['passport']);
        $user->driverLisense()->create($validated['driver_license']);

        $user->load(['docs', 'driverLicense']);

        return response()->json([
            'message' => 'Данные пользователя изменены',
            'user' => new UserResource($user)
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy()
    {
        $user = User::findOrFail(auth()->id());
        $user->delete();

        return response()->json([
            'message' => 'Пользователь успешно удален',
            'user' => new UserResource($user)
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
