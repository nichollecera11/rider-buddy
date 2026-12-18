<?php

namespace App\Jobs;

use App\Services\ExpoPushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendExpoPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [5, 20, 60];

    public function __construct(
        public int $userId,
        public string $title,
        public string $body,
        public array $data = [],
        public string $channelId = 'default',
    ) {}

    public function handle(ExpoPushService $pushService): void
    {
        $pushService->sendToUser(
            userId: $this->userId,
            title: $this->title,
            body: $this->body,
            data: $this->data,
            channelId: $this->channelId,
        );
    }
}