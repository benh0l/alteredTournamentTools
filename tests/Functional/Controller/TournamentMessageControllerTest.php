<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\Registration;
use App\Entity\Tournament;
use App\Entity\TournamentMessage;
use App\Entity\User;
use App\Repository\TournamentMessageRepository;
use App\Service\TournamentMessagingService;
use App\Tests\Support\TeamFixturesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Organizer emailing the players of their tournament, from the web page.
 */
final class TournamentMessageControllerTest extends WebTestCase
{
    use TeamFixturesTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $organizer;
    private Tournament $tournament;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();

        $this->organizer = $this->createUser($this->em, 'Orga');
        $this->tournament = $this->createTournament($this->em, $this->organizer);
        $this->em->persist(new Registration($this->tournament, $this->createUser($this->em, 'Alice')));
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }
        parent::tearDown();
    }

    public function testOrganizerSendsAMessageAndSeesItInTheHistory(): void
    {
        $this->client->loginUser($this->organizer);
        $this->submit('Changement de salle', "Rendez-vous salle B\n<b>à 9h</b>");

        $this->assertResponseRedirects($this->url());
        $messages = $this->messages();
        $this->assertCount(1, $messages);
        $this->assertSame(1, $messages[0]->getRecipientCount());
        $this->assertFalse($messages[0]->isReplyToSender());

        $this->client->followRedirect();
        $this->assertSelectorTextContains('details', 'Changement de salle');
        $this->assertStringContainsString('&lt;b&gt;', (string) $this->client->getResponse()->getContent());
    }

    public function testEmptyMessageIsRejectedWithTranslatedErrors(): void
    {
        $this->client->loginUser($this->organizer);
        $this->submit('', '');

        $this->assertResponseStatusCodeSame(422);
        $this->assertCount(0, $this->messages());
        $translator = static::getContainer()->get('translator');
        $this->assertSelectorTextContains('form[name="tournament_message"]', $translator->trans('tournament.messages.subject_required', locale: 'en'));
        $this->assertSelectorTextContains('form[name="tournament_message"]', $translator->trans('tournament.messages.body_required', locale: 'en'));
    }

    public function testTooLongSubjectShowsTheLimit(): void
    {
        $this->client->loginUser($this->organizer);
        $this->submit(str_repeat('a', 151), 'Bonjour');

        $this->assertResponseStatusCodeSame(422);
        $this->assertCount(0, $this->messages());
        $this->assertSelectorTextContains('form[name="tournament_message"] .text-red-600', '150');
    }

    public function testSubmittingOverTheLimitKeepsTheTypedText(): void
    {
        for ($i = 0; $i < TournamentMessagingService::DAILY_LIMIT; ++$i) {
            $this->em->persist(new TournamentMessage($this->tournament, $this->organizer, 'Info', 'Texte', false, 1));
        }
        $this->em->flush();

        $this->client->loginUser($this->organizer);
        $this->submit('Un de trop', 'Mon texte');

        $this->assertResponseStatusCodeSame(422);
        $this->assertCount(TournamentMessagingService::DAILY_LIMIT, $this->messages());
        $this->assertInputValueSame('tournament_message[subject]', 'Un de trop');
        $this->assertSelectorExists('form[name="tournament_message"] button[disabled]');
    }

    public function testOtherUsersCannotAccessThePage(): void
    {
        $other = $this->createUser($this->em, 'Mallory');
        $this->em->flush();

        $this->client->loginUser($other);
        $this->client->request('GET', $this->url());
        $this->assertResponseStatusCodeSame(403);

        $this->client->request('POST', $this->url(), ['tournament_message' => ['subject' => 'x', 'body' => 'y']]);
        $this->assertResponseStatusCodeSame(403);
        $this->assertCount(0, $this->messages());
    }

    public function testRegistrationsPageLinksToTheMessagesPage(): void
    {
        $this->client->loginUser($this->organizer);
        $this->client->request('GET', '/tournaments/' . $this->tournament->getId() . '/registrations');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('a[href="' . $this->url() . '"]');
    }

    private function url(): string
    {
        return '/tournaments/' . $this->tournament->getId() . '/messages';
    }

    private function submit(string $subject, string $body): void
    {
        $crawler = $this->client->request('GET', $this->url());
        $this->assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('form[name="tournament_message"]')->form([
            'tournament_message[subject]' => $subject,
            'tournament_message[body]' => $body,
        ]));
    }

    /**
     * @return TournamentMessage[]
     */
    private function messages(): array
    {
        return static::getContainer()->get(TournamentMessageRepository::class)->findByTournament($this->tournament);
    }
}
