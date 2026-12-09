<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'participant_type' => 'participant',
            'participant_id' => (string) fake()->unique()->numberBetween(1, 1_000_000),
            'bot_key' => 'main',
            'chat_id' => (string) fake()->numberBetween(100_000, 999_999_999),
        ];
    }
}
