<?php

function onSmallStack(Closure $callback): void
{
    // Leave compilation on the main stack. Only the callback needs the limit.
    ini_set('fiber.stack_size', '128K');
    (new Fiber($callback))->start();
}

function skipIfSmallStackUnavailable(): void
{
    if (ini_get('zend.max_allowed_stack_size') === false) {
        die('skip PHP built without C-stack limit checks');
    }

    // Sanitizer builds can reserve more stack than the fiber provides.
    try {
        onSmallStack(static fn() => null);
    } catch (Throwable $e) {
        if (str_starts_with($e->getMessage(), 'Maximum call stack size of ')
            || str_starts_with($e->getMessage(), 'Fiber stack size is too small')) {
            die('skip no usable stack in a 128K fiber on this build');
        }
        throw $e;
    }
}
