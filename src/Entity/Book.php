<?php

namespace App\Entity;

use App\Enum\BookCondition;
use App\Model\SearchText;
use App\Repository\BookRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: BookRepository::class)]
class Book
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Announcement $announcement = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Indique le titre du livre.', normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    private ?string $title = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $author = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Isbn]
    private ?string $isbn = null;

    /**
     * Titre, auteur et ISBN normalisés (voir SearchText) : la recherche ignore ainsi
     * la casse, les accents, les espaces et la ponctuation (« jk » trouve « J.K. Rowling »).
     * Recalculé par les setters, jamais saisi directement.
     */
    #[ORM\Column(length: 800, options: ['default' => ''])]
    private string $searchText = '';

    #[ORM\Column(enumType: BookCondition::class)]
    #[Assert\NotNull(message: 'Indique l\'état du livre.')]
    private ?BookCondition $bookCondition = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $genre = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $inactivatedAt = null;

    /**
     * @var Collection<int, BookPage>
     */
    #[ORM\OneToMany(targetEntity: BookPage::class, mappedBy: 'book')]
    #[ORM\OrderBy(['pageOrder' => 'ASC'])]
    private Collection $pages;

    public function __construct()
    {
        $this->pages = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAnnouncement(): ?Announcement
    {
        return $this->announcement;
    }

    public function setAnnouncement(?Announcement $announcement): static
    {
        $this->announcement = $announcement;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;
        $this->refreshSearchText();

        return $this;
    }

    public function getAuthor(): ?string
    {
        return $this->author;
    }

    public function setAuthor(?string $author): static
    {
        $this->author = $author;
        $this->refreshSearchText();

        return $this;
    }

    public function getIsbn(): ?string
    {
        return $this->isbn;
    }

    public function setIsbn(?string $isbn): static
    {
        $this->isbn = $isbn;
        $this->refreshSearchText();

        return $this;
    }

    public function getBookCondition(): ?BookCondition
    {
        return $this->bookCondition;
    }

    public function setBookCondition(BookCondition $bookCondition): static
    {
        $this->bookCondition = $bookCondition;

        return $this;
    }

    public function getGenre(): ?string
    {
        return $this->genre;
    }

    public function setGenre(?string $genre): static
    {
        $this->genre = $genre;

        return $this;
    }

    public function getInactivatedAt(): ?\DateTimeImmutable
    {
        return $this->inactivatedAt;
    }

    public function setInactivatedAt(?\DateTimeImmutable $inactivatedAt): static
    {
        $this->inactivatedAt = $inactivatedAt;

        return $this;
    }

    /**
     * @return Collection<int, BookPage>
     */
    public function getPages(): Collection
    {
        return $this->pages;
    }

    /**
     * Photos visibles du livre (non supprimées), dans l'ordre.
     *
     * @return BookPage[]
     */
    public function getActivePages(): array
    {
        return array_values($this->pages->filter(static fn (BookPage $page): bool => null === $page->getInactivatedAt())->toArray());
    }

    /** URL de la première photo, ou null s'il n'y en a pas (on affiche alors une couverture générée). */
    public function getCoverUrl(): ?string
    {
        return ($this->getActivePages()[0] ?? null)?->getImgUrl();
    }

    public function addPage(BookPage $page): static
    {
        if (!$this->pages->contains($page)) {
            $this->pages->add($page);
            $page->setBook($this);
        }

        return $this;
    }

    public function __toString(): string
    {
        return (string) $this->title;
    }

    public function getSearchText(): string
    {
        return $this->searchText;
    }

    private function refreshSearchText(): void
    {
        $this->searchText = SearchText::normalize($this->title, $this->author, $this->isbn);
    }
}
