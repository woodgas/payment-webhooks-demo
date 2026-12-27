<?php

declare(strict_types=1);

namespace App\Infrastructure\PayPal;

use App\Application\Webhook\InvalidSignature;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class PayPalCertificates
{
    private const array HOSTS = ['api.paypal.com', 'api.sandbox.paypal.com'];
    private const int CACHE_SECONDS = 86400;

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheInterface $cache,
    ) {
    }

    /**
     * The URL comes from a request header. Without this check an attacker could point us to their own certificate.
     */
    public function get(string $url): string
    {
        $isTrusted = preg_match('#^https://([a-z.]+)/v1/notifications/certs/[A-Za-z0-9-]+$#D', $url, $matches) === 1
            && in_array($matches[1], self::HOSTS, true);

        if (! $isTrusted) {
            throw new InvalidSignature('Certificate URL does not belong to PayPal.');
        }

        return $this->cache->get('paypal_cert_'.hash('sha256', $url), function (ItemInterface $item) use ($url): string {
            $item->expiresAfter(self::CACHE_SECONDS);

            return $this->httpClient->request('GET', $url, ['max_redirects' => 0, 'timeout' => 5])->getContent();
        });
    }
}
