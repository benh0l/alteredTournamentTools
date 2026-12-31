<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Entity\User;
use App\Tests\Support\TeamFixturesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ResetPasswordControllerTest extends WebTestCase
{
    use TeamFixturesTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->getConnection()->rollBack();
        }
        parent::tearDown();
    }

    public function testLinkInTheEmailLetsTheUserChooseANewPassword(): void
    {
        $user = $this->createUser($this->em, 'Alice');
        $this->em->flush();

        $crawler = $this->client->request('GET', '/reset-password');
        $this->client->submit($crawler->filter('form[name="reset_password_request_form"]')->form([
            'reset_password_request_form[email]' => $user->getEmail(),
        ]));
        $this->assertResponseRedirects('/reset-password/check-email');

        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $html = (string) $email->getHtmlBody();
        $this->assertDoesNotMatchRegularExpression('/\bemail\.[a-z_]/', strip_tags($html));
        $link = (new Crawler($html))->filter('a')->attr('href');
        $this->assertNotNull($link);
        $this->assertStringContainsString($link, (string) $email->getTextBody());

        $this->client->request('GET', $link);
        $this->assertResponseRedirects('/reset-password/reset');
        $crawler = $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('form[name="change_password_form"]')->form([
            'change_password_form[plainPassword][first]' => 'Nouveau-Passe-2027!',
            'change_password_form[plainPassword][second]' => 'Nouveau-Passe-2027!',
        ]));
        $this->assertResponseRedirects('/login');

        $user = $this->em->find(User::class, $user->getId());
        $this->assertNotNull($user);
        $this->assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'Nouveau-Passe-2027!'));

        // The link only works once
        $this->client->request('GET', $link);
        $this->assertResponseRedirects('/reset-password');
    }
}
