<?php

namespace App\Core\Message;

/**
 * Respuesta del núcleo, independiente del canal.
 *
 * Cada adaptador decide cómo mostrarla: en WhatsApp, un texto con botones o una lista;
 * en la web, burbujas y botones HTML. En la fase 0 solo se usa el texto.
 */
final readonly class OutgoingReply
{
    public function __construct(
        public string $text,
    ) {
    }
}
