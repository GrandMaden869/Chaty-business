<?php

namespace App\Channel\WhatsApp;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Comprueba que un webhook viene de Meta: la cabecera X-Hub-Signature-256 debe ser
 * "sha256=" + HMAC-SHA256 del cuerpo exacto de la petición, firmado con el App Secret.
 */
final class WhatsAppSignatureVerifier
{
    public function __construct(
        #[\SensitiveParameter]
        #[Autowire(env: 'WHATSAPP_APP_SECRET')]
        private readonly string $appSecret,
    ) {
    }

    public function isValid(string $rawBody, ?string $signatureHeader): bool
    {
        if ('' === $this->appSecret || null === $signatureHeader || !str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $this->appSecret);

        return hash_equals($expected, substr($signatureHeader, 7));
    }
}
