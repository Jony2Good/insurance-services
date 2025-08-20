<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;
use Tymon\JWTAuth\Facades\JWTAuth;
use App\Models\Payment;
use App\Enums\BillingEventType;
use App\Service\RMQService2;
use App\Enums\PolicyStatuses;
use App\Service\CommunicationService;
use App\Service\StorageService;
use App\Service\NotificationService;

class PaymentController extends Controller
{
    public function payment(Request $request)
    {
        $validated = $request->validate([
            'number' => 'required',
            'request_key' => 'required'
        ]);

        $userId = $this->getUserIdFromJwt($request);

        $sagaId = Uuid::uuid4()->toString();

        $policyPayment = Payment::where('user_id', $userId)
            ->where('request_key', $validated['request_key'])
            ->with('saga')
            ->first();

        if ($policyPayment) {
            return response()->json([
                'error' => true,
                'message' => 'Указанный в запросе полис ранее обрабатывался',
                'policy_status' => $policyPayment->status,
            ], 502);
        };

        //Стартуем сагу, записываем данные в таблицу payment и связанную таблицу saga_payments
        $startPayment = Payment::create([
            'user_id' => $userId,
            'number' => $validated['number'],
            'request_key' => $validated['request_key'],
            'status' => PolicyStatuses::NEW->value
        ]);

        $startPayment->saga()->create([
            'saga_id' => $sagaId,
            'saga_event' => BillingEventType::SagaStart->value
        ]);

        //Проверка статуса договора, получение его стоимости
        $accountPayLoad = [
            'user_id' => $startPayment->user_id,
            'number' => $startPayment->number
        ];

        //Первый этап саги. Пишем сообщение для policy-service на получение стоимости полиса
        $policyResp = RMQService2::handle('policy_payment_request', $accountPayLoad, 5);

        if (empty($policyResp)) {

            $startPayment->update(['status' => PolicyStatuses::PAYMENT_ERROR->value]);

            $startPayment->saga()->create(['saga_id' => $sagaId, 'status' => BillingEventType::SagaFailed->value]);

            CommunicationService::handle($accountPayLoad, 'UserPolicyFailed', 'user.policy');            

            return response()->json([
                'error' => true,
                'message' => 'Системная ошибка в policy-service',
                'policy_status' => PolicyStatuses::PAYMENT_ERROR->value
            ], 502);
        }

        if (isset($policyResp['error']) && $policyResp['error'] === true) {

            $startPayment->update(['status' => $policyResp['policy_status'] ?? PolicyStatuses::ERROR->value]);

            $startPayment->saga()->create(['saga_id' => $sagaId, 'status' => BillingEventType::PolicyCalcFailed->value]);

            CommunicationService::handle($accountPayLoad, 'UserPolicyFailed', 'user.policy');

            return response()->json([
                'error' => true,
                'message' => $policyResp['message'] ?? null,
                'policy_status' => $policyResp['policy_status'] ?? PolicyStatuses::ERROR->value
            ], 502);
        }

        //Второй этап саги. Пишем в account-service на списание средств с виртуального счета
        $startPayment->update([
            'price' => $policyResp['price'],
            'status' => PolicyStatuses::CALCED_SUCCESS->value
        ]);

        $startPayment->saga()->create(['saga_id' => $sagaId, 'status' => BillingEventType::PolicyCalcSuccess->value]);

        //Публикуем сообщение

        $reqBody = [
            'user_id' => $startPayment->user_id,
            'number' => $startPayment->number,
            'price' => $policyResp['price'],
        ];

        $accountResp = RMQService2::handle('account_payment_request', $reqBody, 5);

        if (empty($accountResp)) {
            $startPayment->update(['status' => PolicyStatuses::PAYMENT_ERROR->value]);

            $startPayment->saga()->create(['saga_id' => $sagaId, 'status' => BillingEventType::SagaFailed->value]);

            CommunicationService::handle($accountPayLoad, 'UserPolicyFailed', 'user.policy');

            return response()->json([
                'error' => true,
                'message' => 'Системная ошибка в account-service',
                'policy_status' => PolicyStatuses::PAYMENT_ERROR->value
            ], 502);
        }

        if (isset($accountResp['error']) && $accountResp['error'] === true) {

            $startPayment->update(['status' => $accountResp['policy_status'] ?? PolicyStatuses::ERROR->value]);

            $startPayment->saga()->create(['saga_id' => $sagaId, 'status' => BillingEventType::InsufficientFunds->value]);


            CommunicationService::handle($accountPayLoad, 'UserPolicyFailed', 'user.policy');

            NotificationService::notificationMessage([
                'user_id' => $startPayment->user_id,
                'order_id' => $startPayment->number,
                'error' => true,
                'message' => $accountResp['message'] ?? null
            ]);

            return response()->json([
                'error' => true,
                'message' => $accountResp['message'] ?? null,
                'policy_status' => $accountResp['policy_status'] ?? PolicyStatuses::ERROR->value
            ], 502);
        }

        $startPayment->saga()->create(['saga_id' => $sagaId, 'status' => BillingEventType::MoneyDebited->value]);

        //Формируем исскуственную ошибку для тестирования саги
        $lastPayment = Payment::latest('id')->first();

        //Условно направляем каждый второй запрос в НСИС который падает с ошибкой
        $status = $lastPayment && $lastPayment->status === PolicyStatuses::PAYMENT_SUCCESS->value
            ? PolicyStatuses::NSIS_ERROR->value
            : PolicyStatuses::PAYMENT_SUCCESS->value;

        $isFailed = $status === PolicyStatuses::NSIS_ERROR->value;

        $startPayment->update(['status' => $status]);

        //Если ошибка - возвращаем деньги в account-service, изменяем статус саги
        if ($isFailed) {
            $startPayment->saga()->create(['saga_id' => $sagaId, 'status' => BillingEventType::NSIS_FAILED->value]);

            CommunicationService::handle($accountPayLoad, 'UserPolicyFailed', 'user.policy');

            CommunicationService::handle($reqBody, 'UserMoneyRefaund', 'user.account'); 
            
            NotificationService::notificationMessage([
                'user_id' => $startPayment->user_id,
                'order_id' => $startPayment->number,
                'error' => false,
                'message' => 'Ошибка в оформлении полиса, средства возвращены на виртуальный счет'
            ]);

            return response()->json([
                'error' => true,
                'message' => 'Ошибка при взаимодействии с Национальной страховой системой',
                'policy_status' => PolicyStatuses::NSIS_ERROR->value
            ], 502);
        }

        //Если успех расчета в НСИС 
        //1.Отправляем сообщение для storage-service для того, чтобы сделать pdf file полиса 
        //2.Завершаем сагу 
        //3. Отправляем ответ   
        if ($startPayment->status === PolicyStatuses::PAYMENT_SUCCESS->value) {
            $payload = [
                'user_id' => $startPayment->user_id,
                'number' => $startPayment->number
            ];            

            CommunicationService::handle($accountPayLoad, 'UserPolicyCompleted', 'user.policy');

            $startPayment->saga()->create(['saga_id' => $sagaId, 'status' => BillingEventType::SagaCompleted->value]);

            NotificationService::notificationMessage([
                'user_id' => $startPayment->user_id,
                'order_id' => $startPayment->number,
                'error' => false,
                'message' => 'Полис оплачен и активирован'
            ]);
            
            StorageService::handle($payload);

            return response()->json([
                'error' => false,
                'message' => 'Полис оплачен и активирован',
                'policy_status' => PolicyStatuses::COMPLETED->value
            ], 200);
        }
    }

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
}
