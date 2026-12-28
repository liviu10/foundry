<?php

declare(strict_types=1);

/*
 * Site configuration. Paths are absolute; everything else is plain data.
 * The library itself (library/) is only READ at build time and never modified.
 */

$root = dirname(__DIR__);

return [
    'name' => 'Foundry',
    'tagline' => 'Standalone, zero-dependency PHP utility classes',
    'base_url' => 'https://foundry.insightdevhub.ro',
    'repo_url' => 'https://github.com/liviu10/foundry',
    'author' => [
        'name' => 'Liviu Voica',
        'brand' => 'Insight Dev Hub',
        'url' => 'https://insightdevhub.ro/en',
    ],
    'language' => 'en',
    'license' => 'MIT',

    'source_dir' => $root.'/library/src',
    'readme' => $root.'/library/README.md',
    'content_dir' => $root.'/content',
    'templates_dir' => $root.'/templates',
    'assets_dir' => $root.'/assets',
    'output_dir' => $root.'/public',

    'download' => [
        'file' => 'foundry-php83.zip',
        'folder' => 'foundry',          // top-level folder inside the archive
        'url' => 'https://github.com/liviu10/foundry/releases/latest/download/foundry-php83.zip',
        'releases_url' => 'https://github.com/liviu10/foundry/releases',
    ],

    // Sidebar groups for hand-written pages (content/guides/<slug>.md), in display order.
    'guides' => [
        'Getting started' => ['installation', 'usage', 'bootstrap', 'design-principles'],
        'Guides' => ['form-handling', 'imports-exports', 'databases'],
    ],

    // URL slugs that the automatic kebab-case conversion would get wrong.
    'slug_overrides' => [
        'MySQL' => 'mysql',
        'SQLite' => 'sqlite',
    ],
];
