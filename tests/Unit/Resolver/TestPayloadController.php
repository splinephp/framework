<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Resolver;

use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Attributes\MapQueryString;
use Spline\Framework\Attributes\MapRequestPayload;
use Spline\Framework\Form\ValidationResult;

class TestPayloadController
{
    public function storeWithThrow(
        ServerRequestInterface $request,
        #[MapRequestPayload] TestCreateUserDto $dto,
    ): void {
    }

    public function storeWithValidationResult(
        ServerRequestInterface $request,
        #[MapRequestPayload(throwOnError: false)] TestCreateUserDto $dto,
        ValidationResult $result,
    ): void {
    }

    public function listWithValidationResult(
        ServerRequestInterface $request,
        #[MapQueryString(throwOnError: false)] TestCreateUserDto $query,
        ValidationResult $result,
    ): void {
    }

    public function storeWithValidationResultFirst(
        ValidationResult $result,
        #[MapRequestPayload(throwOnError: false)] TestCreateUserDto $dto,
    ): void {
    }

    public function listNamedQuery(
        #[MapQueryString(name: 'query', throwOnError: false)] TestCreateUserDto $query,
    ): void {
    }

    public function storeTyped(#[MapRequestPayload] TestTypedDto $dto): void
    {
    }

    public function storeTypedWithResult(
        #[MapRequestPayload(throwOnError: false)] TestTypedDto $dto,
        ValidationResult $result,
    ): void {
    }

    public function listTyped(#[MapQueryString] TestTypedDto $dto): void
    {
    }

    public function listTypedWithResult(
        #[MapQueryString(throwOnError: false)] TestTypedDto $dto,
        ValidationResult $result,
    ): void {
    }

    public function storeDefault(
        ServerRequestInterface $request,
        #[MapRequestPayload] TestCreateUserDto $dto,
    ): void {
    }
}
