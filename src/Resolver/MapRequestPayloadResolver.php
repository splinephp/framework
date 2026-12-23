<?php

declare(strict_types=1);

namespace Spline\Framework\Resolver;

use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Attributes\MapFilter;
use Spline\Framework\Attributes\MapQueryString;
use Spline\Framework\Attributes\MapRequestPayload;
use Spline\Framework\Form\ValidationResult;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
readonly class MapRequestPayloadResolver implements AttributeResolverInterface
{
    public function __construct(
        private DenormalizerInterface $serializer,
        private ServerRequestInterface $request,
        private ValidatorInterface $validator,
    ) {
    }

    public function supports(\ReflectionParameter $parameter): bool
    {
        return !empty($parameter->getAttributes(MapRequestPayload::class))
            || !empty($parameter->getAttributes(MapQueryString::class))
            || !empty($parameter->getAttributes(MapFilter::class));
    }

    /**
     * @throws \JsonException
     * @throws \Exception
     */
    public function resolve(\ReflectionParameter $parameter, array $providedParameters): object
    {
        $mapRequestPayload = $parameter->getAttributes(MapRequestPayload::class)[0] ?? null;
        $mapQueryString = $parameter->getAttributes(MapQueryString::class)[0] ?? null;
        $mapFilter = $parameter->getAttributes(MapFilter::class)[0] ?? null;

        if ($mapRequestPayload) {
            return $this->resolveRequestPayload($parameter, $mapRequestPayload->newInstance());
        }

        if ($mapQueryString) {
            return $this->resolveQueryString($parameter, $mapQueryString->newInstance());
        }

        if ($mapFilter) {
            return $this->resolveFilter($parameter, $mapFilter->newInstance());
        }

        throw new \LogicException('Unsupported attribute');
    }

    /**
     * @throws \JsonException
     * @throws \Exception
     */
    private function resolveRequestPayload(\ReflectionParameter $parameter, MapRequestPayload $attribute): object
    {
        // PSR-7 allows an object body; the denormalizer wants an array.
        $body = $this->request->getParsedBody();
        $array = is_array($body) ? $body : [];
        $className = $this->getClassName($parameter);

        [$payload, $violations] = $this->denormalizeAndValidate($array, $className);

        if ($violations->count() > 0) {
            if (!$attribute->throwOnError) {
                return new ResolvedPayload($payload, ValidationResult::fromViolations($violations));
            }

            throw new ValidationFailedException($payload, $violations);
        }

        if (!$attribute->throwOnError) {
            return new ResolvedPayload($payload, ValidationResult::empty());
        }

        return $payload;
    }

    private function resolveQueryString(\ReflectionParameter $parameter, MapQueryString $attribute): object
    {
        $queryParams = $this->request->getQueryParams();
        $className = $this->getClassName($parameter);

        if ($attribute->name) {
            // `?filter=foo` where an array is expected is an empty payload,
            // not a denormalizer exception.
            $nested = $queryParams[$attribute->name] ?? [];
            $queryParams = is_array($nested) ? $nested : [];
        }

        [$payload, $violations] = $this->denormalizeAndValidate($queryParams, $className);

        if ($violations->count() > 0) {
            if (!$attribute->throwOnError) {
                return new ResolvedPayload($payload, ValidationResult::fromViolations($violations));
            }

            throw new ValidationFailedException($payload, $violations);
        }

        if (!$attribute->throwOnError) {
            return new ResolvedPayload($payload, ValidationResult::empty());
        }

        return $payload;
    }

    /**
     * Input of the wrong type is reported as violations, not thrown.
     *
     * The constraints run only on a payload that denormalized cleanly: after a
     * type error its properties may be uninitialized, and a constraint that
     * reads one would fail with an \Error.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array{mixed, ConstraintViolationListInterface}
     */
    private function denormalizeAndValidate(array $data, string $className): array
    {
        try {
            $payload = $this->serializer->denormalize($data, $className, 'array', [
                DenormalizerInterface::COLLECT_DENORMALIZATION_ERRORS => true,
            ]);
        } catch (PartialDenormalizationException $e) {
            return [$e->getData(), $this->handlePartialDenormalization($e)];
        }

        return [$payload, $this->validator->validate($payload)];
    }

    private function resolveFilter(\ReflectionParameter $parameter, MapFilter $attribute): object
    {
        $queryParams = $this->request->getQueryParams();
        $className = $this->getClassName($parameter);

        // A real check, not assert(): assertions are compiled out in
        // production, where this would otherwise surface as an undefined
        // method call on whatever class the parameter named.
        if (!is_subclass_of($className, MapFilterInterface::class)) {
            throw new \LogicException(sprintf('#[MapFilter] parameter "$%s" must be typed with a class implementing %s, got "%s".', $parameter->getName(), MapFilterInterface::class, $className));
        }

        return $className::fromArray($queryParams);
    }

    private function getClassName(\ReflectionParameter $parameter): string
    {
        $type = $parameter->getType();

        if (!$type instanceof \ReflectionNamedType) {
            throw new \LogicException(sprintf('Parameter "%s" must have a named type hint.', $parameter->getName()));
        }

        return $type->getName();
    }

    private function handlePartialDenormalization(PartialDenormalizationException $e): ConstraintViolationList
    {
        $violations = new ConstraintViolationList();
        $trans = static fn ($m, $p) => strtr($m, $p);
        $errors = $e->getErrors();
        // A constructor that refuses a value is reported without a path, and
        // then again under the property's own name. Keep the one that says
        // which field is wrong.
        $located = array_filter($errors, static fn ($error) => null !== $error->getPath());
        foreach ($located ?: $errors as $error) {
            $parameters = [];
            $template = 'This value was of an unexpected type.';
            if ($expectedTypes = $error->getExpectedTypes()) {
                $template = 'This value should be of type {{ type }}.';
                $parameters['{{ type }}'] = implode('|', $expectedTypes);
            }
            if ($error->canUseMessageForUser()) {
                $parameters['hint'] = $error->getMessage();
            }
            $message = $trans($template, $parameters);
            $violations->add(new ConstraintViolation($message, $template, $parameters, null, $error->getPath(), null));
        }

        return $violations;
    }
}
