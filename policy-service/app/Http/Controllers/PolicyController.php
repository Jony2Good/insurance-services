<?php

namespace App\Http\Controllers;

use App\Enums\PolicyStatuses;
use Illuminate\Http\Request;
use Tymon\JWTAuth\Facades\JWTAuth;
use App\Models\OsagoPolicy;
use App\Services\RMQService;

class PolicyController extends Controller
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

    public function calc(Request $request)
    {
        $userId = $this->getUserIdFromJwt($request);

        $validated = $request->validate([
            'contractType' => 'required',
            'startTime' => 'required',
            'startDate' => 'required',
            'endDate' => 'required',
        ]);

        $policy = OsagoPolicy::updateOrCreate(
            ['user_id' => $userId],
            ['condition' => $validated]
        );

        $accountPayload = [
            'user_id' => $userId,
        ];

        $accountResp = RMQService::handle('account_request', $accountPayload, 10);


        if (empty($accountResp)) {
            $policy->update(['status' => PolicyStatuses::ERROR->value]);

            return response()->json([
                'error' => true,
                'message' => 'Системная ошибка в account-service'
            ], 502);
        }

        if (isset($accountResp['error']) && $accountResp['error'] === true) {

            $policy->update(['status' => $accountResp['policy_status'] ?? PolicyStatuses::ERROR->value]);

            return response()->json([
                'error' => true,
                'message' => $accountResp['message'] ?? null,
                'policy_status' => $accountResp['policy_status'] ?? PolicyStatuses::ERROR->value
            ], 502);
        }

        $policy->update([
            'docs' => $accountResp['docs'],
            'license' => $accountResp['driver_license'],
            'vehicle' => $accountResp['vehicle']
        ]);

        $calcPayload = [
            'user_id' => $userId,
            'vehicle' => $accountResp['vehicle'],
            'policy' => $policy->toArray()
        ];

        $calcResp = RMQService::handle('calc_request', $calcPayload, 12);

        \Log::info("Ответ из calc-service", ['answer' => $calcResp]);

        if (empty($calcResp)) {
            $policy->update(['status' => PolicyStatuses::ERROR->value]);

            return response()->json([
                'error' => true,
                'message' => 'Системная ошибка в calc-service',
                'policy_status' => $calcResp['policy_status'] ?? PolicyStatuses::ERROR->value
            ], 502);
        }

        if (isset($calcResp['error']) && $calcResp['error'] === true) {

            $policy->update(['status' => $calcResp['policy_status'] ?? PolicyStatuses::ERROR->value]);

            return response()->json([
                'error' => true,
                'message' => $calcResp['message'] ?? null,
                'policy_status' => $calcResp['policy_status'] ?? PolicyStatuses::ERROR->value
            ], 502);
        }

        $policy->update([
            'price' => $calcResp['price'] ?? null,
            'number' => $calcResp['number'] ?? null,
            'status' => $calcResp['policy_status'] ?? PolicyStatuses::CALCED_SUCCESS->value,
        ]);

        return response()->json([
            'user_id' => $userId,
            'price' => $policy->price,
            'number' => $policy->number,
            'policy' => $policy->toArray()
        ]);
    }

    public function index(Request $request)
    {
        $userId = $this->getUserIdFromJwt($request);

        $policy = OsagoPolicy::where('user_id', $userId)->get();

        return response()->json($policy->toArray());
    }
}
