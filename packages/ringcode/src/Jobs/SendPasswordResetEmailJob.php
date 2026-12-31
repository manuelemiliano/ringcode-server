<?php

declare(strict_types=1);

namespace RingCode\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use RingCode\Mail\PasswordResetCodeMail;

class SendPasswordResetEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly string $email,
        public readonly string $name,
        public readonly string $code,
        public readonly int $ttlMinutes = 15,
    ) {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        Mail::to($this->email)->send(
            new PasswordResetCodeMail($this->name, $this->code, $this->ttlMinutes)
        );
    }
}
