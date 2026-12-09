<?php

declare(strict_types=1);

use RomanNebesnuy\FilamentTelegramSupportChat\Support\MessageText;

it('escapes HTML and links URLs', function (): void {
    expect(MessageText::toHtml('<b>hi</b> https://example.com')->toHtml())
        ->toBe('&lt;b&gt;hi&lt;/b&gt; <a href="https://example.com" target="_blank" rel="noopener noreferrer nofollow">https://example.com</a>');
});

it('keeps trailing punctuation outside the link', function (): void {
    expect(MessageText::toHtml('See https://example.com/a?b=1&c=2, ok.')->toHtml())
        ->toBe('See <a href="https://example.com/a?b=1&amp;c=2" target="_blank" rel="noopener noreferrer nofollow">https://example.com/a?b=1&amp;c=2</a>, ok.');
});

it('keeps line breaks', function (): void {
    expect(MessageText::toHtml("one\ntwo")->toHtml())->toBe("one<br>\ntwo");
});

it('does not link javascript or quote-breaking input', function (): void {
    $html = MessageText::toHtml('javascript:alert(1) https://x.test/"onmouseover="alert(1)')->toHtml();

    expect($html)->not->toContain('href="javascript')
        ->and($html)->not->toContain('"onmouseover');
});
