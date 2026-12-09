<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Filament\Resources\SavedReplies;

use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Override;
use RomanNebesnuy\FilamentTelegramSupportChat\Actions\SendReply;
use RomanNebesnuy\FilamentTelegramSupportChat\Filament\Resources\SavedReplies\Pages\ManageSavedReplies;
use RomanNebesnuy\FilamentTelegramSupportChat\FilamentTelegramSupportChatPlugin;
use RomanNebesnuy\FilamentTelegramSupportChat\Models\SavedReply;
use UnitEnum;

/**
 * Ready-made answers staff insert into the support chat composer.
 */
class SavedReplyResource extends Resource
{
    protected static ?string $model = SavedReply::class;

    protected static ?string $slug = 'support-chat-saved-replies';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookmarkSquare;

    #[Override]
    public static function getModelLabel(): string
    {
        return __('filament-telegram-support-chat::support-chat.saved_replies.label');
    }

    #[Override]
    public static function getPluralModelLabel(): string
    {
        return __('filament-telegram-support-chat::support-chat.saved_replies.plural_label');
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('filament-telegram-support-chat::support-chat.saved_replies.navigation_label');
    }

    #[Override]
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return FilamentTelegramSupportChatPlugin::get()->getNavigationGroup();
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return FilamentTelegramSupportChatPlugin::get()->shouldRegisterNavigation();
    }

    #[Override]
    public static function canAccess(): bool
    {
        return FilamentTelegramSupportChatPlugin::get()->isAuthorized();
    }

    #[Override]
    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    #[Override]
    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    #[Override]
    public static function canEdit(Model $record): bool
    {
        return static::canAccess();
    }

    #[Override]
    public static function canDelete(Model $record): bool
    {
        return static::canAccess();
    }

    #[Override]
    public static function canDeleteAny(): bool
    {
        return static::canAccess();
    }

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('title')
                    ->label(__('filament-telegram-support-chat::support-chat.saved_replies.title'))
                    ->required()
                    ->maxLength(120),
                TextInput::make('shortcut')
                    ->label(__('filament-telegram-support-chat::support-chat.saved_replies.shortcut'))
                    ->helperText(__('filament-telegram-support-chat::support-chat.saved_replies.shortcut_help'))
                    ->prefix('/')
                    ->maxLength(32)
                    ->regex('/^\/?[\pL\pN_-]+$/u')
                    ->dehydrateStateUsing(fn (?string $state): ?string => self::normalizeShortcut($state))
                    ->rule(fn (?SavedReply $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $shortcut = self::normalizeShortcut(is_string($value) ? $value : null);

                        if ($shortcut !== null && SavedReply::query()->where('shortcut', $shortcut)->when($record, fn (Builder $query): Builder => $query->whereKeyNot($record?->getKey()))->exists()) {
                            $fail(__('filament-telegram-support-chat::support-chat.saved_replies.shortcut_taken'));
                        }
                    }),
                Textarea::make('body')
                    ->label(__('filament-telegram-support-chat::support-chat.saved_replies.body'))
                    ->helperText(__('filament-telegram-support-chat::support-chat.saved_replies.body_help', ['placeholders' => implode(', ', SavedReply::PLACEHOLDERS)]))
                    ->required()
                    ->rows(6)
                    ->maxLength(SendReply::MAX_LENGTH)
                    ->columnSpanFull(),
                TextInput::make('sort_order')
                    ->label(__('filament-telegram-support-chat::support-chat.saved_replies.sort_order'))
                    ->integer()
                    ->minValue(0)
                    ->default(0),
            ]);
    }

    public static function normalizeShortcut(?string $shortcut): ?string
    {
        $shortcut = mb_strtolower(ltrim(trim((string) $shortcut), '/'));

        return $shortcut === '' ? null : $shortcut;
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('title')
                    ->label(__('filament-telegram-support-chat::support-chat.saved_replies.title'))
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),
                TextColumn::make('shortcut')
                    ->label(__('filament-telegram-support-chat::support-chat.saved_replies.shortcut'))
                    ->formatStateUsing(fn (?string $state): string => filled($state) ? '/'.$state : '')
                    ->badge()
                    ->color('gray')
                    ->searchable(),
                TextColumn::make('body')
                    ->label(__('filament-telegram-support-chat::support-chat.saved_replies.body'))
                    ->limit(90)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('sort_order')
                    ->label(__('filament-telegram-support-chat::support-chat.saved_replies.sort_order'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label(__('filament-telegram-support-chat::support-chat.saved_replies.updated_at'))
                    ->since()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }

    #[Override]
    public static function getPages(): array
    {
        return [
            'index' => ManageSavedReplies::route('/'),
        ];
    }
}
