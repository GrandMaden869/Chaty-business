<?php

namespace App\Channel\WhatsApp;

use App\Core\Message\IncomingMessage;

/**
 * Traduce el JSON de un webhook de WhatsApp a mensajes comunes (IncomingMessage).
 *
 * Un webhook puede traer varios mensajes, o solo actualizaciones de estado
 * (enviado, entregado, leído), que aquí se ignoran.
 */
final class WhatsAppPayloadMapper
{
    public const CHANNEL = 'whatsapp';

    /**
     * @return list<IncomingMessage>
     */
    public function map(array $payload): array
    {
        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return [];
        }

        $messages = [];
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                if (($change['field'] ?? null) !== 'messages') {
                    continue;
                }
                $value = $change['value'] ?? [];
                $phoneNumberId = (string) ($value['metadata']['phone_number_id'] ?? '');
                $names = [];
                foreach ($value['contacts'] ?? [] as $contact) {
                    $names[$contact['wa_id'] ?? ''] = $contact['profile']['name'] ?? null;
                }

                foreach ($value['messages'] ?? [] as $raw) {
                    $message = $this->mapMessage($raw, $phoneNumberId, $names);
                    if (null !== $message) {
                        $messages[] = $message;
                    }
                }
            }
        }

        return $messages;
    }

    /**
     * @param array<string, string|null> $names
     */
    private function mapMessage(array $raw, string $phoneNumberId, array $names): ?IncomingMessage
    {
        $from = (string) ($raw['from'] ?? '');
        $id = (string) ($raw['id'] ?? '');
        if ('' === $from || '' === $id || '' === $phoneNumberId) {
            return null;
        }

        $receivedAt = isset($raw['timestamp'])
            ? (new \DateTimeImmutable('@'.(int) $raw['timestamp']))
            : new \DateTimeImmutable();

        $base = [
            'channel' => self::CHANNEL,
            'channelId' => $phoneNumberId,
            'customerId' => $from,
            'messageId' => $id,
            'receivedAt' => $receivedAt,
            'customerName' => $names[$from] ?? null,
        ];

        switch ($raw['type'] ?? null) {
            case 'text':
                return new IncomingMessage(...$base, type: IncomingMessage::TYPE_TEXT, text: (string) ($raw['text']['body'] ?? ''));

            case 'interactive':
                $reply = $raw['interactive']['button_reply'] ?? $raw['interactive']['list_reply'] ?? null;
                if (null === $reply) {
                    break;
                }

                return new IncomingMessage(...$base, type: IncomingMessage::TYPE_OPTION, text: $reply['title'] ?? null, optionId: $reply['id'] ?? null);

            case 'button': // respuesta rápida a una plantilla
                return new IncomingMessage(...$base, type: IncomingMessage::TYPE_OPTION, text: $raw['button']['text'] ?? null, optionId: $raw['button']['payload'] ?? null);

            case 'location':
                $loc = $raw['location'] ?? [];
                if (!isset($loc['latitude'], $loc['longitude'])) {
                    break;
                }

                return new IncomingMessage(...$base, type: IncomingMessage::TYPE_LOCATION, location: array_filter([
                    'latitude' => (float) $loc['latitude'],
                    'longitude' => (float) $loc['longitude'],
                    'name' => $loc['name'] ?? null,
                    'address' => $loc['address'] ?? null,
                ], static fn ($v) => null !== $v));
        }

        return new IncomingMessage(...$base, type: IncomingMessage::TYPE_UNSUPPORTED);
    }
}
