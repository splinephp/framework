<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Form;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Form\ValidationException;
use Spline\Framework\Form\ValidationResult;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validation;

#[CoversClass(ValidationResult::class)]
#[CoversClass(ValidationException::class)]
final class ValidationResultTest extends TestCase
{
    /**
     * @param array<string, string> $data
     */
    private function validateContact(array $data): ValidationResult
    {
        $rules = new Assert\Collection([
            'email' => [new Assert\NotBlank(), new Assert\Email()],
            'name' => [new Assert\NotBlank(), new Assert\Length(min: 2, max: 100)],
            'message' => [new Assert\NotBlank(), new Assert\Length(min: 10)],
        ]);

        return ValidationResult::fromViolations(Validation::createValidator()->validate($data, $rules));
    }

    public function testValidDataHasNoErrors(): void
    {
        $result = $this->validateContact(['email' => 'test@example.com', 'name' => 'John Doe', 'message' => 'This is a test message']);

        $this->assertTrue($result->isValid());
        $this->assertFalse($result->hasErrors());
        $this->assertSame([], $result->errors());
    }

    public function testErrorsAreKeyedByFieldName(): void
    {
        $result = $this->validateContact(['email' => 'invalid-email', 'name' => 'John Doe', 'message' => 'This is a test message']);

        $this->assertFalse($result->isValid());
        $this->assertTrue($result->hasErrors());
        $this->assertSame(['email'], array_keys($result->errors()));
    }

    public function testEveryFailingFieldIsReported(): void
    {
        $result = $this->validateContact(['email' => 'invalid', 'name' => 'J', 'message' => 'Short']);

        $this->assertCount(3, $result->errors());
    }

    public function testFirstReturnsTheFirstMessageForAFieldOrNull(): void
    {
        $result = $this->validateContact(['email' => 'invalid', 'name' => 'John Doe', 'message' => 'This is a test message']);

        $this->assertIsString($result->first('email'));
        $this->assertNull($result->first('name'));
        $this->assertNull($result->first('nonexistent'));
    }

    public function testMessagesAndViolationsCoverEveryError(): void
    {
        $result = $this->validateContact(['email' => 'invalid', 'name' => '', 'message' => '']);

        $this->assertNotEmpty($result->messages());
        $this->assertGreaterThanOrEqual(3, $result->violations()->count());
    }

    public function testEmptyIsValid(): void
    {
        $result = ValidationResult::empty();

        $this->assertTrue($result->isValid());
        $this->assertSame(0, $result->violations()->count());
    }

    public function testThrowIfFailedThrowsOnErrors(): void
    {
        $result = $this->validateContact(['email' => 'invalid', 'name' => 'John', 'message' => 'Valid message here']);

        $this->expectException(ValidationException::class);
        $result->throwIfFailed();
    }

    public function testThrowIfFailedDoesNothingWhenValid(): void
    {
        $this->expectNotToPerformAssertions();

        $this->validateContact(['email' => 'valid@example.com', 'name' => 'John Doe', 'message' => 'This is a valid message'])->throwIfFailed();
    }
}
