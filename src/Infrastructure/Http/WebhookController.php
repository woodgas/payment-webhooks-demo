<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\ReceiveWebhook;
use App\Application\Webhook\InvalidPayload;
use App\Application\Webhook\InvalidSignature;
use App\Application\Webhook\UnknownProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class WebhookController
{
    public function __construct(private ReceiveWebhook $receiveWebhook)
    {
    }

    #[Route('/webhooks/{provider}', methods: ['POST'])]
    public function __invoke(string $provider, Request $request): Response
    {
        $headers = array_map(
            static fn (array $values): string => (string) ($values[0] ?? ''),
            $request->headers->all(),
        );

        try {
            ($this->receiveWebhook)($provider, $request->getContent(), $headers);
        } catch (UnknownProvider $error) {
            return $this->error($error, Response::HTTP_NOT_FOUND);
        } catch (InvalidSignature $error) {
            return $this->error($error, Response::HTTP_UNAUTHORIZED);
        } catch (InvalidPayload $error) {
            return $this->error($error, Response::HTTP_BAD_REQUEST);
        }

        // A duplicate gets the same answer, otherwise the provider would keep sending it.
        // Mollie accepts nothing but 200, the other providers are happy with any 2xx.
        return new Response();
    }

    private function error(\Throwable $error, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $error->getMessage()], $status);
    }
}
