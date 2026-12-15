<?php

namespace App\Channel\WhatsApp;

use App\Core\Message\OutgoingReply;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Envía mensajes por la WhatsApp Cloud API (Graph API de Meta).
 *
 * Usa el cliente HTTP "whatsapp.graph.client" (config/packages/http_client.yaml),
 * que ya lleva la URL base y el token de acceso.
 */
final class WhatsAppClient
{
    public function __construct(
        private readonly HttpClientInterface $whatsappGraphClient,
        #[Autowire(env: 'WHATSAPP_GRAPH_VERSION')]
        private readonly string $graphVersion,
    ) {
    }

    /**
     * @param string $phoneNumberId número del negocio que envía (phone_number_id)
     * @param string $to            número del cliente (wa_id)
     */
    public function send(string $phoneNumberId, string $to, OutgoingReply $reply): void
    {
        $response = $this->whatsappGraphClient->request('POST', \sprintf('%s/%s/messages', $this->graphVersion, $phoneNumberId), [
            'json' => [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => 'text',
                'text' => ['preview_url' => false, 'body' => $reply->text],
            ],
        ]);

        // Lanza una excepción si Meta responde con un error (4xx/5xx).
        $response->getContent();
    }
}
