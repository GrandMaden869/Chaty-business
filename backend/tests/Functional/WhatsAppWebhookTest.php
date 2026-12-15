<?php

namespace App\Tests\Functional;

use App\Tests\Support\GraphApiRecorder;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WhatsAppWebhookTest extends WebTestCase
{
    private const APP_SECRET = 'test-app-secret';     // igual que en .env.test
    private const VERIFY_TOKEN = 'test-verify-token';

    public function testVerificationReturnsChallengeWithCorrectToken(): void
    {
        $client = static::createClient();
        $client->request('GET', '/webhook/whatsapp?hub.mode=subscribe&hub.verify_token='.self::VERIFY_TOKEN.'&hub.challenge=1158201444');

        self::assertResponseIsSuccessful();
        self::assertSame('1158201444', $client->getResponse()->getContent());
    }

    public function testVerificationFailsWithWrongToken(): void
    {
        $client = static::createClient();
        $client->request('GET', '/webhook/whatsapp?hub.mode=subscribe&hub.verify_token=otro&hub.challenge=1158201444');

        self::assertResponseStatusCodeSame(403);
    }

    public function testRejectsWebhookWithInvalidSignature(): void
    {
        $client = static::createClient();
        $client->request('POST', '/webhook/whatsapp', server: ['HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalida'], content: $this->textMessageBody());

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->recorder()->requests);
    }

    public function testRepliesWithEchoThroughCloudApi(): void
    {
        $client = static::createClient();
        $body = $this->textMessageBody();
        $client->request('POST', '/webhook/whatsapp', server: [
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::APP_SECRET),
            'CONTENT_TYPE' => 'application/json',
        ], content: $body);

        self::assertResponseIsSuccessful();

        $requests = $this->recorder()->requests;
        self::assertCount(1, $requests);
        self::assertSame('POST', $requests[0]['method']);
        self::assertStringEndsWith('/messages', $requests[0]['url']);
        self::assertStringContainsString('/PHONE_ID/', $requests[0]['url']);
        self::assertContains('Authorization: Bearer test-access-token', $requests[0]['options']['headers']);

        $sent = json_decode($requests[0]['options']['body'], true);
        self::assertSame('573001112233', $sent['to']);
        self::assertSame('text', $sent['type']);
        self::assertSame('Eco: Hola', $sent['text']['body']);
    }

    public function testStatusUpdatesAreAcknowledgedWithoutReplying(): void
    {
        $client = static::createClient();
        $body = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [['changes' => [['field' => 'messages', 'value' => [
                'metadata' => ['phone_number_id' => 'PHONE_ID'],
                'statuses' => [['id' => 'wamid.1', 'status' => 'read']],
            ]]]]],
        ]);
        $client->request('POST', '/webhook/whatsapp', server: [
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::APP_SECRET),
        ], content: $body);

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->recorder()->requests);
    }

    private function recorder(): GraphApiRecorder
    {
        return static::getContainer()->get(GraphApiRecorder::class);
    }

    private function textMessageBody(): string
    {
        return json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [['id' => 'WABA_ID', 'changes' => [['field' => 'messages', 'value' => [
                'messaging_product' => 'whatsapp',
                'metadata' => ['display_phone_number' => '15550000000', 'phone_number_id' => 'PHONE_ID'],
                'contacts' => [['wa_id' => '573001112233', 'profile' => ['name' => 'Ana']]],
                'messages' => [['from' => '573001112233', 'id' => 'wamid.1', 'timestamp' => '1765800000', 'type' => 'text', 'text' => ['body' => 'Hola']]],
            ]]]]],
        ]);
    }
}
