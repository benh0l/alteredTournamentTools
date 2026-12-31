<?php

declare(strict_types=1);

namespace App\Service;

use App\DTO\TournamentMessageRecipients;
use App\Entity\Tournament;
use App\Entity\TournamentMessage;
use App\Entity\User;
use App\Exception\TournamentMessageException;
use App\Message\SendTournamentPlayerEmailMessage;
use App\Repository\RegistrationRepository;
use App\Repository\TournamentMessageRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Emails from an organizer to the players registered in their tournament.
 */
final class TournamentMessagingService
{
    public const DAILY_LIMIT = 5;

    public function __construct(
        private readonly RegistrationRepository $registrationRepository,
        private readonly TournamentMessageRepository $messageRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly MessageBusInterface $messageBus,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Every registered player (both teammates in 2v2), except those without a real
     * address and those who turned email notifications off.
     */
    public function getRecipients(Tournament $tournament): TournamentMessageRecipients
    {
        $users = [];
        $withoutEmail = 0;
        $optedOut = 0;

        foreach ($this->registrationRepository->findByTournamentWithPlayer($tournament) as $registration) {
            foreach ($registration->getMembers() as $member) {
                if (!$member->hasRealEmail()) {
                    ++$withoutEmail;
                } elseif (!$member->isEmailNotificationEnabled()) {
                    ++$optedOut;
                } else {
                    $users[] = $member;
                }
            }
        }

        return new TournamentMessageRecipients($users, $withoutEmail, $optedOut);
    }

    /**
     * Messages that can still be sent for this tournament, over a sliding 24-hour window.
     */
    public function getRemainingCount(Tournament $tournament): int
    {
        return max(0, self::DAILY_LIMIT - $this->messageRepository->countSince($tournament, new \DateTimeImmutable('-24 hours')));
    }

    /**
     * @throws TournamentMessageException if the limit is reached or nobody can receive the message
     */
    public function send(Tournament $tournament, User $sender, string $subject, string $body, bool $replyToSender): TournamentMessage
    {
        $recipients = $this->getRecipients($tournament);
        if ($recipients->users === []) {
            throw TournamentMessageException::noRecipient();
        }

        $message = new TournamentMessage($tournament, $sender, $subject, $body, $replyToSender, \count($recipients->users));

        $accepted = $this->entityManager->wrapInTransaction(function () use ($tournament, $message): bool {
            // Serializes concurrent submissions (double click, two tabs) so the limit holds
            $this->entityManager->lock($tournament, LockMode::PESSIMISTIC_WRITE);

            if ($this->getRemainingCount($tournament) === 0) {
                return false;
            }

            $this->entityManager->persist($message);

            return true;
        });

        if (!$accepted) {
            throw TournamentMessageException::limitReached();
        }

        // After the commit: the worker must be able to read the message
        foreach ($recipients->users as $user) {
            $this->messageBus->dispatch(new SendTournamentPlayerEmailMessage((int) $message->getId(), (int) $user->getId()));
        }

        $this->logger->info('Tournament message queued', [
            'tournament_id' => $tournament->getId(),
            'sender_id' => $sender->getId(),
            'recipient_count' => $message->getRecipientCount(),
        ]);

        return $message;
    }
}
