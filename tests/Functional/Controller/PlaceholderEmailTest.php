<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Registration;
use App\Entity\Tournament;
use App\Entity\User;
use App\Event\PlayerDroppedEvent;
use App\EventSubscriber\PlayerDroppedSubscriber;
use App\Message\SendRegistrationRemovalMessage;
use App\Message\SendTournamentReminderMessage;
use App\Service\NotificationService;
use App\Service\RegistrationEmailService;
use App\Tests\Support\TeamFixturesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Event\SendMessageToTransportsEvent;

/**
 * Automatic emails are sent to real addresses only, never to the generated ones of guests.
 */
final class PlaceholderEmailTest extends WebTestCase
{
    use TeamFixturesTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $organizer;
    private User $player;
    private Tournament $tournament;
    private Registration $team;

    /** @var \ArrayObject<int, object> */
    private \ArrayObject $queued;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();

        $this->queued = $queued = new \ArrayObject();
        static::getContainer()->get('event_dispatcher')->addListener(
            SendMessageToTransportsEvent::class,
            static function (SendMessageToTransportsEvent $event) use ($queued): void {
                $queued->append($event->getEnvelope()->getMessage());
            },
        );

        // A team with one reachable player and one guest without address
        $this->organizer = $this->createUser($this->em, 'Orga');
        $this->player = $this->createUser($this->em, 'Alice');
        $guest = $this->createUser($this->em, 'Invite')
            ->setIsGuest(true)
            ->setEmail('guest-' . bin2hex(random_bytes(6)) . User::PLACEHOLDER_EMAIL_DOMAIN);
        $this->tournament = $this->createTournament($this->em, $this->organizer, 2);
        $this->team = (new Registration($this->tournament, $this->player))->setPartner($guest);
        $this->em->persist($this->team);
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }
        parent::tearDown();
    }

    public function testRegistrationConfirmation(): void
    {
        static::getContainer()->get(RegistrationEmailService::class)->sendConfirmationEmail($this->team);

        $this->assertOnlyThePlayerWasEmailed();
    }

    public function testDropByOrganizer(): void
    {
        static::getContainer()->get(PlayerDroppedSubscriber::class)
            ->onPlayerDropped(new PlayerDroppedEvent($this->team, byOrganizer: true));

        $this->assertOnlyThePlayerWasEmailed();
    }

    public function testReminders(): void
    {
        static::getContainer()->get(NotificationService::class)->queueRoundStartNotifications($this->tournament, 1);

        $jobs = $this->queuedOf(SendTournamentReminderMessage::class);
        $this->assertCount(1, $jobs);
        $this->assertSame($this->player->getId(), $jobs[0]->getUserId());
    }

    public function testRemovalByOrganizer(): void
    {
        $this->client->loginUser($this->organizer);
        $crawler = $this->client->request('GET', '/tournaments/' . $this->tournament->getId() . '/registrations');
        $form = $crawler->filter('form[action$="/registrations/' . $this->team->getId() . '/remove"]');
        $this->assertCount(1, $form);
        $this->client->submit($form->form());
        $this->assertResponseRedirects();

        $jobs = $this->queuedOf(SendRegistrationRemovalMessage::class);
        $this->assertCount(1, $jobs);
        $this->assertSame($this->player->getEmail(), $jobs[0]->getPlayerEmail());
    }

    private function assertOnlyThePlayerWasEmailed(): void
    {
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertNotNull($email);
        $this->assertEmailAddressContains($email, 'To', $this->player->getEmail());
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function queuedOf(string $class): array
    {
        return array_values(array_filter($this->queued->getArrayCopy(), static fn (object $m): bool => $m instanceof $class));
    }
}
