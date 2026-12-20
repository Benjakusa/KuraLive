<?php

namespace App\Jobs;

use App\Services\ResendMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SendAgentWelcomeEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 15;

    /** @param non-empty-string $email */
    public function __construct(public string $email, public string $name, public string $loginUrl)
    {
        $this->onQueue('default');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [1, 5, 20];
    }

    public function handle(ResendMailer $mailer): void
    {
        if (! $mailer->sendAgentWelcome($this->email, $this->name, $this->loginUrl)) {
            throw new RuntimeException('Agent welcome email delivery failed');
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Agent welcome email job exhausted retries', ['error' => $exception::class]);
    }
}
