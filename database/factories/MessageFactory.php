<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\Direction;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Message;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    protected $model = Message::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'direction' => Direction::Inbound,
            'body' => fake()->sentence(),
            'status' => DeliveryStatus::Received,
        ];
    }

    public function outbound(DeliveryStatus $status = DeliveryStatus::Sent): static
    {
        return $this->state(fn (): array => [
            'direction' => Direction::Outbound,
            'status' => $status,
            'sent_at' => $status === DeliveryStatus::Sent ? now() : null,
        ]);
    }

    public function note(): static
    {
        return $this->state(fn (): array => [
            'direction' => Direction::Note,
            'status' => DeliveryStatus::Internal,
        ]);
    }
}
