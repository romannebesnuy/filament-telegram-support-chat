<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use RomanNebesnuy\FilamentTelegramSupportChat\Contracts\BotTokenResolver;
use RomanNebesnuy\FilamentTelegramSupportChat\Enums\DeliveryStatus;
use RomanNebesnuy\FilamentTelegramSupportChat\Support\ConfigBotTokenResolver;
use RomanNebesnuy\FilamentTelegramSupportChat\Transports\TelegramBotSdkTransport;
use Telegram\Bot\Api;
use Telegram\Bot\Exceptions\TelegramResponseException;
use Telegram\Bot\FileUpload\InputFile;
use Telegram\Bot\Objects\File;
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

it('sends an image with its caption as a reply', function (): void {
    $api = Mockery::mock(Api::class);
    $api->shouldReceive('sendPhoto')->once()->withArgs(fn (array $params): bool => $params['chat_id'] === '555'
        && $params['photo'] instanceof InputFile
        && $params['photo']->getFilename() === 'image.jpg'
        && $params['caption'] === 'Our poster'
        && json_decode($params['reply_parameters'], true)['message_id'] === 12)
        ->andReturn(new TelegramMessage(['message_id' => 78]));

    $result = transportWith($api)->sendPhoto('news', '555', 'jpeg-bytes', 'image.jpg', 'Our poster', '12');

    expect($result->status)->toBe(DeliveryStatus::Sent)
        ->and($result->externalId)->toBe('78');
});

it('downloads a file a person sent and cleans up the temporary copy', function (): void {
    $api = Mockery::mock(Api::class);
    $file = new File(['file_id' => 'abc', 'file_path' => 'photos/file_1.jpg', 'file_size' => 10]);
    $api->shouldReceive('getFile')->once()->with(['file_id' => 'abc'])->andReturn($file);
    $downloadedTo = null;
    $api->shouldReceive('downloadFile')->once()->andReturnUsing(function (File $given, string $path) use (&$downloadedTo): string {
        file_put_contents($path, 'image-bytes');
        $downloadedTo = $path;

        return $path;
    });

    expect(transportWith($api)->downloadFile('news', 'abc'))->toBe('image-bytes')
        ->and(is_file((string) $downloadedTo))->toBeFalse();
});

it('refuses files larger than bots may download', function (): void {
    $api = Mockery::mock(Api::class);
    $api->shouldReceive('getFile')->andReturn(new File(['file_id' => 'abc', 'file_size' => TelegramBotSdkTransport::MAX_DOWNLOAD_BYTES + 1]));
    $api->shouldNotReceive('downloadFile');

    transportWith($api)->downloadFile('news', 'abc');
})->throws(RuntimeException::class);

it('edits a text message, a caption, and deletes a message by its Telegram id', function (): void {
    $api = Mockery::mock(Api::class);
    $api->shouldReceive('editMessageText')->once()->with(['chat_id' => '555', 'message_id' => 77, 'text' => 'Fixed'])->andReturn(new TelegramMessage(['message_id' => 77]));
    $api->shouldReceive('editMessageCaption')->once()->with(['chat_id' => '555', 'message_id' => 78, 'caption' => 'New caption'])->andReturn(new TelegramMessage(['message_id' => 78]));
    $api->shouldReceive('deleteMessage')->once()->with(['chat_id' => '555', 'message_id' => 79])->andReturn(true);
    $transport = transportWith($api);

    expect($transport->editText('news', '555', '77', 'Fixed')->status)->toBe(DeliveryStatus::Sent)
        ->and($transport->editCaption('news', '555', '78', 'New caption')->status)->toBe(DeliveryStatus::Sent)
        ->and($transport->delete('news', '555', '79')->status)->toBe(DeliveryStatus::Sent);
});

it('treats saving an unchanged text as done, and reports other refusals', function (): void {
    $api = Mockery::mock(Api::class);
    $api->shouldReceive('editMessageText')->once()->andThrow(telegramError(400, 'Bad Request: message is not modified'));
    $api->shouldReceive('deleteMessage')->once()->andThrow(telegramError(400, "Bad Request: message can't be deleted for everyone"));
    $transport = transportWith($api);

    $deleted = $transport->delete('news', '555', '79');

    expect($transport->editText('news', '555', '77', 'Same')->status)->toBe(DeliveryStatus::Sent)
        ->and($deleted->status)->toBe(DeliveryStatus::Failed)
        ->and($deleted->reason)->toContain("can't be deleted");
});
