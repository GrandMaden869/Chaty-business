<?php

namespace App\Core;

use App\Core\Message\IncomingMessage;
use App\Core\Message\OutgoingReply;

/**
 * Contrato del motor de conversación (el "cerebro").
 *
 * Fase 0: EchoConversationEngine repite el mensaje.
 * Fase 1: la implementación con IA (Claude + herramientas) sustituye al eco sin tocar los canales.
 */
interface ConversationEngine
{
    /**
     * @return OutgoingReply|null null cuando no hay nada que responder
     */
    public function reply(IncomingMessage $message): ?OutgoingReply;
}
