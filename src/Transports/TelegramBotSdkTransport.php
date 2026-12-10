<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Transports;

use Illuminate\Support\Str;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotTokenResolver;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\EditableTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MediaTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MessageTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;
use RuntimeException;
use Telegram\Bot\Api;
use Telegram\Bot\Exceptions\TelegramResponseException;
use Telegram\Bot\FileUpload\InputFile;
use Telegram\Bot\Objects\Message;
use Throwable;

/**
 * Sends, edits and deletes replies and images, and downloads images people
 * send, with irazasyed/telegram-bot-sdk.
 */
class TelegramBotSdkTransport implements EditableTransport, MediaTransport, MessageTransport
{
    /** Bots may download files of at most 20 MB. */
    public const int MAX_DOWNLOAD_BYTES = 20 * 1024 * 1024;

    public function __construct(private readonly BotTokenResolver $tokens) {}

    public function send(string $botKey, string $chatId, string $text, ?string $replyToMessageId = null): DeliveryResult
    {
        $params = [
            'chat_id' => $chatId,
            'text' => $text,
        ];

        if ($replyToMessageId !== null && ctype_digit($replyToMessageId)) {
            $params['reply_parameters'] = self::replyParameters($replyToMessageId);
        }

        return $this->deliver(fn (Api $api): Message => $api->sendMessage($params), $botKey);
    }

    public function sendPhoto(string $botKey, string $chatId, string $contents, string $filename, ?string $caption = null, ?string $replyToMessageId = null): DeliveryResult
    {
        $params = [
            'chat_id' => $chatId,
            'photo' => InputFile::createFromContents($contents, $filename),
        ];

        if ($caption !== null && trim($caption) !== '') {
            $params['caption'] = $caption;
        }

        if ($replyToMessageId !== null && ctype_digit($replyToMessageId)) {
            $params['reply_parameters'] = self::replyParameters($replyToMessageId);
        }

        return $this->deliver(fn (Api $api): Message => $api->sendPhoto($params), $botKey);
    }

    public function editText(string $botKey, string $chatId, string $messageId, string $text): DeliveryResult
    {
        return $this->change(fn (Api $api): mixed => $api->editMessageText([
            'chat_id' => $chatId,
            'message_id' => (int) $messageId,
            'text' => $text,
        ]), $botKey, $messageId);
    }

    public function editCaption(string $botKey, string $chatId, string $messageId, string $caption): DeliveryResult
    {
        return $this->change(fn (Api $api): mixed => $api->editMessageCaption([
            'chat_id' => $chatId,
            'message_id' => (int) $messageId,
            'caption' => $caption,
        ]), $botKey, $messageId);
    }

    /**
     * Telegram lets a bot delete its messages for 48 hours after sending them.
     */
    public function delete(string $botKey, string $chatId, string $messageId): DeliveryResult
    {
        return $this->change(fn (Api $api): mixed => $api->deleteMessage([
            'chat_id' => $chatId,
            'message_id' => (int) $messageId,
        ]), $botKey, $messageId);
    }

    public function downloadFile(string $botKey, string $fileId): string
    {
        $api = $this->api($this->tokens->resolve($botKey));
        $file = $api->getFile(['file_id' => $fileId]);
        $size = $file->get('file_size');

        if (is_numeric($size) && (int) $size > self::MAX_DOWNLOAD_BYTES) {
            throw new RuntimeException('The file is larger than Telegram lets bots download.');
        }

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ftsc-'.Str::random(24).'.download';

        try {
            $api->downloadFile($file, $path);
            $contents = @file_get_contents($path);
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        if (! is_string($contents) || $contents === '') {
            throw new RuntimeException('The downloaded file is empty.');
        }

        return $contents;
    }

    /**
     * @param  callable(Api): Message  $request
     */
    private function deliver(callable $request, string $botKey): DeliveryResult
    {
        try {
            $response = $request($this->api($this->tokens->resolve($botKey)));
        } catch (TelegramResponseException $exception) {
            return $this->fromTelegramError($exception);
        } catch (Throwable $exception) {
            return DeliveryResult::failed($exception->getMessage(), retryable: true);
        }

        $messageId = $response->get('message_id');

        return DeliveryResult::sent(is_scalar($messageId) ? (string) $messageId : null);
    }

    /**
     * Edits and deletes. Saving the text a message already has is not an error.
     *
     * @param  callable(Api): mixed  $request
     */
    private function change(callable $request, string $botKey, string $messageId): DeliveryResult
    {
        try {
            $request($this->api($this->tokens->resolve($botKey)));
        } catch (TelegramResponseException $exception) {
            if (str_contains(mb_strtolower($exception->getMessage()), 'message is not modified')) {
                return DeliveryResult::sent($messageId);
            }

            return $this->fromTelegramError($exception);
        } catch (Throwable $exception) {
            return DeliveryResult::failed($exception->getMessage(), retryable: true);
        }

        return DeliveryResult::sent($messageId);
    }

    /**
     * Telegram's reply_parameters object, JSON encoded as the Bot API expects
     * for form posts. A reply to a deleted message is sent as a plain message.
     */
    public static function replyParameters(string $replyToMessageId): string
    {
        return (string) json_encode([
            'message_id' => (int) $replyToMessageId,
            'allow_sending_without_reply' => true,
        ]);
    }

    protected function api(string $token): Api
    {
        return new Api($token);
    }

    private function fromTelegramError(TelegramResponseException $exception): DeliveryResult
    {
        $code = (int) $exception->getCode();
        $description = $exception->getMessage();

        if ($code === 403 && preg_match('/blocked|deactivated|kicked/i', $description) === 1) {
            return DeliveryResult::blocked($description);
        }

        return DeliveryResult::failed($description, retryable: $code === 429 || $code >= 500);
    }
}
