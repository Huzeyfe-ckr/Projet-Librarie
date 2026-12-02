<?php

namespace App\Tests\Model;

use App\Enum\AnnouncementType;
use App\Enum\BookCondition;
use App\Model\AnnouncementSearch;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Lecture et nettoyage des paramètres de recherche de l'URL (test unitaire).
 */
final class AnnouncementSearchTest extends TestCase
{
    public function testEmptyRequestGivesDefaultSearch(): void
    {
        $search = AnnouncementSearch::fromRequest(new Request());

        self::assertSame('', $search->term);
        self::assertNull($search->type);
        self::assertNull($search->genre);
        self::assertNull($search->condition);
        self::assertNull($search->maxPrice);
        self::assertFalse($search->availableOnly);
        self::assertSame('recent', $search->sort);
        self::assertFalse($search->hasFilters());
    }

    public function testValidParametersAreRead(): void
    {
        $search = AnnouncementSearch::fromRequest(new Request([
            'q' => '  Tolkien  ',
            'type' => 'sale',
            'genre' => ' Fantasy ',
            'condition' => 'very_good',
            'max_price' => '12,50', // virgule française acceptée
            'available' => '1',
            'sort' => 'price_asc',
        ]));

        self::assertSame('Tolkien', $search->term);
        self::assertSame(AnnouncementType::Sale, $search->type);
        self::assertSame('Fantasy', $search->genre);
        self::assertSame(BookCondition::VeryGood, $search->condition);
        self::assertSame(12.5, $search->maxPrice);
        self::assertTrue($search->availableOnly);
        self::assertSame('price_asc', $search->sort);
        self::assertTrue($search->hasFilters());
    }

    /**
     * Des valeurs fabriquées à la main dans l'URL ne doivent jamais faire planter la page.
     */
    public function testInvalidParametersAreIgnored(): void
    {
        $search = AnnouncementSearch::fromRequest(new Request([
            'type' => 'echange',
            'genre' => '   ',
            'condition' => 'parfait',
            'max_price' => '-5',
            'sort' => 'DROP TABLE',
        ]));

        self::assertNull($search->type);
        self::assertNull($search->genre);
        self::assertNull($search->condition);
        self::assertNull($search->maxPrice);
        self::assertSame('recent', $search->sort);
        self::assertFalse($search->hasFilters());
    }

    public function testNonNumericPriceIsIgnored(): void
    {
        $search = AnnouncementSearch::fromRequest(new Request(['max_price' => 'gratuit']));

        self::assertNull($search->maxPrice);
    }

    public function testFreeMaxPriceIsAFilter(): void
    {
        // 0 € est un vrai filtre (« gratuit uniquement »), à ne pas confondre avec « pas de filtre »
        $search = AnnouncementSearch::fromRequest(new Request(['max_price' => '0']));

        self::assertSame(0.0, $search->maxPrice);
        self::assertTrue($search->hasFilters());
    }

    public function testSearchTermAloneIsNotAFilter(): void
    {
        // Le mot-clé a son propre champ : hasFilters() sert seulement au panneau de filtres
        $search = AnnouncementSearch::fromRequest(new Request(['q' => 'Dune']));

        self::assertFalse($search->hasFilters());
    }
}
