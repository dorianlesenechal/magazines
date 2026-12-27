<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testDispatchWritesTheHandlerResponse(): void
    {
        $router = new Router();
        $router->get('/', static fn(): string => 'rendered page');

        ob_start();
        try {
            $router->dispatch('GET', '/');
            $response = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        self::assertSame('rendered page', $response);
    }
}
