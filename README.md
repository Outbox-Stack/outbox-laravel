# getoutbox/outbox-laravel

[Outbox Stack](https://outboxstack.app) mail driver and webhooks for Laravel 11, 12 and 13. Your existing Mailables and notifications work unchanged.

```sh
composer require getoutbox/outbox-laravel
```

## Send mail

Add the mailer to `config/mail.php`:

```php
'mailers' => [
    'outbox' => ['transport' => 'outbox'],
    // ...
],
```

Then in `.env` (use a **Sending only** key from Developers in the dashboard):

```dotenv
MAIL_MAILER=outbox
OUTBOX_API_KEY=mk_...
MAIL_FROM_ADDRESS=hello@your-verified-domain.com
```

That's it: `Mail::to($user)->send(new InvoicePaid($invoice))` now goes through Outbox Stack. Supported from a Mailable:

| Laravel | Outbox Stack |
|---|---|
| `to`, `cc`, `bcc` with names | One message per recipient, each with its own id and bounce tracking (50 recipients per mail) |
| `replyTo` | `replyTo` (first address) |
| `attachments()`, `attachData()` | Attachments (10 files, 10 MB) |
| `$message->embed()` in views | Inline images |
| `->metadata('order_id', 42)` | Metadata, returned in webhooks |
| `->withSymfonyMessage(fn ($m) => $m->getHeaders()->addTextHeader('X-Entity-Ref', '...'))` | Custom headers |
| `X-Outbox-Idempotency-Key` header | Idempotency key (not sent as a header) |

`->tag()` is ignored; use `->metadata()`. The API's message id is available as `$sentMessage->getMessageId()` and in the `X-Outbox-Message-Id` header. API errors throw Symfony's `TransportException` with the error code and request id in the message.

Make queued mail safe to retry by giving each Mailable a stable key:

```php
public function headers(): Headers
{
    return new Headers(text: ['X-Outbox-Idempotency-Key' => "invoice-paid:{$this->invoice->id}"]);
}
```

## Webhooks

Add a webhook in Developers pointing at `https://your-app.com/outbox/webhook` and set its secret:

```dotenv
OUTBOX_WEBHOOK_SECRET=whsec_...
```

The package registers `POST /outbox/webhook` (only when the secret is set), rejects bad signatures with 400, and dispatches events:

```php
use Outbox\Laravel\Events\MessageBounced;

Event::listen(function (MessageBounced $event) {
    User::where('email', $event->email())->update(['email_bounced_at' => now()]);
    $orderId = $event->metadata()['order_id'] ?? null;
});
```

Events: `MessageSent`, `MessageDelivered`, `MessageBounced` (hard bounce, final), `MessageDeferred` (soft bounce or delay, not final), `MessageSuppressed` (held back and never sent; `data()['reason']` and `data()['description']` say why), `MessageComplained`, `MessageFailed`, `MessageOpened`, `MessageClicked`, `ContactSubscribed`, `ContactUnsubscribed`, `EmailReceived`, plus `WebhookReceived` for every event. Each has `type()`, `data()`, `messageId()`, `email()`, `metadata()` and the raw `payload`. The route has no CSRF or session middleware; requests are authenticated by signature.

### Incoming email

`EmailReceived` carries the mail that arrived on your receiving hostname. Give each conversation its own reply address (such as `r-abc123@reply.example.com`) and read the token back from `to`. The package verifies the signature before it dispatches the event.

```php
use Illuminate\Support\Str;
use Outbox\Laravel\Events\EmailReceived;

Event::listen(function (EmailReceived $event) {
    $mail = $event->data();
    // Never answer an auto-reply or a bounce, or two systems can mail each other forever.
    if ($mail['auto_reply']['detected']) {
        return;
    }
    $token = Str::before($mail['to'][0] ?? '', '@');
    Ticket::where('reply_token', $token)->first()?->addReply($mail['from']['address'], $mail['text']);
});
```

Anyone can write to your hostname, so only act on a token you know. `$mail['html']` is exactly what the sender wrote: sanitize it before you show it. An event can be larger than 512 KB, so keep your server's request size limit above that.

## Using the API directly

The facade is the full PHP client: messages (with paging and search), cancel and suppressions. See the [outbox-php README](https://github.com/Outbox-Stack/outbox-php#readme).

```php
use Outbox\Laravel\Facades\Outbox;

Outbox::send(['from' => 'app@your-verified-domain.com', 'to' => 'ada@example.com', 'subject' => 'Hi', 'text' => 'Hello']);
Outbox::getMessage($id);
Outbox::cancelMessage($id);                       // queued messages only
foreach (Outbox::iterateMessages(status: 'bounced') as $m) { /* … */ }
Outbox::addSuppression('ada@example.com');
```

## WhatsApp

`Outbox::whatsapp()` is the PHP client's WhatsApp namespace. See the [outbox-php README](https://github.com/Outbox-Stack/outbox-php#whatsapp) for every method.

```php
Outbox::whatsapp()->sendTemplate([
    'to' => '2348012345678', 'templateName' => 'order_update', 'language' => 'en_US',
    'optInConfirmed' => true, 'parameters' => ['Ada', '#1042'],
]);
```

WhatsApp webhooks (`whatsapp.message.received`, `whatsapp.message.status` and the rest) arrive as `WebhookReceived`. Listen for it and switch on `type()`.

## Configuration

`php artisan vendor:publish --tag=outbox-config` publishes `config/outbox.php`: `OUTBOX_BASE_URL`, `OUTBOX_TIMEOUT`, `OUTBOX_MAX_RETRIES`, `OUTBOX_WEBHOOK_PATH` and webhook middleware. A mailer entry can carry its own `api_key` to send from another workspace.

## Development

```sh
composer install
composer test
composer analyse
```
