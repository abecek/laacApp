<?php

declare(strict_types=1);

use App\Infrastructure\Release\GitBuildVersion;
use App\Infrastructure\Release\LaacVersion;
use Illuminate\Filesystem\Filesystem;

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';

$version = (new GitBuildVersion)->forCheckout($root);
if ($version !== null) {
    (new Filesystem)->replace($root.'/'.LaacVersion::METADATA_PATH, $version.PHP_EOL, 0644);
    echo 'LAAC '.$version.PHP_EOL;
}
