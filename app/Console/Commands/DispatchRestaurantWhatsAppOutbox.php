<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('whatsapp:dispatch-outbox {--limit=50 : Maximum messages to process in this run}')]
#[Description('Deliver eligible restaurant WhatsApp outbox messages.')]
class DispatchRestaurantWhatsAppOutbox extends Command
{
    public function handle(\App\Domain\WhatsApp\DispatchRestaurantWhatsAppOutbox $dispatcher): int
    {
        $processed = $dispatcher->handle((int) $this->option('limit'));
        $this->info("Processed {$processed} WhatsApp outbox messages.");

        return self::SUCCESS;
    }
}
