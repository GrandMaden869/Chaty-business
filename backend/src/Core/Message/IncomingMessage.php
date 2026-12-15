<?php

namespace App\Core\Message;

/**
 * Mensaje de un cliente, en un formato común a todos los canales.
 *
 * Los adaptadores de canal (WhatsApp, chat web...) traducen sus mensajes a esta clase;
 * el núcleo nunca ve el formato propio de cada canal.
 */
final readonly class IncomingMessage
{
    public const TYPE_TEXT = 'text';
    public const TYPE_OPTION = 'option';      // el cliente eligió un botón o una opción de lista
    public const TYPE_LOCATION = 'location';
    public const TYPE_UNSUPPORTED = 'unsupported';

    /**
     * @param string                    $channel     canal de origen, por ejemplo "whatsapp"
     * @param string                    $channelId   identificador de la cuenta del negocio en ese canal (en WhatsApp, el phone_number_id)
     * @param string                    $customerId  identificador del cliente en ese canal (en WhatsApp, su número)
     * @param string                    $messageId   identificador único del mensaje, para deduplicar
     * @param string|null               $text        texto escrito, o título de la opción elegida
     * @param string|null               $optionId    identificador de la opción elegida (TYPE_OPTION)
     * @param array{latitude: float, longitude: float, name?: string, address?: string}|null $location
     */
    public function __construct(
        public string $channel,
        public string $channelId,
        public string $customerId,
        public string $messageId,
        public string $type,
        public \DateTimeImmutable $receivedAt,
        public ?string $text = null,
        public ?string $optionId = null,
        public ?array $location = null,
        public ?string $customerName = null,
    ) {
    }
}
