<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Routing\fixtures\json_api;

use Spline\JsonApi\JsonApiResource;

/** Declares its own operations and relationships, as entities([...]) reads them. */
class Article implements JsonApiResource
{
    public static function getResourceKey(): string
    {
        return 'article';
    }

    public function getId(): mixed
    {
        return 1;
    }

    public static function getApiFields(): array
    {
        return ['id', 'title'];
    }

    public static function getApiRelationships(): array
    {
        return ['author', 'comments'];
    }

    public static function getApiOperations(): array
    {
        return ['index' => true, 'show' => true, 'create' => true, 'update' => true, 'delete' => true];
    }
}
