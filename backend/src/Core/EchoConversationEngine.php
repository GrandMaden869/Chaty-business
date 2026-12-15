<?php

namespace App\Core;

use App\Core\Message\IncomingMessage;
use App\Core\Message\OutgoingReply;

/**
 * Motor de la fase 0: devuelve lo que el cliente escribió, para probar el circuito completo.
 */
final class EchoConversationEngine implements ConversationEngine
{
    public function reply(IncomingMessage $message): ?OutgoingReply
    {
        return match ($message->type) {
            IncomingMessage::TYPE_TEXT, IncomingMessage::TYPE_OPTION => new OutgoingReply('Eco: '.$message->text),
            IncomingMessage::TYPE_LOCATION => new OutgoingReply(\sprintf(
                'Eco: recibí tu ubicación (%s, %s)',
                $message->location['latitude'],
                $message->location['longitude'],
            )),
            default => new OutgoingReply('Eco: por ahora solo entiendo texto.'),
        };
    }
}
