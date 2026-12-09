<?php

namespace App\Tests\Service;

use App\Enum\AnnouncementStatus;
use App\Enum\ExchangeStatus;
use App\Exception\AnnouncementException;
use App\Factory\AnnouncementFactory;
use App\Factory\ExchangeFactory;
use App\Service\AnnouncementPublisher;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Retrait d'une annonce : demandes en attente refusées, et refus si l'annonce est réservée.
 */
final class AnnouncementPublisherTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private AnnouncementPublisher $publisher;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->publisher = self::getContainer()->get(AnnouncementPublisher::class);
    }

    public function testDeactivateRefusesPendingRequests(): void
    {
        $announcement = AnnouncementFactory::createOne();
        $pending = ExchangeFactory::createOne(['announcement' => $announcement]);

        $this->publisher->deactivate($announcement);

        self::assertNotNull($announcement->getInactivatedAt());
        self::assertSame(ExchangeStatus::Refused, $pending->getStatus());
    }

    /**
     * Le vendeur a accepté une demande dans une autre requête : en mémoire l'annonce paraît
     * encore disponible, mais deactivate() la relit sous verrou et refuse de la retirer.
     */
    public function testDeactivateRereadsAnnouncementReservedByAnotherRequest(): void
    {
        $announcement = AnnouncementFactory::createOne();
        $accepted = ExchangeFactory::createOne(['announcement' => $announcement]);

        $connection = self::getContainer()->get('doctrine')->getConnection();
        $connection->update('announcement', ['status' => AnnouncementStatus::Reserved->value], ['id' => $announcement->getId()]);
        $connection->update('exchange', ['status' => ExchangeStatus::Accepted->value], ['id' => $accepted->getId()]);
        self::assertSame(AnnouncementStatus::Available, $announcement->getStatus(), 'en mémoire, l\'annonce paraît encore disponible');

        try {
            $this->publisher->deactivate($announcement);
            self::fail('Une annonce réservée ne doit pas pouvoir être retirée.');
        } catch (AnnouncementException) {
        }

        self::assertNull($announcement->getInactivatedAt());
        self::assertSame(AnnouncementStatus::Reserved, $announcement->getStatus());
    }
}
