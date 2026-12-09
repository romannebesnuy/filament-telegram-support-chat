<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;
use RomanNebesnuy\FilamentTelegramSupportChat\Database\Factories\SavedReplyFactory;

/**
 * A ready-made answer staff insert into the composer.
 *
 * @property int $id
 * @property string $title
 * @property string|null $shortcut
 * @property string $body
 * @property int $sort_order
 * @property int|string|null $created_by_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Model|null $creator
 */
class SavedReply extends Model
{
    /** @use HasFactory<SavedReplyFactory> */
    use HasFactory;

    public const array PLACEHOLDERS = ['{name}', '{first_name}', '{staff_name}'];

    protected $guarded = [];

    #[Override]
    public function getTable(): string
    {
        return (string) config('support-chat.tables.saved_replies', 'support_chat_saved_replies');
    }

    /** @return BelongsTo<Model, $this> */
    public function creator(): BelongsTo
    {
        /** @var class-string<Model> $userModel */
        $userModel = config('support-chat.user_model');

        return $this->belongsTo($userModel, 'created_by_id');
    }

    /**
     * Fills the placeholders for one participant and staff member.
     */
    public function renderFor(?string $participantName, ?string $staffName): string
    {
        $participantName = trim((string) $participantName);
        $firstName = explode(' ', (string) preg_replace('/\s+/u', ' ', $participantName))[0];

        return strtr($this->body, [
            '{name}' => $participantName,
            '{first_name}' => $firstName,
            '{staff_name}' => trim((string) $staffName),
        ]);
    }

    protected static function newFactory(): SavedReplyFactory
    {
        return SavedReplyFactory::new();
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
