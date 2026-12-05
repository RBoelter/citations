<?php

/**
 * Code style check for this plugin - the same rules PKP applies to OJS and
 * pkp-lib.
 *
 * OJS' own .php-cs-fixer.php skips every directory under plugins/ that has its
 * own .git, so a mounted plugin is never covered by the instance's fixer. This
 * file reuses PKP's ruleset (lib/pkp/.php_cs_rules) and custom fixers instead.
 * The plugin is expected at <ojs>/plugins/generic/citations.
 *
 * Run from the OJS root:
 *   php lib/pkp/lib/vendor/bin/php-cs-fixer fix --dry-run --diff \
 *       --config=plugins/generic/citations/.php-cs-fixer.php
 */

$ojsRoot = dirname(__DIR__, 3);

$finder = PhpCsFixer\Finder::create()
    ->in(__DIR__)
    ->name('*.php')
    ->ignoreDotFiles(true)
    ->ignoreVCS(true)
    ->exclude(['cypress', 'css', 'images', 'js', 'locale', 'templates']);

$config = (new PhpCsFixer\Config())
    ->setRules(include $ojsRoot . '/lib/pkp/.php_cs_rules')
    ->setFinder($finder);

// PKP's own fixers (PKP/hookfixer) came with OJS 3.5; the 3.4 ruleset does
// not use them, so the same file serves both lines.
$pkpFixers = $ojsRoot . '/lib/pkp/classes/dev/fixers/bootstrap.php';
if (is_file($pkpFixers)) {
    require_once $pkpFixers;
    $config->registerCustomFixers(new PKP\dev\fixers\Fixers());
}

return $config;
