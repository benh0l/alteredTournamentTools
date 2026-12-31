<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\SendTournamentPlayerEmailMessage;
use App\Repository\TournamentMessageRepository;
use App\Repository\UserRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Sends an organizer's message to a single player, so that players never see each other's address.
 * Exceptions are left to Messenger, which retries.
 */
#[AsMessageHandler]
final class SendTournamentPlayerEmailHandler
{
    public function __construct(
        private readonly TournamentMessageRepository $messageRepository,
        private readonly UserRepository $userRepository,
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly LoggerInterface $logger,
        private readonly string $fromAddress,
    ) {
    }

    public function __invoke(SendTournamentPlayerEmailMessage $job): void
    {
        $message = $this->messageRepository->find($job->tournamentMessageId);
        $player = $this->userRepository->find($job->userId);

        // The tournament or the account may have been deleted since the message was queued
        if ($message === null || $player === null || !$player->hasRealEmail()) {
            $this->logger->warning('Tournament message not sent: message or recipient no longer available', [
                'tournament_message_id' => $job->tournamentMessageId,
                'user_id' => $job->userId,
            ]);

            return;
        }

        $tournament = $message->getTournament();
        $sender = $message->getSender();
        $canReply = $message->isReplyToSender() && $sender !== null && $sender->hasRealEmail();

        $email = (new TemplatedEmail())
            ->from(new Address($this->fromAddress, 'Altered Tournament Tools'))
            ->to(new Address($player->getEmail(), $player->getDisplayName()))
            ->subject(sprintf('[%s] %s', $tournament->getName(), $message->getSubject()))
            ->htmlTemplate('emails/tournament_message.html.twig')
            ->textTemplate('emails/tournament_message.txt.twig')
            ->context([
                'message' => $message,
                'player' => $player,
                'canReply' => $canReply,
                'tournamentUrl' => $this->urlGenerator->generate(
                    'tournament_show',
                    ['id' => $tournament->getId()],
                    UrlGeneratorInterface::ABSOLUTE_URL,
                ),
            ]);

        if ($canReply) {
            $email->replyTo(new Address($sender->getEmail(), $sender->getDisplayName()));
        }

        $this->mailer->send($email);
    }
}
