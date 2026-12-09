<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotTokenResolver;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ConfigBotTokenResolver;
use RomanNebesnuy\FilamentTelegramSupportChat\Transports\TelegramBotSdkTransport;
use Telegram\Bot\Api;
use Telegram\Bot\Exceptions\TelegramResponseException;
use Telegram\Bot\Objects\Message as TelegramMessage;
use Telegram\Bot\TelegramRequest;
use Telegram\Bot\TelegramResponse;

const FAKE_TOKEN = '123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsaw';

function transportWith(Api $api): TelegramBotSdkTransport
{
    $tokens = new class implements BotTokenResolver
    {
        public function resolve(string $botKey): string
        {
            return FAKE_TOKEN;
        }
    };

    return new class($tokens, $api) extends TelegramBotSdkTransport
    {
        public function __construct(BotTokenResolver $tokens, private readonly Api $fakeApi)
        {
            parent::__construct($tokens);
        }

        protected function api(string $token): Api
        {
            return $this->fakeApi;
        }
    };
}

function telegramError(int $code, string $description): TelegramResponseException
{
    return new TelegramResponseException(
        new TelegramResponse(
            new TelegramRequest(FAKE_TOKEN, 'POST', 'sendMessage'),
            new Response($code, [], json_encode(['ok' => false, 'error_code' => $code, 'description' => $description])),
        ),
    );
}

it('sends plain text and returns the Telegram message id', function (): void {
    $api = Mockery::mock(Api::class);
    $api->shouldReceive('sendMessage')->once()->with(['chat_id' => '555', 'text' => 'Hi <b>'])->andReturn(new TelegramMessage(['message_id' => 77]));

    $result = transportWith($api)->send('news', '555', 'Hi <b>');

    expect($result->status)->toBe(DeliveryStatus::Sent)
        ->and($result->externalId)->toBe('77');
});

it('maps a blocked bot to a blocked result', function (): void {
    $api = Mockery::mock(Api::class);
    $api->shouldReceive('sendMessage')->andThrow(telegramError(403, 'Forbidden: bot was blocked by the user'));

    expect(transportWith($api)->send('news', '555', 'Hi')->status)->toBe(DeliveryStatus::Blocked);
});

it('marks rate limits and server errors as retryable', function (int $code): void {
    $api = Mockery::mock(Api::class);
    $api->shouldReceive('sendMessage')->andThrow(telegramError($code, 'Too Many Requests: retry after 5'));

    $result = transportWith($api)->send('news', '555', 'Hi');

    expect($result->status)->toBe(DeliveryStatus::Failed)
        ->and($result->retryable)->toBeTrue();
})->with([429, 502]);

it('marks other Telegram errors as permanent failures', function (): void {
    $api = Mockery::mock(Api::class);
    $api->shouldReceive('sendMessage')->andThrow(telegramError(400, 'Bad Request: chat not found'));

    $result = transportWith($api)->send('news', '555', 'Hi');

    expect($result->status)->toBe(DeliveryStatus::Failed)
        ->and($result->retryable)->toBeFalse()
        ->and($result->reason)->toBe('Bad Request: chat not found');
});

it('redacts the token from network errors and retries them', function (): void {
    $api = Mockery::mock(Api::class);
    $api->shouldReceive('sendMessage')->andThrow(new RuntimeException('cURL error for https://api.telegram.org/bot'.FAKE_TOKEN.'/sendMessage'));

    $result = transportWith($api)->send('news', '555', 'Hi');

    expect($result->retryable)->toBeTrue()
        ->and($result->reason)->not->toContain(FAKE_TOKEN);
});

it('reads bot tokens from config', function (): void {
    config()->set('support-chat.telegram.bots.news', FAKE_TOKEN);

    expect((new ConfigBotTokenResolver)->resolve('news'))->toBe(FAKE_TOKEN);
    (new ConfigBotTokenResolver)->resolve('missing');
})->throws(RuntimeException::class, 'No Telegram token is configured for bot [missing].');
