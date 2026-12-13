<?php

namespace App\Tests\Model;

use App\Entity\Book;
use App\Model\SearchText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SearchTextTest extends TestCase
{
    /**
     * @return iterable<string, array{list<?string>, string}>
     */
    public static function texts(): iterable
    {
        yield 'initiales avec points' => [['J.K. Rowling'], 'jkrowling'];
        yield 'initiales espacées' => [['J. K. Rowling'], 'jkrowling'];
        yield 'accents et apostrophe' => [['L\'Étranger'], 'letranger'];
        yield 'ISBN avec tirets' => [['978-2-07-036053-6'], '9782070360536'];
        yield 'plusieurs champs, null ignoré' => [['Dune', null, 'Frank Herbert'], 'dunefrankherbert'];
        yield 'ponctuation seule' => [['...'], ''];
    }

    /**
     * @param list<?string> $parts
     */
    #[DataProvider('texts')]
    public function testNormalize(array $parts, string $expected): void
    {
        self::assertSame($expected, SearchText::normalize(...$parts));
    }

    public function testBookKeepsItsSearchTextUpToDate(): void
    {
        $book = (new Book())->setTitle('Harry Potter')->setAuthor('J.K. Rowling');
        self::assertSame('harrypotterjkrowling', $book->getSearchText());

        $book->setAuthor(null)->setIsbn('978-2-07-058462-8');
        self::assertSame('harrypotter9782070584628', $book->getSearchText());
    }
}
