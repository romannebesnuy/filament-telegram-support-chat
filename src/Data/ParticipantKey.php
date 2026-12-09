<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Data;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Identifies a chat participant by morph type and key, without any display data.
 */
final readonly class ParticipantKey
{
    public function __construct(
        public string $type,
        public string $id,
    ) {}

    public static function fromModel(Model $model): self
    {
        $key = $model->getKey();

        if (! is_int($key) && ! is_string($key)) {
            throw new InvalidArgumentException('The participant model must be saved before it can join a support chat.');
        }

        return new self($model->getMorphClass(), (string) $key);
    }

    public static function from(self|ParticipantData|Model $participant): self
    {
        return match (true) {
            $participant instanceof self => $participant,
            $participant instanceof ParticipantData => $participant->key(),
            default => self::fromModel($participant),
        };
    }

    /**
     * Parses the `type:id` form used in URLs.
     */
    public static function parse(string $value): ?self
    {
        $separator = strrpos($value, ':');

        if ($separator === false || $separator === 0 || $separator === strlen($value) - 1) {
            return null;
        }

        return new self(substr($value, 0, $separator), substr($value, $separator + 1));
    }

    public function toString(): string
    {
        return $this->type.':'.$this->id;
    }

    public function equals(self $other): bool
    {
        return $this->type === $other->type && $this->id === $other->id;
    }
}
