<?php

namespace Tests\Concerns;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;

/** Kumpulkan log yang ditulis selama tes (termasuk report() dari exception handler). */
trait TangkapLog
{
    /** @var list<MessageLogged> */
    protected array $log = [];

    protected function tangkapLog(): void
    {
        Event::listen(MessageLogged::class, fn (MessageLogged $e) => $this->log[] = $e);
    }

    /** @return list<MessageLogged> */
    protected function logLevel(string $level): array
    {
        return array_values(array_filter($this->log, fn (MessageLogged $e) => $e->level === $level));
    }
}
