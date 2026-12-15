<?php

namespace App\Channel\WhatsApp;

use App\Core\ConversationEngine;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Webhook de WhatsApp.
 *
 * GET  → verificación inicial que hace Meta al configurar el webhook.
 * POST → mensajes entrantes. Se verifica la firma, se traduce al formato común,
 *        el núcleo responde y la respuesta se envía por la Cloud API.
 *
 * Fase 0: el procesamiento es síncrono. En la fase 1 pasa a una cola (Messenger + Redis)
 * para responder 200 a Meta de inmediato, y se añade la deduplicación por id de mensaje.
 */
final class WhatsAppWebhookController
{
    public function __construct(
        private readonly WhatsAppSignatureVerifier $signatureVerifier,
        private readonly WhatsAppPayloadMapper $mapper,
        private readonly ConversationEngine $engine,
        private readonly WhatsAppClient $client,
        private readonly LoggerInterface $logger,
        #[\SensitiveParameter]
        #[Autowire(env: 'WHATSAPP_VERIFY_TOKEN')]
        private readonly string $verifyToken,
    ) {
    }

    #[Route('/webhook/whatsapp', name: 'whatsapp_webhook_verify', methods: ['GET'])]
    public function verify(Request $request): Response
    {
        // PHP convierte los parámetros "hub.mode", "hub.verify_token"... en "hub_mode", "hub_verify_token"...
        $mode = $request->query->getString('hub_mode');
        $token = $request->query->getString('hub_verify_token');
        $challenge = $request->query->getString('hub_challenge');

        if ('subscribe' === $mode && '' !== $this->verifyToken && hash_equals($this->verifyToken, $token)) {
            return new Response($challenge, Response::HTTP_OK, ['Content-Type' => 'text/plain']);
        }

        return new Response('', Response::HTTP_FORBIDDEN);
    }

    #[Route('/webhook/whatsapp', name: 'whatsapp_webhook_receive', methods: ['POST'])]
    public function receive(Request $request): Response
    {
        $rawBody = $request->getContent();

        if (!$this->signatureVerifier->isValid($rawBody, $request->headers->get('X-Hub-Signature-256'))) {
            $this->logger->warning('Webhook de WhatsApp con firma inválida.');

            return new Response('', Response::HTTP_FORBIDDEN);
        }

        try {
            $payload = json_decode($rawBody, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        foreach ($this->mapper->map(\is_array($payload) ? $payload : []) as $message) {
            try {
                $reply = $this->engine->reply($message);
                if (null !== $reply) {
                    $this->client->send($message->channelId, $message->customerId, $reply);
                }
            } catch (\Throwable $e) {
                // Se registra y se sigue: si devolvemos un error, Meta reintenta el webhook entero.
                $this->logger->error('No se pudo responder un mensaje de WhatsApp.', [
                    'message_id' => $message->messageId,
                    'exception' => $e,
                ]);
            }
        }

        return new Response('', Response::HTTP_OK);
    }
}
