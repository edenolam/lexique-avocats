<?php

declare(strict_types=1);

namespace App\Domain\Service;

use InvalidArgumentException;

final readonly class ConsultationService
{
    private function __construct(
        public ?int $id,
        public int $lawyerId,
        public string $title,
        public ?string $description,
        public int $durationMinutes,
        public int $priceCents,
        public ConsultationMode $mode,
        public bool $active,
    ) {
    }

    public static function create(
        int $lawyerId,
        string $title,
        ?string $description,
        int $durationMinutes,
        int $priceCents,
        ConsultationMode $mode,
    ): self {
        self::validate($title, $durationMinutes, $priceCents);

        return new self(null, $lawyerId, trim($title), self::nullableTrim($description), $durationMinutes, $priceCents, $mode, true);
    }

    public static function reconstitute(
        int $id,
        int $lawyerId,
        string $title,
        ?string $description,
        int $durationMinutes,
        int $priceCents,
        ConsultationMode $mode,
        bool $active,
    ): self {
        self::validate($title, $durationMinutes, $priceCents);

        return new self($id, $lawyerId, $title, $description, $durationMinutes, $priceCents, $mode, $active);
    }

    public function update(string $title, ?string $description, int $durationMinutes, int $priceCents, ConsultationMode $mode): self
    {
        self::validate($title, $durationMinutes, $priceCents);

        return new self($this->id, $this->lawyerId, trim($title), self::nullableTrim($description), $durationMinutes, $priceCents, $mode, $this->active);
    }

    public function withId(int $id): self
    {
        return new self($id, $this->lawyerId, $this->title, $this->description, $this->durationMinutes, $this->priceCents, $this->mode, $this->active);
    }

    public function activate(): self
    {
        return new self($this->id, $this->lawyerId, $this->title, $this->description, $this->durationMinutes, $this->priceCents, $this->mode, true);
    }

    public function deactivate(): self
    {
        return new self($this->id, $this->lawyerId, $this->title, $this->description, $this->durationMinutes, $this->priceCents, $this->mode, false);
    }

    private static function validate(string $title, int $durationMinutes, int $priceCents): void
    {
        $length = mb_strlen(trim($title));
        if ($length < 3 || $length > 150) {
            throw new InvalidArgumentException('Le titre doit contenir entre 3 et 150 caractères.');
        }
        if ($durationMinutes < 15 || $durationMinutes > 480 || $durationMinutes % 5 !== 0) {
            throw new InvalidArgumentException('La durée doit être comprise entre 15 et 480 minutes, par pas de 5 minutes.');
        }
        if ($priceCents < 0 || $priceCents > 10_000_00) {
            throw new InvalidArgumentException('Le tarif doit être compris entre 0 et 10 000 euros.');
        }
    }

    private static function nullableTrim(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
