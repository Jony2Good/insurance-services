<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use App\Models\User;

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
        $channel->queue_declare('account_request', false, true, false, false);
        $channel->basic_qos(0, 1, null);

        $channel->basic_consume('account_request', '', false, false, false, false, function ($req) use ($channel) {
            $body = json_decode($req->body, true);
            $userId = $body['user_id'];

            try {
                $reply = User::with(['docs', 'driverLicense', 'vehicle'])
                    ->findOrFail($userId)
                    ->toArray();
            } catch (\Exception $e) {
                $reply = ['error' => $e->getMessage()];
            }

            \Log::info('Ответ в auth-service для policy-service', ['reply' => print_r($reply, true)]);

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
