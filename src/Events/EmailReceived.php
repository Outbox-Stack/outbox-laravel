<?php

declare(strict_types=1);

namespace Outbox\Laravel\Events;

/** Mail arrived on one of your receiving hostnames. `data()['to']` is a list, so `email()` returns null. */
final class EmailReceived extends OutboxWebhookEvent
{
}
