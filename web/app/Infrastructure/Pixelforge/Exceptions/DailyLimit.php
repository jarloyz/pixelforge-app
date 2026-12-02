<?php

declare(strict_types=1);

namespace App\Infrastructure\Pixelforge\Exceptions;

/**
 * The provider answered `daily_limit_exceeded`. There is no Retry-After to wait for.
 */
final class DailyLimit extends PixelforgeError {}
