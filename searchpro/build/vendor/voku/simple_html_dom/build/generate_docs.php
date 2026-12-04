<?php

namespace BerqWP\Dependencies;

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/vendor/autoload.php';
$readmeText = (new \BerqWP\Dependencies\voku\PhpReadmeHelper\GenerateApi())->generate(__DIR__ . '/../src/', __DIR__ . '/docs/api.md', [\BerqWP\Dependencies\voku\helper\DomParserInterface::class, \BerqWP\Dependencies\voku\helper\SimpleHtmlDomNodeInterface::class, \BerqWP\Dependencies\voku\helper\SimpleHtmlDomInterface::class]);
\file_put_contents(__DIR__ . '/../README_API.md', $readmeText);
