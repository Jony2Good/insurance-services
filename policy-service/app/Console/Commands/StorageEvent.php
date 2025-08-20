<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use App\Models\OsagoPolicy;

class StorageEvent extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:storage-event';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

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
        $channel->queue_declare('storage_request', false, true, false, false);
        $channel->basic_qos(0, 1, null);

        $channel->basic_consume('storage_request', '', false, false, false, false, function ($req) use ($channel) {
            $body   = json_decode($req->body, true);
            $userId = $body['user_id'] ?? null;
            $number = $body['number'] ?? null;

            $reply = [];

            try {
                $policy = OsagoPolicy::where('user_id', $userId)
                    ->where('number', $number)
                    ->first();

                if (!$policy) {
                    $reply = [
                        'error'   => true,
                        'message' => 'Полис с указанным номером не найден'
                    ];
                } elseif (empty($policy->price)) {
                    $reply = [
                        'error'   => true,
                        'message' => 'У полиса отсутствует цена'
                    ];
                } else {
                    $reply = [
                        'error'  => false,
                        'policy' => $policy->toArray(),
                    ];
                }
            } catch (\Exception $e) {
                $reply = [
                    'error'   => true,
                    'message' => $e->getMessage()
                ];
            }

            \Log::info('Ответ из policy-service для storage-service', ['reply' => $reply]);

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

        $this->info('Ожидаем запрос от storage-service...');

        while ($channel->is_consuming()) {
            $channel->wait();
        }

        $channel->close();
        $connection->close();
    }
}
