<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TournamentMessageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Email sent by an organizer to the players of their tournament (history and daily limit).
 */
#[ORM\Entity(repositoryClass: TournamentMessageRepository::class)]
#[ORM\Table(name: 'tournament_messages')]
#[ORM\Index(name: 'idx_tournament_messages_sender', columns: ['sender_id'])]
#[ORM\Index(name: 'idx_tournament_messages_tournament_sent_at', columns: ['tournament_id', 'sent_at'])]
class TournamentMessage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'sent_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $sentAt;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Tournament::class)]
        #[ORM\JoinColumn(name: 'tournament_id', nullable: false, onDelete: 'CASCADE')]
        private Tournament $tournament,
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'sender_id', nullable: true, onDelete: 'SET NULL')]
        private ?User $sender,
        #[ORM\Column(type: Types::STRING, length: 150)]
        private string $subject,
        #[ORM\Column(type: Types::TEXT)]
        private string $body,
        /** Whether players can reply to the sender, which reveals the sender's address to them. */
        #[ORM\Column(name: 'reply_to_sender', type: Types::BOOLEAN)]
        private bool $replyToSender,
        #[ORM\Column(name: 'recipient_count', type: Types::INTEGER)]
        private int $recipientCount,
    ) {
        $this->sentAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTournament(): Tournament
    {
        return $this->tournament;
    }

    public function getSender(): ?User
    {
        return $this->sender;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function isReplyToSender(): bool
    {
        return $this->replyToSender;
    }

    public function getRecipientCount(): int
    {
        return $this->recipientCount;
    }

    public function getSentAt(): \DateTimeImmutable
    {
        return $this->sentAt;
    }
}
