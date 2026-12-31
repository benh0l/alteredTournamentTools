<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Send one organizer's message to one player. Only ids are queued, never email addresses.
 */
final readonly class SendTournamentPlayerEmailMessage
{
    public function __construct(
        public int $tournamentMessageId,
        public int $userId,
    ) {
    }
}
