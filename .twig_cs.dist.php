<?php

/**
 * Twig coding standard of the GLPI plugins (needs a GLPI development checkout).
 *
 * @license GPL-3.0-or-later
 */

declare(strict_types=1);

use FriendsOfTwig\Twigcs\Config\Config;
use FriendsOfTwig\Twigcs\Finder\TemplateFinder;
use Glpi\Tools\GlpiTwigRuleset;

$finder = TemplateFinder::create()
    ->in(__DIR__ . '/templates')
    ->name('*.html.twig');

return Config::create()
    ->setFinder($finder)
    ->setRuleSet(GlpiTwigRuleset::class);
