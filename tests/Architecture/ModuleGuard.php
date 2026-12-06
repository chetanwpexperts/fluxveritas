<?php
declare(strict_types=1);

namespace Tests\Architecture;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

/** Static class-name reference analysis; not a proof of runtime isolation. */
final class ModuleGuard
{
    public static function references(string $source): array
    {
        $parser = (new ParserFactory())->createForNewestSupportedVersion();
        $nodes = $parser->parse($source) ?? [];
        $traverser = new NodeTraverser();
        $traverser->addVisitor(new NameResolver());
        $nodes = $traverser->traverse($nodes);
        $names = [];
        foreach ((new NodeFinder())->findInstanceOf($nodes, Node\Name::class) as $name) {
            if ($name instanceof Node\Name\FullyQualified) {
                $names[] = $name->toString();
            }
        }
        $names = array_values(array_unique($names));
        sort($names);
        return $names;
    }

    public static function location(string $path, array $policy): ?array
    {
        if (isset($policy['legacy'][$path])) {
            return ['legacy', $policy['legacy'][$path], 'Legacy'];
        }
        if (preg_match('~^app/Modules/([^/]+)/([^/]+)/.+\.php$~D', $path, $m)
            && in_array($m[1], $policy['modules'], true)
            && in_array($m[2], $policy['layers'], true)) {
            return ['module', $m[1], $m[2]];
        }
        return null;
    }

    public static function violation(array $from, string $target): ?string
    {
        $parts = explode('\\', $target);
        if ($from[0] === 'legacy') {
            if (($parts[0] ?? '') === 'App' && ($parts[1] ?? '') === 'Modules'
                && !in_array($parts[3] ?? '', ['Contracts'], true)
                && $from[1] !== 'Composition') {
                return 'Legacy code must use module contracts; composition root may wire adapters';
            }
            return null;
        }
        $layer = $from[2];
        $internal = ($parts[0] ?? '') === 'App';
        if (!$internal) {
            // Pure contracts and domain may use PHP built-ins and own
            // namespaces only. Explicitly reject framework/provider namespaces.
            if (in_array($layer, ['Domain', 'Contracts', 'Application'], true)
                && count($parts) > 1) {
                return 'Core layers cannot depend on external namespaces';
            }
            return null;
        }
        if (($parts[1] ?? '') !== 'Modules') {
            return in_array($layer, ['Infrastructure', 'Presentation'], true)
                ? null : 'Core layers cannot depend on legacy App classes';
        }
        $module = $parts[2] ?? '';
        $targetLayer = $parts[3] ?? '';
        if ($module !== $from[1]) {
            return $targetLayer === 'Contracts' && !in_array($layer, ['Domain', 'Contracts'], true)
                ? null : 'Cross-module references require public contracts from an outer layer';
        }
        $allowed = match ($layer) {
            'Domain' => ['Domain'],
            'Contracts' => ['Contracts'],
            'Application' => ['Domain', 'Contracts', 'Application'],
            'Infrastructure' => ['Domain', 'Contracts', 'Application', 'Infrastructure'],
            'Presentation' => ['Contracts', 'Application', 'Presentation'],
            default => [],
        };
        return in_array($targetLayer, $allowed, true) ? null : 'Forbidden same-module layer dependency';
    }

    public static function scan(string $root, array $policy): array
    {
        $errors = [];
        $edges = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            $root.'/app', \FilesystemIterator::SKIP_DOTS
        ));
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root)+1));
            $from = self::location($path, $policy);
            if ($from === null) {
                $errors[] = $path.': no declared owner or valid module layer';
                continue;
            }
            $source = file_get_contents($file->getPathname());
            if ($source === false) {
                throw new \RuntimeException('Cannot read '.$path);
            }
            foreach (self::references($source) as $target) {
                if (str_starts_with($target, 'App\\')) {
                    $edges[$path][] = $target;
                }
                if (($reason = self::violation($from, $target)) !== null) {
                    $errors[] = $path.' -> '.$target.': '.$reason;
                }
            }
        }
        ksort($edges);
        sort($errors);
        return ['edges' => $edges, 'errors' => $errors];
    }
}
