# Payment webhooks demo

A small Symfony service that receives webhooks from Adyen, Checkout.com, Mollie and PayPal and applies them to payments.
It is a code sample written from the providers' public documentation. It is not a production system and has not been run against live accounts.

Stack: PHP 8.3, Symfony 7.4, Doctrine ORM, MySQL 8, PHPUnit, PHPStan (level max).

## The problem

Providers send the same webhook more than once, send events in the wrong order and expect a quick answer.
A payment must still end up in the right state, and a refund must never be counted twice.

## How it works

1. `POST /webhooks/{provider}` checks the signature and stores the event in the `inbox_event` table. It does not touch the payment, so the answer is fast.
2. `app:inbox:process` runs from cron and applies the stored events to payments.

| Problem | Solution |
|---|---|
| The same webhook arrives twice | Unique index on provider and event id |
| One refund is reported in two events | Refunds are matched by the provider's refund reference |
| A refund arrives before the capture | The event waits and is tried again |
| The worker crashes halfway | The payment change and the "processed" mark share one transaction |
| Two workers take the same event | Row lock, then a second check of the status |
| A temporary error | Retries after 1 min, 5 min, 30 min and 2 h, then the event is marked as failed |
| An impossible refund, such as more than was paid | Marked as failed at once and kept with the error text |

## Providers

Each provider proves that a webhook is real in its own way. The rest of the code does not see the difference.

| Provider | How the webhook is verified | Worth knowing |
|---|---|---|
| Adyen | HMAC over eight fields of each notification | One request can carry several notifications |
| Checkout.com | HMAC over the whole body | The order of events is not guaranteed |
| Mollie | No signature. The webhook has only an id and the state is read from the API | The API call is made in the worker, before any row is locked |
| PayPal | RSA signature checked with PayPal's certificate | The certificate is cached, and only PayPal's own hosts are trusted |

## Code structure

- `src/Domain`: payment rules. `Payment` decides which changes are allowed.
- `src/Application`: the two use cases, `ReceiveWebhook` and `ProcessInboxEvent`, and the interfaces they need.
- `src/Infrastructure`: HTTP, console, Doctrine and one gateway per provider.

To add a provider, implement `WebhookGateway` and name it with `#[AsTaggedItem]`. Nothing else changes.

Entities carry Doctrine attributes. Separate mapping files would keep the domain cleaner, but for a project of this size I prefer to see the mapping next to the code.

## Run it

```bash
docker compose up -d --build --wait database
docker compose run --rm app composer install
docker compose run --rm app php bin/console doctrine:migrations:migrate -n
docker compose up -d app
```

Create a payment, send a signed webhook and process it:

```bash
docker compose exec app php bin/console app:payment:create checkoutcom pay_1 5000 EUR

BODY='{"id":"evt_1","type":"payment_captured","data":{"id":"pay_1","amount":5000,"currency":"EUR"}}'
SIGNATURE=$(printf '%s' "$BODY" | openssl dgst -sha256 -hmac local-secret | sed 's/^.* //')
curl -i http://localhost:8080/webhooks/checkoutcom -H "Cko-Signature: $SIGNATURE" -d "$BODY"

docker compose exec app php bin/console app:inbox:process
```

## Checks

```bash
docker compose run --rm app composer check
```

This runs the code style check, PHPStan and the tests. The functional tests use a real MySQL database.

## Left out on purpose

- Alerts on failed events and a command to replay them.
- Cleanup of old processed events.
- Polling the providers for webhooks that never arrive.
- Checking the expiry date and the trust chain of PayPal's certificate. Its address and the signature are checked.
- Currencies where Adyen's number of decimals differs from ISO 4217.
- Partial captures, chargebacks and refunds that fail after they were reported as successful.
- Manual capture in Adyen. A successful authorisation is treated as a capture.
