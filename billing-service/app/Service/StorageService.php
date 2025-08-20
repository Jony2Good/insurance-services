<?php

namespace App\Service;

use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Illuminate\Support\Facades\Log;

class StorageService
{
    public static function handle(array $payload)
    {
        $connection = new AMQPStreamConnection(
            config('queue.connections.rabbitmq.hosts.0.host'),
            config('queue.connections.rabbitmq.hosts.0.port'),
            config('queue.connections.rabbitmq.hosts.0.user'),
            config('queue.connections.rabbitmq.hosts.0.password')
        );

        $channel = $connection->channel();

        $exchange = 'events';
        $routingKey = 'create.policy';

        // Обменник устойчивый
        $channel->exchange_declare($exchange, 'topic', false, true, false);

        $event = [
            'event' => 'CreatePolicyPdfFile',
            'version' => '1.0',
            'data' => $payload,
        ];

        $message = json_encode($event);

        Log::info('Отправка в storage-service', ['payload' => $event]);

        $msg = new AMQPMessage($message, [
            'content_type'  => 'application/json',
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT
        ]);

        $channel->basic_publish($msg, $exchange, $routingKey);

        $channel->close();
        $connection->close();
    }
}
