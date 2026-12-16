<?php

namespace App\Jobs;

use App\Services\Messaging\MessageSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends one message. All decisions (checks, the atomic "queued → sending"
 * step, retries) are in MessageSender; the job is never retried by the
 * queue itself, because a second attempt could send the message twice.
 */
class SendMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 40;

    public function __construct(public readonly int $messageId)
    {
    }

    public function handle(MessageSender $sender): void
    {
        $sender->send($this->messageId);
    }
}
