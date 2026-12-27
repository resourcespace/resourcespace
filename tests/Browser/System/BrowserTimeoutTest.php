<?php

declare(strict_types=1);

use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use PHPUnit\Framework\ExpectationFailedException;

test('an absent browser control fails within the requested locator timeout', function (): void {
    /** @var ResourceSpaceBrowserTestCase $this */
    $page = visit($this->browserUrl('/login.php'))->page();
    // Even if the server ignores the timeout, let the locator resolve so the assertion fails promptly.
    $page->evaluate(<<<'JS'
        () => {
            setTimeout(() => {
                const button = document.createElement('button');
                button.id = 'delayed-control';
                button.textContent = 'Ready';
                document.body.append(button);
            }, 3000);
        }
        JS);
    expect(fn () => $page->locator('#delayed-control')->waitFor(['state' => 'visible', 'timeout' => 250]))
        ->toThrow(ExpectationFailedException::class, 'Timeout 250ms exceeded');
});
