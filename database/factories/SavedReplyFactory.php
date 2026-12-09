<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\SavedReply;

/**
 * @extends Factory<SavedReply>
 */
class SavedReplyFactory extends Factory
{
    protected $model = SavedReply::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'title' => fake()->words(3, true),
            'shortcut' => fake()->unique()->lexify('????????'),
            'body' => fake()->sentence(),
            'sort_order' => 0,
        ];
    }
}
