<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\User;
use App\Tests\Support\TeamFixturesTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Player searches must not reveal email addresses, nor let anyone guess them piece by piece.
 */
final class PlayerSearchTest extends WebTestCase
{
    use TeamFixturesTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $player;

    /** @var array<string, string> */
    private array $urls;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();

        $organizer = $this->createUser($this->em, 'Orga');
        $tournament = $this->createTournament($this->em, $organizer);
        $this->player = $this->createUser($this->em, 'Zorglub')->setEmail('secret.adresse@exemple-prive.test');
        $this->em->flush();

        $this->client->loginUser($organizer);
        $this->urls = [
            'organizer' => '/tournaments/' . $tournament->getId() . '/registrations/search-users',
            'profile' => '/profile/search-players',
        ];
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }
        parent::tearDown();
    }

    #[DataProvider('searches')]
    public function testPartOfPseudoFindsThePlayerWithoutTheirAddress(string $search): void
    {
        $this->assertSame([$this->player->getPseudo()], $this->search($search, 'zorgl'));
    }

    #[DataProvider('searches')]
    public function testCompleteAddressFindsThePlayer(string $search): void
    {
        $this->assertSame([$this->player->getPseudo()], $this->search($search, 'Secret.Adresse@exemple-prive.test'));
    }

    #[DataProvider('searches')]
    public function testPartOfAddressFindsNobody(string $search): void
    {
        foreach (['exemple-prive', 'secret.adresse', 'secret.adresse@exemple-prive.tes', '%%', 'secret%'] as $query) {
            $this->assertSame([], $this->search($search, $query), $query);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function searches(): iterable
    {
        yield 'organizer adding a player' => ['organizer'];
        yield 'head to head' => ['profile'];
    }

    /**
     * @return list<string> pseudos found
     */
    private function search(string $search, string $query): array
    {
        $this->client->request('GET', $this->urls[$search], ['q' => $query]);
        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringNotContainsString('exemple-prive', $content);
        $data = json_decode($content, true, flags: \JSON_THROW_ON_ERROR);

        return array_column($data['users'] ?? $data, 'pseudo');
    }
}
