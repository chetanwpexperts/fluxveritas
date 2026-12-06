<?php
declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';

$root = dirname(__DIR__, 2);
$policy = json_decode(file_get_contents($root.'/docs/architecture/module-policy.json'), true, 512, JSON_THROW_ON_ERROR);
$result = \Tests\Architecture\ModuleGuard::scan($root, $policy);
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
exit($result['errors'] === [] ? 0 : 1);
