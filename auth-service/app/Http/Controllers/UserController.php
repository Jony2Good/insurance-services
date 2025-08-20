<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserUpdateRequest;
use App\Models\User;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Tymon\JWTAuth\Facades\JWTAuth;
use App\Http\Resources\UserVehicleResource;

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

        $user = User::with(['docs', 'driverLicense'])->findOrFail($userId);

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
        $validated = $request->all();

        $user = User::findOrFail($userId);

        $user->update([
            'name' => $validated['user_data']['name'],
            'birth_date' => $validated['user_data']['birth_date'],
        ]);

        \Log::info("логи", [1 => $request->all()]);

        $user->docs()->delete();
        $user->driverLicense()->delete();

        $user->docs()->create($validated['passport']);
        $user->driverLicense()->create($validated['driver_license']);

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

    public function createAuto(Request $request)
    {
        $userId = $this->getUserIdFromJwt($request);

        $validated = $request->all();

        $user = User::findOrFail($userId);

        \Log::info("UserVehicle", [1 => $request->all()]);

        $user->vehicle()->delete();

        $user->vehicle()->create($validated['vehicle']);

        $user->load(['vehicle']);

        return response()->json([
            'message' => 'Данные пользователя изменены',
            'user' => new UserVehicleResource($user)
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function createBalance(Request $request)
    {
        $userId = $this->getUserIdFromJwt($request);

        $validated = $request->validate([
            'balance' => 'required'
        ]);;

        $user = User::findOrFail($userId);        

        $user->update([
            'balance' => (int)$user->balance + (int)$validated['balance']['balance']
        ]);

        $user->refresh();

        return response()->json([
            'message' => 'Данные пользователя изменены',
            'user' => new UserResource($user)
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
