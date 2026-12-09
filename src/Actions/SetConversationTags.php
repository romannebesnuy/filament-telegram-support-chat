<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Actions;

use RomanNebesnuy\FilamentTelegramSupportChat\Models\Conversation;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\Tag;

/**
 * Replaces a conversation's tags, creating tags typed by name that do not exist yet.
 */
final class SetConversationTags
{
    public const int MAX_NAME_LENGTH = 50;

    /**
     * @param  list<int|string>  $tagIdsOrNames  existing tag ids as integers, or names as strings (a name may be all digits)
     */
    public function handle(Conversation $conversation, array $tagIdsOrNames): Conversation
    {
        $ids = [];

        foreach ($tagIdsOrNames as $value) {
            if (is_int($value)) {
                $ids[] = (int) $value;

                continue;
            }

            $name = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, self::MAX_NAME_LENGTH);

            if ($name !== '') {
                $ids[] = Tag::query()->createOrFirst(['name' => $name])->id;
            }
        }

        $existing = Tag::query()->whereKey(array_unique($ids))->pluck('id')->all();
        $conversation->tags()->sync($existing);
        $conversation->touch();

        return $conversation;
    }
}
