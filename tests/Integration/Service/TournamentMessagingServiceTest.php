<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Registration;
use App\Entity\Tournament;
use App\Entity\TournamentMessage;
use App\Entity\User;
use App\Exception\TournamentMessageException;
use App\Message\SendTournamentPlayerEmailMessage;
use App\MessageHandler\SendTournamentPlayerEmailHandler;
use App\Repository\RegistrationRepository;
use App\Repository\TournamentMessageRepository;
use App\Repository\UserRepository;
use App\Service\AccountDeletionService;
use App\Service\TournamentMessagingService;
use App\Tests\Support\TeamFixturesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bridge\Twig\Mime\BodyRenderer;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class TournamentMessagingServiceTest extends KernelTestCase
{
    use TeamFixturesTrait;

    private EntityManagerInterface $em;
    private TournamentMessagingService $service;

    /** @var \ArrayObject<int, object> */
    private \ArrayObject $queued;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();

        $this->queued = $queued = new \ArrayObject();
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static function (object $message) use ($queued): Envelope {
            $queued->append($message);

            return new Envelope($message);
        });

        $this->service = new TournamentMessagingService(
            $container->get(RegistrationRepository::class),
            $container->get(TournamentMessageRepository::class),
            $this->em,
            $bus,
            new NullLogger(),
        );
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }
        parent::tearDown();
    }

    public function testOnlyReachablePlayersAreQueued(): void
    {
        $organizer = $this->createUser($this->em, 'Orga');
        $tournament = $this->createTournament($this->em, $organizer, 2);
        $captain = $this->createUser($this->em, 'Alice');
        $partner = $this->createUser($this->em, 'Bob');
        $imported = $this->createUser($this->em, 'Importe')->setIsGuest(true);
        $optedOut = $this->createUser($this->em, 'Muet');
        $optedOut->setNotificationPreferences(['channels' => ['email' => false, 'push' => true]]);
        $this->register($tournament, $captain, $partner);
        $this->register($tournament, $imported, $this->createPlaceholderGuest());
        $this->register($tournament, $optedOut);
        $this->em->flush();

        $message = $this->service->send($tournament, $organizer, 'Info', 'Bonjour', false);

        $ids = array_map(static fn (object $job): ?int => $job instanceof SendTournamentPlayerEmailMessage ? $job->userId : null, $this->queued->getArrayCopy());
        $this->assertEqualsCanonicalizing([$captain->getId(), $partner->getId(), $imported->getId()], $ids);
        $this->assertSame(3, $message->getRecipientCount());
        $recipients = $this->service->getRecipients($tournament);
        $this->assertSame(1, $recipients->withoutEmailCount);
        $this->assertSame(1, $recipients->optedOutCount);
    }

    public function testNothingIsSavedWithoutReachablePlayer(): void
    {
        $organizer = $this->createUser($this->em, 'Orga');
        $tournament = $this->createTournament($this->em, $organizer);
        $this->register($tournament, $this->createPlaceholderGuest());
        $this->em->flush();

        try {
            $this->service->send($tournament, $organizer, 'Info', 'Bonjour', false);
            $this->fail('An exception was expected.');
        } catch (TournamentMessageException $e) {
            $this->assertSame('flash.error.tournament_message.no_recipient', $e->getMessage());
        }
        $this->assertSame(TournamentMessagingService::DAILY_LIMIT, $this->service->getRemainingCount($tournament));
    }

    public function testLimitIsPerTournamentAndOverTwentyFourHours(): void
    {
        $organizer = $this->createUser($this->em, 'Orga');
        $player = $this->createUser($this->em, 'Alice');
        $tournament = $this->createTournament($this->em, $organizer);
        $other = $this->createTournament($this->em, $organizer);
        $this->register($tournament, $player);
        $this->register($other, $player);
        $this->em->flush();

        for ($i = 0; $i < TournamentMessagingService::DAILY_LIMIT; ++$i) {
            $this->service->send($tournament, $organizer, 'Info', 'Bonjour', false);
        }
        $this->assertSame(0, $this->service->getRemainingCount($tournament));
        $this->assertSame(TournamentMessagingService::DAILY_LIMIT, $this->service->getRemainingCount($other));

        try {
            $this->service->send($tournament, $organizer, 'Info', 'Bonjour', false);
            $this->fail('An exception was expected.');
        } catch (TournamentMessageException $e) {
            $this->assertSame('flash.error.tournament_message.limit_reached', $e->getMessage());
        }
        $this->assertCount(TournamentMessagingService::DAILY_LIMIT, $this->queued);

        $this->em->getConnection()->executeStatement(
            "UPDATE tournament_messages SET sent_at = sent_at - INTERVAL '25 hours' WHERE tournament_id = ?",
            [$tournament->getId()],
        );
        $this->assertSame(TournamentMessagingService::DAILY_LIMIT, $this->service->getRemainingCount($tournament));
    }

    public function testEmailHasOneRecipientEscapedBodyAndNoReplyAddressByDefault(): void
    {
        $organizer = $this->createUser($this->em, 'Orga');
        $player = $this->createUser($this->em, 'Alice');

        $email = $this->handle($organizer, $player, false);

        $this->assertInstanceOf(TemplatedEmail::class, $email);
        $this->assertCount(1, $email->getTo());
        $this->assertSame($player->getEmail(), $email->getTo()[0]->getAddress());
        $this->assertSame([], $email->getReplyTo());
        $this->assertSame('sender@example.com', $email->getFrom()[0]->getAddress());
        $this->assertSame('[Tournoi test 1v1] Info', $email->getSubject());

        (new BodyRenderer(static::getContainer()->get('twig')))->render($email);
        $html = (string) $email->getHtmlBody();
        $text = (string) $email->getTextBody();
        $this->assertStringContainsString("Salle B<br />\n&lt;script&gt;l&#039;alerte&lt;/script&gt;", $html);
        $this->assertStringContainsString("Salle B\n<script>l'alerte</script>", $text);
        $this->assertStringNotContainsString($organizer->getEmail(), $html . $text);
    }

    public function testReplyToIsTheSenderWhenAllowed(): void
    {
        $organizer = $this->createUser($this->em, 'Orga');

        $email = $this->handle($organizer, $this->createUser($this->em, 'Alice'), true);

        $this->assertInstanceOf(TemplatedEmail::class, $email);
        $this->assertSame($organizer->getEmail(), $email->getReplyTo()[0]->getAddress());
    }

    public function testPlaceholderAddressIsNeverEmailed(): void
    {
        $this->assertNull($this->handle($this->createUser($this->em, 'Orga'), $this->createPlaceholderGuest(), false));
    }

    public function testSentMessagesAreInTheSenderDataExport(): void
    {
        $organizer = $this->createUser($this->em, 'Orga');
        $tournament = $this->createTournament($this->em, $organizer);
        $this->em->persist(new TournamentMessage($tournament, $organizer, 'Info', 'Bonjour', false, 4));
        $this->em->flush();

        $export = static::getContainer()->get(AccountDeletionService::class)->exportUserData($organizer);

        $this->assertSame('Info', $export['tournament_messages_sent'][0]['subject']);
        $this->assertSame(4, $export['tournament_messages_sent'][0]['recipient_count']);
    }

    /**
     * Run the handler for one player and return the email given to the mailer, if any.
     */
    private function handle(User $sender, User $player, bool $replyToSender): ?TemplatedEmail
    {
        $message = new TournamentMessage(
            $this->createTournament($this->em, $sender),
            $sender,
            'Info',
            "Salle B\n<script>l'alerte</script>",
            $replyToSender,
            1,
        );
        $this->em->persist($message);
        $this->em->flush();

        $sent = null;
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function (TemplatedEmail $email) use (&$sent): void {
            $sent = $email;
        });
        $container = static::getContainer();
        $handler = new SendTournamentPlayerEmailHandler(
            $container->get(TournamentMessageRepository::class),
            $container->get(UserRepository::class),
            $mailer,
            $container->get(UrlGeneratorInterface::class),
            new NullLogger(),
            'sender@example.com',
        );
        $handler(new SendTournamentPlayerEmailMessage((int) $message->getId(), (int) $player->getId()));

        return $sent;
    }

    private function register(Tournament $tournament, User $player, ?User $partner = null): void
    {
        $this->em->persist((new Registration($tournament, $player))->setPartner($partner));
    }

    private function createPlaceholderGuest(): User
    {
        return $this->createUser($this->em, 'Invite')
            ->setIsGuest(true)
            ->setEmail('guest-' . bin2hex(random_bytes(6)) . User::PLACEHOLDER_EMAIL_DOMAIN);
    }
}
