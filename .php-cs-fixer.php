<?php

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__.'/src')
    ->in(__DIR__.'/tests')
    ->in(__DIR__.'/tests/fixtures/config')
    ->exclude([
        'Unit/Template/fixtures',
        'Unit/Toolkit/fixtures',
        'Unit/Data/fixtures',
        'App/FlatFile/fixtures',
        'fixtures',
    ])
    ->append([__FILE__, __DIR__.'/bootstrap.php']);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(false)
    ->setRules([
        '@PSR12' => true,
        '@Symfony' => true,
        'echo_tag_syntax' => ['format' => 'short'],
        'no_alternative_syntax' => false,
        // Inline /** @var */ and /** @phpstan-ignore */ are read by PHPStan;
        // turning them into plain comments would drop the types it relies on.
        'phpdoc_to_comment' => [
            'ignored_tags' => ['var', 'phpstan-var', 'phpstan-ignore', 'phpstan-ignore-next-line', 'phpstan-ignore-line'],
            'allow_before_return_statement' => true,
        ],
    ])
    ->setFinder($finder);
