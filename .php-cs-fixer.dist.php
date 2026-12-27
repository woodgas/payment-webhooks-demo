<?php

$finder = (new PhpCsFixer\Finder())
    ->in([__DIR__.'/src', __DIR__.'/tests', __DIR__.'/migrations']);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        '@Symfony:risky' => true,
        'declare_strict_types' => true,
        'yoda_style' => ['equal' => false, 'identical' => false, 'less_and_greater' => false],
        'not_operator_with_successor_space' => true,
        'concat_space' => ['spacing' => 'none'],
        'native_function_invocation' => ['include' => [], 'strict' => true],
        'native_constant_invocation' => ['fix_built_in' => false, 'include' => [], 'strict' => true],
    ])
    ->setFinder($finder);
