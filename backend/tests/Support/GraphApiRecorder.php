<?php

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Sustituye a la Graph API de Meta en los tests: registra cada petición y responde como Meta.
 */
final class GraphApiRecorder
{
    /** @var list<array{method: string, url: string, options: array}> */
    public array $requests = [];

    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

        return new MockResponse(json_encode([
            'messaging_product' => 'whatsapp',
            'messages' => [['id' => 'wamid.TEST']],
        ]), ['http_code' => 200]);
    }
}
