<?php

namespace App\Tests\Unit\Channel\WhatsApp;

use App\Channel\WhatsApp\WhatsAppSignatureVerifier;
use PHPUnit\Framework\TestCase;

final class WhatsAppSignatureVerifierTest extends TestCase
{
    public function testAcceptsCorrectSignature(): void
    {
        $verifier = new WhatsAppSignatureVerifier('secret');
        $body = '{"object":"whatsapp_business_account"}';

        self::assertTrue($verifier->isValid($body, 'sha256='.hash_hmac('sha256', $body, 'secret')));
    }

    public function testRejectsSignatureMadeWithAnotherSecret(): void
    {
        $verifier = new WhatsAppSignatureVerifier('secret');
        $body = '{"object":"whatsapp_business_account"}';

        self::assertFalse($verifier->isValid($body, 'sha256='.hash_hmac('sha256', $body, 'otro')));
    }

    public function testRejectsModifiedBody(): void
    {
        $verifier = new WhatsAppSignatureVerifier('secret');
        $signature = 'sha256='.hash_hmac('sha256', '{"a":1}', 'secret');

        self::assertFalse($verifier->isValid('{"a":2}', $signature));
    }

    public function testRejectsMissingOrMalformedHeader(): void
    {
        $verifier = new WhatsAppSignatureVerifier('secret');

        self::assertFalse($verifier->isValid('{}', null));
        self::assertFalse($verifier->isValid('{}', hash_hmac('sha256', '{}', 'secret')));
    }

    public function testRejectsEverythingWhenSecretIsNotConfigured(): void
    {
        $verifier = new WhatsAppSignatureVerifier('');

        self::assertFalse($verifier->isValid('{}', 'sha256='.hash_hmac('sha256', '{}', '')));
    }
}
