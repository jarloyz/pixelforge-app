<?php

declare(strict_types=1);

namespace App\Domain\Generation;

/**
 * Limits of the Pixelforge "Create a generation" request (docs/SPEC.md).
 */
final class GenerationOptions
{
    public const SIZES = ['1024x1024', '1536x1024', '1024x1536'];

    public const QUALITIES = ['low', 'medium', 'high'];

    public const MAX_PROMPT_CHARACTERS = 4000;

    public const MAX_REFERENCE_IMAGES = 4;
}
