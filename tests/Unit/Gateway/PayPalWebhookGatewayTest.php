<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gateway;

use App\Application\Webhook\InvalidSignature;
use App\Application\Webhook\PaymentEvent;
use App\Domain\Payment\Money;
use App\Infrastructure\PayPal\PayPalCertificates;
use App\Infrastructure\PayPal\PayPalWebhookGateway;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class PayPalWebhookGatewayTest extends TestCase
{
    private const string CERTIFICATE_URL = 'https://api.sandbox.paypal.com/v1/notifications/certs/CERT-1';
    private const string BODY = '{"id":"WH-1","event_type":"PAYMENT.CAPTURE.COMPLETED","resource":{"id":"CAPTURE1","amount":{"value":"50.00","currency_code":"EUR"}}}';

    private \OpenSSLAsymmetricKey $privateKey;
    private MockHttpClient $httpClient;

    protected function setUp(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        $this->privateKey = $key;

        $request = openssl_csr_new(['commonName' => 'test'], $key);
        self::assertInstanceOf(\OpenSSLCertificateSigningRequest::class, $request);
        $certificate = openssl_csr_sign($request, null, $this->privateKey, 1);
        self::assertNotFalse($certificate);
        openssl_x509_export($certificate, $pem);
        self::assertIsString($pem);

        $this->httpClient = new MockHttpClient(static fn (): MockResponse => new MockResponse($pem));
    }

    public function testSignedEventIsAcceptedAndTheCertificateIsCached(): void
    {
        $gateway = $this->gateway();

        self::assertSame('WH-1', $gateway->accept(self::BODY, $this->headers(self::BODY))[0]->id);
        $gateway->accept(self::BODY, $this->headers(self::BODY));

        self::assertSame(1, $this->httpClient->getRequestsCount());
    }

    public function testChangedBodyIsRejected(): void
    {
        $this->expectException(InvalidSignature::class);
        $this->gateway()->accept(str_replace('50.00', '1.00', self::BODY), $this->headers(self::BODY));
    }

    public function testForeignCertificateIsNeverDownloaded(): void
    {
        $headers = ['paypal-cert-url' => 'https://api.paypal.com.evil.test/v1/notifications/certs/CERT-1'] + $this->headers(self::BODY);

        try {
            $this->gateway()->accept(self::BODY, $headers);
            self::fail('The certificate URL must be rejected.');
        } catch (InvalidSignature) {
            self::assertSame(0, $this->httpClient->getRequestsCount());
        }
    }

    public function testRefundIsLinkedToItsCapture(): void
    {
        $payload = json_encode([
            'id' => 'WH-2',
            'event_type' => 'PAYMENT.CAPTURE.REFUNDED',
            'resource' => [
                'id' => 'REFUND1',
                'amount' => ['value' => '10.5', 'currency_code' => 'EUR'],
                'links' => [
                    ['rel' => 'self', 'href' => 'https://api.paypal.com/v2/payments/refunds/REFUND1'],
                    ['rel' => 'up', 'href' => 'https://api.paypal.com/v2/payments/captures/CAPTURE1'],
                ],
            ],
        ], \JSON_THROW_ON_ERROR);

        self::assertEquals(
            [PaymentEvent::refunded('CAPTURE1', 'REFUND1', new Money(1050, 'EUR'))],
            $this->gateway()->read($payload),
        );
    }

    private function gateway(): PayPalWebhookGateway
    {
        return new PayPalWebhookGateway(new PayPalCertificates($this->httpClient, new ArrayAdapter()), 'WEBHOOK_ID');
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $body): array
    {
        $time = '2026-01-01T12:00:00Z';
        openssl_sign('transmission-1|'.$time.'|WEBHOOK_ID|'.crc32($body), $signature, $this->privateKey, \OPENSSL_ALGO_SHA256);
        self::assertIsString($signature);

        return [
            'paypal-transmission-id' => 'transmission-1',
            'paypal-transmission-time' => $time,
            'paypal-transmission-sig' => base64_encode($signature),
            'paypal-cert-url' => self::CERTIFICATE_URL,
        ];
    }
}
