<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use App\Enums\PolicyStatuses;
use App\Models\OsagoPolicy;

class CommunicationCenterCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:error-event';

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

        $queue = 'billing_queue';
        $exchange = 'events';
        $routingKey = 'user.policy';

        $channel->exchange_declare($exchange, 'topic', false, true, false);

        $channel->queue_declare($queue, false, true, false, false);
        $channel->queue_bind($queue, $exchange, $routingKey);

        $callback = function (AMQPMessage $msg) use ($channel) {
            try {
                $event = json_decode($msg->getBody(), true);

                if ($event['event'] === 'UserPolicyFailed') {
                    $data = $event['data'];

                    $userId = $data['user_id'] ?? '';
                    $number = $data['number'] ?? '';

                    if (!empty($number) && !empty($userId)) {
                        $policy = OsagoPolicy::where('user_id', $userId)->where('number', $number)->first();

                        $policy->update([
                            'status' => PolicyStatuses::ERROR->value
                        ]);
                    } else {
                        \Log::warning("Не удалось обновить status");
                    }
                }

                if ($event['event'] === 'UserPolicyCompleted') {
                    $data = $event['data'];

                    $userId = $data['user_id'] ?? '';
                    $number = $data['number'] ?? '';

                    if (!empty($number) && !empty($userId)) {
                        $policy = OsagoPolicy::where('user_id', $userId)->where('number', $number)->first();

                        $policy->update([
                            'status' => PolicyStatuses::COMPLETED->value
                        ]);
                    } else {
                        \Log::warning("Не удалось обновить status");
                    }
                }

                $channel->basic_ack($msg->getDeliveryTag());
            } catch (\Throwable $e) {
                \Log::error('Ошибка обработки события UserPolicyFailed или UserPolicyCompleted', [
                    'exception' => $e->getMessage(),
                    'payload' => $msg->getBody()
                ]);
                $channel->basic_nack($msg->getDeliveryTag(), false, false);
            }
        };
        $channel->basic_consume($queue, '', false, false, false, false, $callback);

        $this->info('Ожидаем запрос от billing-service...');

        while ($channel->is_consuming()) {
            $channel->wait();
        }

        $channel->close();
        $connection->close();
    }
}
