<?php

namespace App\Tests\Functional;

use App\Entity\Announcement;
use App\Entity\User;
use App\Factory\AnnouncementFactory;
use App\Factory\CommentFactory;
use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Questions & avis sous une annonce (CommentController).
 */
final class CommentTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private User $user;
    private Announcement $announcement;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->user = UserFactory::createOne(['username' => 'alice']);
        $this->announcement = AnnouncementFactory::createOne();
    }

    public function testUserCanPostACommentFromTheForm(): void
    {
        $this->client->loginUser($this->user);
        $crawler = $this->client->request('GET', $this->showUrl());

        $this->client->submit($crawler->filter('#comments form')->form([
            'comment[content]' => '  La couverture est-elle abîmée ?  ',
        ]));

        self::assertResponseRedirects($this->showUrl().'#comments');
        // Le contenu est enregistré sans les espaces autour
        CommentFactory::assert()->exists([
            'announcement' => $this->announcement,
            'user' => $this->user,
            'content' => 'La couverture est-elle abîmée ?',
        ]);

        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Ton avis a bien été publié.');
        self::assertSelectorTextContains('#comments .comment', 'La couverture est-elle abîmée ?');
    }

    public function testAnonymousSeesNoFormAndCannotPost(): void
    {
        $this->client->request('GET', $this->showUrl());
        self::assertSelectorNotExists('#comments form');
        self::assertSelectorTextContains('#comments', 'Connecte-toi');

        // Même en forgeant la requête : redirection vers la connexion, rien n'est enregistré
        $this->client->request('POST', $this->commentUrl(), ['comment' => ['content' => 'Bonjour', '_token' => 'x']]);
        self::assertResponseRedirects('/login');
        CommentFactory::assert()->count(0);
    }

    #[DataProvider('invalidLengths')]
    public function testCommentLengthIsChecked(string $content): void
    {
        $this->client->loginUser($this->user);

        $this->post($content);

        self::assertResponseRedirects($this->showUrl().'#comments');
        CommentFactory::assert()->count(0);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'entre 3 et 1000 caractères');
    }

    public static function invalidLengths(): iterable
    {
        yield 'trop court' => ['ab'];
        yield 'seulement des espaces' => ['      '];
        yield 'trop long' => [str_repeat('a', 1001)];
    }

    public function testInvalidCsrfTokenIsRejected(): void
    {
        $this->client->loginUser($this->user);

        $this->client->request('POST', $this->commentUrl(), ['comment' => ['content' => 'Message valide', '_token' => 'jeton-invalide']]);

        CommentFactory::assert()->count(0);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Session expirée');
    }

    public function testUnverifiedUserCannotComment(): void
    {
        $unverified = UserFactory::createOne(['isVerified' => false]);
        $this->client->loginUser($unverified);

        $this->post('Toujours disponible ?');

        CommentFactory::assert()->count(0);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Confirme d\'abord ton adresse email');
    }

    public function testCannotCommentADeactivatedAnnouncement(): void
    {
        $hidden = AnnouncementFactory::new()->inactive()->create();
        $this->client->loginUser($this->user);

        $this->client->request('POST', '/announcements/'.$hidden->getId().'/comments', ['comment' => ['content' => 'Bonjour', '_token' => 'x']]);

        self::assertResponseStatusCodeSame(404);
        CommentFactory::assert()->count(0);
    }

    public function testHiddenCommentsAreNotDisplayed(): void
    {
        CommentFactory::createOne(['announcement' => $this->announcement, 'content' => 'Avis visible']);
        CommentFactory::createOne(['announcement' => $this->announcement, 'content' => 'Avis modéré', 'inactivatedAt' => new \DateTimeImmutable()]);
        CommentFactory::createOne([
            'announcement' => $this->announcement,
            'content' => 'Avis d\'un compte désactivé',
            'user' => UserFactory::new()->inactive(),
        ]);

        $crawler = $this->client->request('GET', $this->showUrl());

        self::assertCount(1, $crawler->filter('#comments .comment'));
        self::assertSelectorTextContains('#comments', 'Avis visible');
        self::assertSelectorTextNotContains('#comments', 'Avis modéré');
        self::assertSelectorTextNotContains('#comments', 'compte désactivé');
    }

    public function testCommentContentIsEscaped(): void
    {
        CommentFactory::createOne(['announcement' => $this->announcement, 'content' => '<script>alert("xss")</script>']);

        $this->client->request('GET', $this->showUrl());

        // Twig échappe le HTML : la balise s'affiche comme du texte, elle n'est jamais exécutée
        self::assertSelectorNotExists('#comments script');
        self::assertSelectorTextContains('#comments .comment', '<script>alert("xss")</script>');
    }

    private function post(string $content): void
    {
        $crawler = $this->client->request('GET', $this->showUrl());
        $this->client->submit($crawler->filter('#comments form')->form(), ['comment[content]' => $content]);
    }

    private function showUrl(): string
    {
        return '/announcements/'.$this->announcement->getId();
    }

    private function commentUrl(): string
    {
        return $this->showUrl().'/comments';
    }
}
