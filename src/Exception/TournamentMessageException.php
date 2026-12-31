<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * An organizer's email to the players cannot be sent. The message is a translation key.
 */
final class TournamentMessageException extends \DomainException
{
    public static function limitReached(): self
    {
        return new self('flash.error.tournament_message.limit_reached');
    }

    public static function noRecipient(): self
    {
        return new self('flash.error.tournament_message.no_recipient');
    }
}
