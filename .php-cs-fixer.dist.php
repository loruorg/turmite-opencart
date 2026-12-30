<?php

return (new PhpCsFixer\Config())
    ->setUnsupportedPhpVersionAllowed(true)
    ->setRules([
        '@Symfony' => true,
        'blank_line_after_opening_tag' => false,
        'concat_space' => ['spacing' => 'one'],
        'global_namespace_import' => false,
        'native_function_invocation' => false,
        'no_superfluous_phpdoc_tags' => false,
        'phpdoc_summary' => false,
        'phpdoc_to_comment' => false,
        'phpdoc_align' => ['align' => 'left'],
        'single_line_throw' => false,
        // PHP 7.4 has no comma after the last parameter.
        'trailing_comma_in_multiline' => ['elements' => ['arrays']],
        'visibility_required' => ['elements' => ['method', 'property']],
        'yoda_style' => false,
    ])
    ->setFinder(PhpCsFixer\Finder::create()->in(__DIR__)->exclude('dist')->append([__FILE__]));
