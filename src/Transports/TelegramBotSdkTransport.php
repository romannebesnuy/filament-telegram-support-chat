<?php

declare(strict_types=1);

namespace RomanNebesnuy\FilamentTelegramSupportChat\Transports;

use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotTokenResolver;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\MessageTransport;
use RomanNebesnuy\FilamentTelegramSupportChat\Data\DeliveryResult;
use Telegram\Bot\Api;
use Telegram\Bot\Exceptions\TelegramResponseException;
use Throwable;

/**
 * Sends plain-text replies with irazasyed/telegram-bot-sdk.
 */
class TelegramBotSdkTransport implements MessageTransport
{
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

        try {
            $response = $this->api($this->tokens->resolve($botKey))->sendMessage($params);
        } catch (TelegramResponseException $exception) {
            return $this->fromTelegramError($exception);
        } catch (Throwable $exception) {
            return DeliveryResult::failed($exception->getMessage(), retryable: true);
        }

        $messageId = $response->get('message_id');

        return DeliveryResult::sent(is_scalar($messageId) ? (string) $messageId : null);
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
