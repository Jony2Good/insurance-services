<?php

namespace App\Console\Commands;

use App\Service\FileService;
use Illuminate\Console\Command;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Illuminate\Support\Facades\Log;
use App\Service\RMQService2;

class BillingEvent extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:billing-event';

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

        $queue = 'storage_queue';
        $exchange = 'events';
        $routingKey = 'create.policy';

        // Обменник и очередь устойчивые
        $channel->exchange_declare($exchange, 'topic', false, true, false);
        $channel->queue_declare($queue, false, true, false, false);
        $channel->queue_bind($queue, $exchange, $routingKey);
        
        $channel->basic_qos(null, 1, null);

        $callback = function (AMQPMessage $msg) use ($channel) {
            try {
                $event = json_decode($msg->getBody(), true);

                if ($event['event'] === 'CreatePolicyPdfFile') {
                    $data = $event['data'];

                    Log::info("Пришел запрос из billing-service", $data);

                    $policyResp = RMQService2::handle('storage_request', [
                        'user_id' => $data['user_id'] ?? null,
                        'number'  => $data['number'] ?? null
                    ]);

                    if (empty($policyResp)) {
                        Log::error("Пустой ответ от policy-service");
                        $channel->basic_nack($msg->getDeliveryTag(), false, true);
                        return;
                    }

                    if (!empty($policyResp['error'])) {
                        Log::error('Ошибка в policy-service', $policyResp);
                        $channel->basic_nack($msg->getDeliveryTag(), false, true);
                        return;
                    }

                    Log::info("Успешный ответ из policy-service", $policyResp);
                    FileService::saveFile($policyResp);
                }

                $channel->basic_ack($msg->getDeliveryTag());
            } catch (\Throwable $e) {
                Log::error('Ошибка обработки события', [
                    'exception' => $e->getMessage(),
                    'payload'   => $msg->getBody()
                ]);

                $channel->basic_nack($msg->getDeliveryTag(), false, true);
            }
        };

        $channel->basic_consume($queue, '', false, false, false, false, $callback);

        $this->info('Ожидание сообщений от billing-service...');

        while ($channel->is_consuming()) {
            $channel->wait();
        }

        $channel->close();
        $connection->close();
    }
}
