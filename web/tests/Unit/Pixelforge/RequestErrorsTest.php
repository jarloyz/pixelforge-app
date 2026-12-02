<?php

declare(strict_types=1);

namespace Tests\Unit\Pixelforge;

use App\Infrastructure\Pixelforge\Exceptions\ContentPolicy;
use App\Infrastructure\Pixelforge\Exceptions\DailyLimit;
use App\Infrastructure\Pixelforge\Exceptions\PixelforgeError;
use App\Infrastructure\Pixelforge\Exceptions\Validation;
use PHPUnit\Framework\TestCase;

class RequestErrorsTest extends TestCase
{
    public function test_each_is_a_pixelforge_error_exposing_status_code_and_message(): void
    {
        $daily = new DailyLimit('Daily limit reached.', 429, 'daily_limit_exceeded');
        $policy = new ContentPolicy('Prompt refused.', 400, 'content_policy_violation');
        $validation = new Validation('Invalid size.', 422, 'validation_failed', 'size', []);

        $this->assertInstanceOf(PixelforgeError::class, $daily);
        $this->assertSame(429, $daily->status);
        $this->assertSame('daily_limit_exceeded', $daily->providerCode);
        $this->assertSame('Daily limit reached.', $daily->getMessage());

        $this->assertInstanceOf(PixelforgeError::class, $policy);
        $this->assertSame(400, $policy->status);
        $this->assertSame('content_policy_violation', $policy->providerCode);
        $this->assertSame('Prompt refused.', $policy->getMessage());

        $this->assertInstanceOf(PixelforgeError::class, $validation);
        $this->assertSame(422, $validation->status);
        $this->assertSame('validation_failed', $validation->providerCode);
        $this->assertSame('Invalid size.', $validation->getMessage());
    }

    public function test_validation_exposes_param_and_errors(): void
    {
        $errors = ['size' => ['The size must be one of: 1024x1024, 1536x1024, 1024x1536.']];

        $error = new Validation('Invalid size.', 422, 'validation_failed', 'size', $errors);

        $this->assertSame('size', $error->param);
        $this->assertSame($errors, $error->errors);
    }

    public function test_validation_accepts_null_param_and_empty_errors(): void
    {
        $error = new Validation('Invalid.', 422, 'validation_failed', null, []);

        $this->assertNull($error->param);
        $this->assertSame([], $error->errors);
    }

    public function test_classes_do_not_extend_each_other(): void
    {
        $daily = new DailyLimit('m', 429, 'daily_limit_exceeded');
        $policy = new ContentPolicy('m', 400, 'content_policy_violation');
        $validation = new Validation('m', 422, 'validation_failed', null, []);

        $this->assertNotInstanceOf(ContentPolicy::class, $daily);
        $this->assertNotInstanceOf(Validation::class, $daily);
        $this->assertNotInstanceOf(DailyLimit::class, $policy);
        $this->assertNotInstanceOf(Validation::class, $policy);
        $this->assertNotInstanceOf(DailyLimit::class, $validation);
        $this->assertNotInstanceOf(ContentPolicy::class, $validation);
    }
}
