<?php

use Spline\Framework\PHPStan\Doctrine\ObjectMetadataResolver;

return [
    'includes' => [
        __DIR__.'/extension.php',
        __DIR__.'/vendor/phpstan/phpstan-phpunit/extension.neon',
    ],
    'services' => [
        'splineDoctrine.objectMetadataResolver' => [
            'class' => ObjectMetadataResolver::class,
            'arguments' => [
                'objectManagerLoader' => __DIR__.'/tests/phpstan-object-manager.php',
            ],
        ],
    ],
    'parameters' => [
        'level' => 8,
        'paths' => [__DIR__.'/src', __DIR__.'/tests'],
        'excludePaths' => [
            'analyseAndScan' => [
                __DIR__.'/vendor/*',
                // Toolkit: utility classes ported from Kirby CMS; excluded from
                // static analysis.
                __DIR__.'/src/Toolkit/*',
                // Fixture files: sample "app" source code used as generator
                // input/output in tests, referencing intentionally fake classes.
                __DIR__.'/tests/*/fixtures/*',
                __DIR__.'/tests/*/*/fixtures/*',
                // Collection/Html use PHP magic methods (__get/__set/__call/__callStatic)
                // over genuinely arbitrary, unenumerable keys/tags — not visible to static
                // analysis without a dedicated PHPStan reflection extension.
                __DIR__.'/tests/Unit/Toolkit/CollectionGetterTest.php*',
                __DIR__.'/tests/Unit/Toolkit/CollectionMutatorTest.php*',
                __DIR__.'/tests/Unit/Toolkit/HtmlTest.php*',
                // Fixture controller classes whose constructors are never invoked —
                // only inspected via Reflection to test argument-resolution metadata.
                __DIR__.'/tests/Unit/DependencyInjection/ReflectionControllerArgumentResolverTest.php*',
            ],
        ],
        // Not the level: level 9 is 577 findings on this codebase, nearly all
        // of them annotating genuinely-mixed data, which buys a baseline
        // rather than a bug. These two are the checks that find bugs at
        // level 8 — an unassigned typed property is a fatal Error at runtime,
        // and a return type wider than what a method can return is a
        // contract that lies.
        'checkUninitializedProperties' => true,
        'checkTooWideReturnTypesInProtectedAndPublicMethods' => true,
        'ignoreErrors' => [
            // Doctrine ORM writes $id via reflection — not visible to static analysis
            ['message' => '#Property .+::\$id is never written, only read\.#', 'reportUnmatched' => false],
            ['message' => '#Property .+::\$id \(int\|null\) is never assigned int so it can be removed from the property type\.#', 'reportUnmatched' => false],
            // PHPStan extension code necessarily depends on non-BC-covered
            // reflection internals (DummyParameter) — same trade-off phpstan-doctrine
            // itself makes for the equivalent magic-method reflection extension.
            ['identifier' => 'phpstanApi.constructor', 'path' => __DIR__.'/src/PHPStan/*', 'reportUnmatched' => false],
            // PHPStan treats unserialize() as never throwing. It does throw:
            // it runs the class's __unserialize()/__wakeup() and any error
            // handler in place, and those throws are exactly what these files
            // catch — TokenUnserializer's handler turns a malformed payload
            // into an ErrorException, and the forged-payload tests expect a
            // token's __unserialize() to reject what they feed it.
            ['identifier' => 'catch.neverThrown', 'path' => __DIR__.'/src/Security/TokenUnserializer.php', 'reportUnmatched' => false],
            ['identifier' => 'catch.neverThrown', 'path' => __DIR__.'/tests/Unit/Security/Token/*', 'reportUnmatched' => false],
            ['identifier' => 'deadCode.unreachable', 'path' => __DIR__.'/tests/Unit/Security/Token/UnserializeTrampolineTest.php', 'reportUnmatched' => false],
            // PHPStan sees password_verify() as pure, so a call that drops the
            // result looks useless. Here the time it takes is the point: the
            // dummy verify makes a login for an unknown user cost as much as
            // one for a known user, so timing does not reveal which accounts
            // exist. Do not remove these calls.
            ['message' => '#^Call to function password_verify\(\) on a separate line has no effect\.$#', 'path' => __DIR__.'/src/Security/Authenticator/BasicAuthenticator.php', 'reportUnmatched' => false],
            ['message' => '#^Call to function password_verify\(\) on a separate line has no effect\.$#', 'path' => __DIR__.'/src/Security/Authenticator/FormLoginAuthenticator.php', 'reportUnmatched' => false],
            ['message' => '#^Call to function password_verify\(\) on a separate line has no effect\.$#', 'path' => __DIR__.'/src/Security/User/UserPasswordHasher.php', 'reportUnmatched' => false],
            // phpstan-phpunit flags an assertInstanceOf() whose subject is already
            // of that type as redundant. In the suite these are deliberate: they
            // document the contract a factory or resolver is expected to honour,
            // so a later signature change surfaces as a failing assertion rather
            // than a silently weakened test. The extension's real value here is
            // narrowing after assertions and `method.impossibleType`, both of
            // which stay on.
            ['identifier' => 'method.alreadyNarrowedType', 'path' => __DIR__.'/tests/*', 'reportUnmatched' => false],
            // checkUninitializedProperties, for the three shapes where a typed
            // property is legitimately assigned outside the constructor. Scoped
            // to the classes that do it, so the check still catches the case it
            // is here for: a property nothing ever assigns.
            //
            // 1. Doctrine writes entity ids and lifecycle timestamps by
            //    reflection, after construction.
            ['identifier' => 'property.uninitialized', 'path' => __DIR__.'/tests/App/Entity/*', 'reportUnmatched' => false],
            // 2. Kernel and controller services are assigned by an initializer
            //    the framework calls before anything can read them:
            //    AbstractController::setSubscribedServices() (final) and the
            //    kernel's own boot path.
            ['identifier' => 'property.uninitialized', 'path' => __DIR__.'/src/Core/AbstractController.php*', 'reportUnmatched' => false],
            ['identifier' => 'property.uninitialized', 'path' => __DIR__.'/src/Core/Kernel.php*', 'reportUnmatched' => false],
            // 3. Console and query builders assigned by the framework's own
            //    initialize()/configure() hooks before execute() runs.
            ['identifier' => 'property.uninitialized', 'path' => __DIR__.'/src/Console/Helper/Descriptor.php*', 'reportUnmatched' => false],
            ['identifier' => 'property.uninitialized', 'path' => __DIR__.'/src/Doctrine/DoctrineOrmPagination.php*', 'reportUnmatched' => false],
            ['identifier' => 'property.uninitialized', 'path' => __DIR__.'/src/Doctrine/QueryBuilder.php*', 'reportUnmatched' => false],
        ],
    ],
];
