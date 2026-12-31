<?php

declare(strict_types=1);

namespace App\DTO;

use App\Entity\User;

/**
 * Who receives an organizer's email, and how many players are left out and why.
 */
final readonly class TournamentMessageRecipients
{
    /**
     * @param User[] $users
     */
    public function __construct(
        public array $users,
        public int $withoutEmailCount,
        public int $optedOutCount,
    ) {
    }
}
