<?php

declare(strict_types=1);

namespace Spline\Framework\Form;

use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Immutable validation result object.
 *
 * This class is readonly and safe for RoadRunner - no mutable state.
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
final readonly class ValidationResult
{
    /** @var array<string, array<string>> field names mapped to error messages */
    private array $errors;

    private function __construct(
        private ConstraintViolationListInterface $violations,
    ) {
        $this->errors = $this->buildErrors($violations);
    }

    public static function fromViolations(ConstraintViolationListInterface $violations): self
    {
        return new self($violations);
    }

    public static function empty(): self
    {
        return new self(new ConstraintViolationList());
    }

    public function isValid(): bool
    {
        return 0 === $this->violations->count();
    }

    public function hasErrors(): bool
    {
        return !$this->isValid();
    }

    /**
     * Get all validation errors as an array.
     *
     * @return array<string, array<string>> Field names mapped to error messages
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @return array<string, array<string>>
     */
    private function buildErrors(ConstraintViolationListInterface $violations): array
    {
        $errors = [];

        foreach ($violations as $violation) {
            $message = $violation->getMessage();

            // Remove the surrounding brackets from property path
            // e.g., "[email]" becomes "email"
            $field = trim($violation->getPropertyPath(), '[]');

            $errors[$field][] = (string) $message;
        }

        return $errors;
    }

    /**
     * Get the first error message for a field.
     */
    public function first(string $field): ?string
    {
        $errors = $this->errors();

        return $errors[$field][0] ?? null;
    }

    /**
     * Get all error messages as a flat array.
     *
     * @return array<string>
     */
    public function messages(): array
    {
        $messages = [];

        foreach ($this->violations as $violation) {
            $messages[] = (string) $violation->getMessage();
        }

        return $messages;
    }

    /**
     * Get the underlying violations list.
     */
    public function violations(): ConstraintViolationListInterface
    {
        return $this->violations;
    }

    /**
     * Throw an exception if validation failed.
     *
     * @throws ValidationException
     */
    public function throwIfFailed(): void
    {
        if ($this->hasErrors()) {
            throw new ValidationException($this);
        }
    }
}
