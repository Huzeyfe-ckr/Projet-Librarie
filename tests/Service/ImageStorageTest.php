<?php

namespace App\Tests\Service;

use App\Service\ImageStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Stockage des images envoyées (test unitaire : pas de Symfony, pas de base de données).
 */
final class ImageStorageTest extends TestCase
{
    /** PNG valide de 1 × 1 pixel */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private string $dir;
    private ImageStorage $storage;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/image-storage-test-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->storage = new ImageStorage($this->dir, '/uploads');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testStoreRenamesFileWithRandomNameAndRealExtension(): void
    {
        // Le navigateur prétend envoyer « photo.php » : on ne lui fait pas confiance
        $url = $this->storage->store($this->upload('photo.php'), 'books');

        self::assertMatchesRegularExpression('#^/uploads/books/[0-9a-f]{24}\.png$#', $url);
        self::assertFileExists($this->dir.substr($url, \strlen('/uploads')));
        self::assertStringNotContainsString('photo', $url);
    }

    public function testTwoUploadsNeverGetTheSameName(): void
    {
        $first = $this->storage->store($this->upload('a.png'), 'avatars');
        $second = $this->storage->store($this->upload('a.png'), 'avatars');

        self::assertNotSame($first, $second);
    }

    public function testDeleteRemovesTheFile(): void
    {
        $url = $this->storage->store($this->upload('a.png'), 'books');
        $path = $this->dir.substr($url, \strlen('/uploads'));

        $this->storage->delete($url);

        self::assertFileDoesNotExist($path);
    }

    #[DataProvider('urlsThatMustBeIgnored')]
    public function testDeleteIgnoresUrlsOutsideTheUploadsFolder(?string $url): void
    {
        // Un fichier « sensible » juste à côté du dossier d'uploads
        $secret = $this->dir.'/../'.basename($this->dir).'-secret.txt';
        file_put_contents($secret, 'ne pas supprimer');

        try {
            $this->storage->delete($url !== null ? str_replace('SECRET', basename($secret), $url) : null);

            self::assertFileExists($secret);
        } finally {
            @unlink($secret);
        }
    }

    public static function urlsThatMustBeIgnored(): iterable
    {
        yield 'pas d\'image' => [null];
        yield 'image externe' => ['https://exemple.fr/SECRET'];
        yield 'remontée de dossier' => ['/uploads/../SECRET'];
        yield 'remontée cachée dans un sous-dossier' => ['/uploads/books/../../SECRET'];
    }

    public function testDeleteOfMissingFileDoesNotFail(): void
    {
        $this->storage->delete('/uploads/books/inexistant.png');

        $this->addToAssertionCount(1); // aucune exception levée
    }

    private function upload(string $clientName): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($tmp, base64_decode(self::PNG));

        // test: true => UploadedFile accepte un fichier qui ne vient pas d'un vrai formulaire HTTP
        return new UploadedFile($tmp, $clientName, null, null, true);
    }
}
