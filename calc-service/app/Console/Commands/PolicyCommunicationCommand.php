<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use App\Models\Calc;
use App\Enums\PolicyStatuses;
use App\Services\RMQService;
use Exception;

class PolicyCommunicationCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:policy-event';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Слушает очередь сообщений от policy-service';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $connection = new AMQPStreamConnection(
            config('queue.connections.rabbitmq.hosts.0.host'),
            config('queue.connections.rabbitmq.hosts.0.port'),
            config('queue.connections.rabbitmq.hosts.0.user'),
            config('queue.connections.rabbitmq.hosts.0.password')
        );

        $channel = $connection->channel();
        $channel->queue_declare('calc_request', false, true, false, false);
        $channel->basic_qos(0, 1, null);

        $channel->basic_consume('calc_request', '', false, false, false, false, function ($req) use ($channel) {
            try {
                $body = json_decode($req->body, true);

                if (!$body) {
                    throw new Exception('Некорректный запрос из ploicy-service');
                }

                $userId = !empty($body['user_id']) ? $body['user_id'] : null;
                $vehicle = !empty($body['vehicle']) ? $body['vehicle'] : null;
                $policy = !empty($body['policy']) ? $body['policy'] : null;

                if (!$userId || !$vehicle) {
                    throw new Exception('Отсутствуют данные клиента или авто');
                }                

                $calc = Calc::updateOrCreate(
                    [
                        'user_id' => $userId,
                    ],
                    [
                        'policy' =>  $policy,
                        'status' => PolicyStatuses::AUTO_UNDER_INSPECTION->value
                    ]
                );

                $verifyPayload = [
                    'user_id' => $body['user_id'],
                    'vin' => $vehicle['vin']                   
                ];

                $answerVerify = RMQService::handle('verify_request', $verifyPayload, 8);

                \Log::info('Ответ из verify-service', ['reply' => print_r($answerVerify, true)]);

                if (empty($answerVerify)) {
                    $calc->update(
                        [
                            'status' => PolicyStatuses::ERROR->value
                        ]
                    );

                    throw new Exception('Ошибка в ответе сервиса проверки авто');
                };

                if (isset($answerVerify['error']) && $answerVerify['error'] === true) {

                    $calc->update(
                        [
                            'status' => PolicyStatuses::AUTO_ABORTED->value
                        ]
                    );

                    throw new Exception($answerVerify['message']);                   
                };                

                $price = 0;

                switch ($vehicle['vehicleType']) {
                    case 1:
                        $price = 5500;
                        break;
                    case 2:
                        $price = 13200;
                        break;
                    case 3:
                        $price = 8000;
                        break;
                    default:
                        $price = 11000;
                };

                $number = \Illuminate\Support\Str::uuid()->toString();

                $calc->update([
                    'policy' =>  $policy,
                    'number' => $number,
                    'price' => $price,
                    'status' => PolicyStatuses::CALCED_SUCCESS->value
                ]);


                $reply = [
                    'user_id' => $userId,
                    'number' => $number,
                    'price' => $price,
                    'policy_status' => PolicyStatuses::CALCED_SUCCESS->value
                ];
            } catch (\Throwable $e) {
                $reply = [
                    'error'         => true,
                    'message'       => $e->getMessage(),
                    'policy_status' => isset($calc) ? $calc->status : PolicyStatuses::ERROR->value,
                ];
            }

            \Log::info('Ответ в policy-service', ['reply' => print_r($reply, true)]);

            // Формируем ответ
            $msg = new AMQPMessage(json_encode($reply), [
                'correlation_id' => $req->get('correlation_id'),
                'content_type'   => 'application/json',
            ]);

            // Публикуем ответ в очередь reply_to
            $channel->basic_publish($msg, '', $req->get('reply_to'));

            // Подтверждаем обработку запроса
            $channel->basic_ack($req->delivery_info['delivery_tag']);
        });

        $this->info('Ожидаем запрос от policy-service...');

        while ($channel->is_consuming()) {
            $channel->wait();
        }

        $channel->close();
        $connection->close();
    }
}
