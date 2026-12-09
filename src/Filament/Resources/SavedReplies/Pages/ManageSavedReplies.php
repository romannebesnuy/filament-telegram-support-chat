<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Filament\Resources\SavedReplies\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Override;
use RomanNebesnuy\FilamentTelegramSupportChat\Filament\Resources\SavedReplies\SavedReplyResource;

class ManageSavedReplies extends ManageRecords
{
    protected static string $resource = SavedReplyResource::class;

    #[Override]
    public function getTitle(): string|Htmlable
    {
        return SavedReplyResource::getPluralModelLabel();
    }

    #[Override]
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('filament-telegram-support-chat::support-chat.saved_replies.help.heading'))
                    ->icon(Heroicon::OutlinedLightBulb)
                    ->collapsible()
                    ->compact()
                    ->schema(array_map(
                        fn (string $line): Text => Text::make($line),
                        (array) __('filament-telegram-support-chat::support-chat.saved_replies.help.lines'),
                    )),
                EmbeddedTable::make(),
            ]);
    }

    /** @return array<int, CreateAction> */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->mutateDataUsing(function (array $data): array {
                    $data['created_by_id'] = auth()->id();

                    return $data;
                }),
        ];
    }
}
