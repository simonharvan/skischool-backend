<?php

namespace App\Console;

use BulkGate\Sdk\ApiException;
use BulkGate\Sdk\Connection\ConnectionStream;
use BulkGate\Sdk\MessageSender;
use BulkGate\Sdk\Message\Sms;
use BulkGate\Sdk\Sender;
use BulkGate\Sdk\SenderException;
use BulkGate\Sdk\TypeError;
use Illuminate\Support\Facades\Log;

class SmsSender
{
    /*
     * Has to be without diacrits
     */
    private Sender $sender;

    public function __construct()
    {
        $connection = new ConnectionStream(config('skischool.bulk_gate_app_id'), config('skischool.bulk_gate_app_token'));

        $this->sender = new MessageSender($connection);
    }

    public function sendMessage($phone, $text): bool
    {
        try {
            $message = new Sms($phone, $text);
        } catch (TypeError $e) {
            Log::info('SmsSender: type error ' . json_encode($e));
            return false;
        }

        try {
            $result = $this->sender->send($message);
        } catch (ApiException $e) {
            Log::info('SmsSender: api exception ' . $e->getMessage());
            return false;
        }

        $json = $result->jsonSerialize();
        Log::info('SmsSender: SMS send to '. isset($json['phone_number']) ? $json['phone_number'] : '' );
        return true;
    }
}
