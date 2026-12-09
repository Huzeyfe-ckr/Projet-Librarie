<?php

namespace App\Tests\Functional;

use App\Entity\Announcement;
use App\Enum\AnnouncementStatus;
use App\Enum\ExchangeStatus;
use App\Factory\AnnouncementFactory;
use App\Factory\BookFactory;
use App\Factory\ExchangeFactory;
use App\Factory\MessageFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;

/**
 * Administration (EasyAdmin) : pas de suppression définitive (le site utilise la suppression douce),
 * et pas de modification qui contournerait les règles métier (échanges, statut des annonces).
 */
final class AdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    #[DataProvider('crudUrls')]
    public function testListsHaveNoDeleteAction(string $url): void
    {
        $client = self::createClient();
        AnnouncementFactory::createOne();
        $client->loginUser(UserFactory::new()->admin()->create());

        $crawler = $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.action-delete, .action-batchDelete'), 'Le bouton « Supprimer » ne doit pas apparaître.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function crudUrls(): iterable
    {
        foreach (['announcement', 'book', 'book-page', 'comment', 'exchange', 'message', 'user', 'wishlist'] as $crud) {
            yield $crud => ['/admin/'.$crud];
        }
    }

    /**
     * Le cas qui provoquait l'erreur 500 (clé étrangère) : une annonce qui a des livres.
     */
    public function testAnnouncementCannotBeDeletedEvenByForgingTheRequest(): void
    {
        $client = self::createClient();
        $announcement = AnnouncementFactory::createOne();
        BookFactory::createOne(['announcement' => $announcement]);
        $id = $announcement->getId();
        $client->loginUser(UserFactory::new()->admin()->create());

        $client->request('POST', '/admin/announcement/'.$id.'/delete');

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull(self::getContainer()->get('doctrine')->getRepository(Announcement::class)->find($id));
    }

    /**
     * Les contenus créés par les membres ne se fabriquent pas depuis l'admin.
     */
    #[DataProvider('crudWithoutCreation')]
    public function testCreationIsDisabled(string $crud): void
    {
        $client = $this->adminClient();

        $crawler = $client->request('GET', '/admin/'.$crud);
        self::assertCount(0, $crawler->filter('.action-new'), 'Le bouton « Créer » ne doit pas apparaître.');

        $client->request('GET', '/admin/'.$crud.'/new');
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function crudWithoutCreation(): iterable
    {
        foreach (['exchange', 'message', 'comment', 'wishlist', 'book-page'] as $crud) {
            yield $crud => [$crud];
        }
    }

    public function testExchangeIsReadOnly(): void
    {
        $client = $this->adminClient();
        $exchange = ExchangeFactory::createOne();

        $client->request('GET', '/admin/exchange/'.$exchange->getId().'/edit');
        self::assertResponseStatusCodeSame(403);

        // On peut toujours consulter l'échange
        $client->request('GET', '/admin/exchange/'.$exchange->getId());
        self::assertResponseIsSuccessful();
    }

    public function testAnnouncementStatusIsNotEditable(): void
    {
        $client = $this->adminClient();
        $announcement = AnnouncementFactory::createOne();

        $crawler = $client->request('GET', '/admin/announcement/'.$announcement->getId().'/edit');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('select[name="Announcement[status]"][disabled]'));
    }

    public function testAdminDeactivationRefusesPendingRequestsInTheSellerName(): void
    {
        $client = $this->adminClient();
        $seller = UserFactory::createOne(['email' => 'vendeur@bookshare.test']);
        $buyer = UserFactory::createOne(['email' => 'acheteur@bookshare.test']);
        $announcement = AnnouncementFactory::createOne(['user' => $seller]);
        $exchange = ExchangeFactory::createOne(['announcement' => $announcement, 'requester' => $buyer]);
        MessageFactory::createOne(['exchange' => $exchange, 'sender' => $buyer, 'content' => 'Bonjour !']);

        $this->submitDeactivation($client, $announcement);
        refresh($announcement);
        refresh($exchange);

        self::assertNotNull($announcement->getInactivatedAt());
        self::assertSame(ExchangeStatus::Refused, $exchange->getStatus());

        // L'email part vers l'acheteur (avant la correction, il partait vers le vendeur)
        self::assertEmailCount(1);
        self::assertEmailAddressContains(self::getMailerMessage(), 'to', 'acheteur@bookshare.test');

        // Le message de refus est signé par le vendeur, pas par l'admin
        MessageFactory::assert()->exists(['exchange' => $exchange, 'sender' => $seller, 'content' => '✕ Demande refusée.']);
    }

    public function testAdminCannotDeactivateReservedAnnouncement(): void
    {
        $client = $this->adminClient();
        $announcement = AnnouncementFactory::createOne(['status' => AnnouncementStatus::Reserved, 'title' => 'Avant']);

        $this->submitDeactivation($client, $announcement, ['Announcement[title]' => 'Après']);
        refresh($announcement);

        self::assertNull($announcement->getInactivatedAt(), 'Une annonce réservée reste en ligne.');
        self::assertSame('Après', $announcement->getTitle(), 'Les autres modifications sont bien enregistrées.');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Cette annonce est réservée');
    }

    private function adminClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());

        return $client;
    }

    /**
     * @param array<string, string> $otherFields
     */
    private function submitDeactivation(KernelBrowser $client, Announcement $announcement, array $otherFields = []): void
    {
        $crawler = $client->request('GET', '/admin/announcement/'.$announcement->getId().'/edit');
        $form = $crawler->filter('form[name="Announcement"]')->form();
        $client->submit($form, ['Announcement[inactivatedAt]' => (new \DateTimeImmutable())->format('Y-m-d\TH:i')] + $otherFields);
        self::assertResponseRedirects();
    }
}
