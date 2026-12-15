<?php

namespace App\Tests\Unit\Channel\WhatsApp;

use App\Channel\WhatsApp\WhatsAppPayloadMapper;
use App\Core\Message\IncomingMessage;
use PHPUnit\Framework\TestCase;

final class WhatsAppPayloadMapperTest extends TestCase
{
    private static function webhook(array $value): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'WABA_ID',
                'changes' => [[
                    'field' => 'messages',
                    'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '15550000000', 'phone_number_id' => 'PHONE_ID']] + $value,
                ]],
            ]],
        ];
    }

    public function testMapsTextMessage(): void
    {
        $messages = (new WhatsAppPayloadMapper())->map(self::webhook([
            'contacts' => [['wa_id' => '573001112233', 'profile' => ['name' => 'Ana']]],
            'messages' => [[
                'from' => '573001112233',
                'id' => 'wamid.1',
                'timestamp' => '1765800000',
                'type' => 'text',
                'text' => ['body' => 'Hola, quiero pedir'],
            ]],
        ]));

        self::assertCount(1, $messages);
        $m = $messages[0];
        self::assertSame('whatsapp', $m->channel);
        self::assertSame('PHONE_ID', $m->channelId);
        self::assertSame('573001112233', $m->customerId);
        self::assertSame('wamid.1', $m->messageId);
        self::assertSame(IncomingMessage::TYPE_TEXT, $m->type);
        self::assertSame('Hola, quiero pedir', $m->text);
        self::assertSame('Ana', $m->customerName);
        self::assertSame(1765800000, $m->receivedAt->getTimestamp());
    }

    public function testMapsButtonAndListReplies(): void
    {
        $messages = (new WhatsAppPayloadMapper())->map(self::webhook([
            'messages' => [
                ['from' => '57300', 'id' => 'wamid.2', 'type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'ver_menu', 'title' => 'Ver menú']]],
                ['from' => '57300', 'id' => 'wamid.3', 'type' => 'interactive', 'interactive' => ['type' => 'list_reply', 'list_reply' => ['id' => 'pizza_1', 'title' => 'Pizza']]],
            ],
        ]));

        self::assertCount(2, $messages);
        self::assertSame(IncomingMessage::TYPE_OPTION, $messages[0]->type);
        self::assertSame('ver_menu', $messages[0]->optionId);
        self::assertSame('Ver menú', $messages[0]->text);
        self::assertSame('pizza_1', $messages[1]->optionId);
    }

    public function testMapsLocation(): void
    {
        $messages = (new WhatsAppPayloadMapper())->map(self::webhook([
            'messages' => [['from' => '57300', 'id' => 'wamid.4', 'type' => 'location', 'location' => ['latitude' => 4.711, 'longitude' => -74.072]]],
        ]));

        self::assertSame(IncomingMessage::TYPE_LOCATION, $messages[0]->type);
        self::assertSame(['latitude' => 4.711, 'longitude' => -74.072], $messages[0]->location);
    }

    public function testMarksOtherTypesAsUnsupported(): void
    {
        $messages = (new WhatsAppPayloadMapper())->map(self::webhook([
            'messages' => [['from' => '57300', 'id' => 'wamid.5', 'type' => 'sticker', 'sticker' => ['id' => 'X']]],
        ]));

        self::assertSame(IncomingMessage::TYPE_UNSUPPORTED, $messages[0]->type);
    }

    public function testIgnoresStatusUpdatesAndOtherObjects(): void
    {
        $mapper = new WhatsAppPayloadMapper();

        self::assertSame([], $mapper->map(self::webhook([
            'statuses' => [['id' => 'wamid.1', 'status' => 'delivered', 'recipient_id' => '57300']],
        ])));
        self::assertSame([], $mapper->map(['object' => 'page', 'entry' => []]));
        self::assertSame([], $mapper->map([]));
    }
}
