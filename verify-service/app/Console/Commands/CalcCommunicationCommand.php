<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use App\Enums\PolicyStatuses;
use App\Services\RMQService;
use Exception;

class CalcCommunicationCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:calc-event';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Слушает очередь сообщений от calc-service';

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
        $channel->queue_declare('verify_request', false, true, false, false);
        $channel->basic_qos(0, 1, null);

        $channel->basic_consume('verify_request', '', false, false, false, false, function ($req) use ($channel) {
            try {
                $body = json_decode($req->body, true);

                if (!$body) {
                    throw new Exception('Некорректный запрос из calc-service');
                }

                $userId = !empty($body['user_id']) ? $body['user_id'] : null;
                $vin = !empty($body['vin']) ? $body['vin'] : null;                

                if (!$userId || !$vin) {
                    throw new Exception('Отсутствует vin номер авто, проверка невозможна');
                }; 

                if ($vin === 'JYARN23E3KA012345') {
                    throw new Exception('Авто не прошло проверку по безопасности');
                }                

                $reply = [
                    'error' => false,                    
                    'policy_status' => PolicyStatuses::AUTO_CHECKED->value
                ];
            } catch (\Throwable $e) {
                $reply = [
                    'error'         => true,
                    'message'       => $e->getMessage(),
                    'policy_status' => PolicyStatuses::ERROR->value,
                ];
            }

            \Log::info('Ответ в calc-service', ['reply' => print_r($reply, true)]);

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

        $this->info('Ожидаем запрос от calc-service...');

        while ($channel->is_consuming()) {
            $channel->wait();
        }

        $channel->close();
        $connection->close();
    }
}
