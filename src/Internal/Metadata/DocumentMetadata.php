<?php

declare(strict_types=1);

namespace Kalle\Pdf\Internal\Metadata;

final readonly class DocumentMetadata
{
    public function __construct(
        private ?string $title = null,
        private ?string $author = null,
        private ?string $subject = null,
        private ?string $keywords = null
    ) {}

    public static function empty(): self
    {
        return new self();
    }

    public function withTitle(string $title): self
    {
        return new self($title, $this->author, $this->subject, $this->keywords);
    }

    public function withAuthor(string $author): self
    {
        return new self($this->title, $author, $this->subject, $this->keywords);
    }

    public function withSubject(string $subject): self
    {
        return new self($this->title, $this->author, $subject, $this->keywords);
    }

    public function withKeywords(string $keywords): self
    {
        return new self($this->title, $this->author, $this->subject, $keywords);
    }

    public function isEmpty(): bool
    {
        return $this->title === null
            && $this->author === null
            && $this->subject === null
            && $this->keywords === null;
    }

    /**
     * @return array<string, string>
     */
    public function entries(): array
    {
        $entries = [];

        if ($this->title !== null) {
            $entries['Title'] = $this->title;
        }

        if ($this->author !== null) {
            $entries['Author'] = $this->author;
        }

        if ($this->subject !== null) {
            $entries['Subject'] = $this->subject;
        }

        if ($this->keywords !== null) {
            $entries['Keywords'] = $this->keywords;
        }

        return $entries;
    }
}
