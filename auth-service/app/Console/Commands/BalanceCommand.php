<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use App\Models\User;

class BalanceCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:balance-event';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Слушает очередь сообщений от billing-service';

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
        $channel->queue_declare('account_payment_request', false, true, false, false);
        $channel->basic_qos(0, 1, null);

        $channel->basic_consume('account_payment_request', '', false, false, false, false, function ($req) use ($channel) {
            $body = json_decode($req->body, true);
            $userId = $body['user_id'] ?? '';
            $amount = $body['price'] ?? '';
            $reply = [];

            try {
                $user = User::findOrFail($userId);

                $resultBalance = (int)$user->balance - (int)$amount;

                if ($resultBalance < 0) {
                    $reply = [
                        'error' => true,
                        'message' => 'Недостаточно средств на виртуальном счете'
                    ];
                } else {                   
                    $user->update([
                        'balance' => $resultBalance
                    ]);

                    $reply = [
                        'error' => false,
                        'message' => 'Средства с виртуального счета списаны'
                    ];
                }
            } catch (\Exception $e) {
                $reply = ['error' => $e->getMessage()];
            }

            \Log::info('Ответ от auth-service для billing-service', ['reply' => print_r($reply, true)]);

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

        $this->info('Ожидаем запрос от billing-service...');

        while ($channel->is_consuming()) {
            $channel->wait();
        }

        $channel->close();
        $connection->close();
    }
}
