<?php

namespace App\Model;

use function Symfony\Component\String\u;

/**
 * Forme « comparable » d'un texte pour la recherche : minuscules, sans accents, sans espaces ni ponctuation.
 *
 *   « J.K. Rowling »  → « jkrowling »  (donc « jk », « J. K. » ou « jk rowling » le trouvent)
 *   « L'Étranger »    → « letranger »  (donc « etranger » le trouve)
 *
 * La même fonction sert à remplir Book::$searchText et à préparer le mot tapé dans la barre de recherche.
 */
final class SearchText
{
    public static function normalize(?string ...$parts): string
    {
        $text = implode(' ', array_filter($parts, static fn (?string $part): bool => null !== $part));

        return (string) preg_replace('/[^a-z0-9]+/', '', u($text)->ascii()->lower()->toString());
    }
}
