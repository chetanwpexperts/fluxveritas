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


    /** Resolve static references to PSR-4 application paths and report unresolved references. */
    public static function graph(array $edges, array $paths, array $policy): array
    {
        $lookup = [];
        $classes = [];
        $modules = [];
        $unresolved = [];
        foreach ($paths as $path) {
            $class = 'App\\'.str_replace('/', '\\', substr($path, 4, -4));
            $lookup[strtolower($class)] = $path;
            $classes[$path] = [];
            $owner = self::location($path, $policy);
            if (($owner[0] ?? null) === 'module') {
                $modules[$owner[1]] ??= [];
            }
        }
        foreach ($edges as $path => $targets) {
            $from = self::location($path, $policy);
            foreach ($targets as $target) {
                $destination = $lookup[strtolower($target)] ?? null;
                if ($destination === null) {
                    $unresolved[$path][] = $target;
                    continue;
                }
                if ($destination === $path) {
                    continue;
                }
                $classes[$path][] = $destination;
                $to = self::location($destination, $policy);
                if (($from[0] ?? null) === 'module' && ($to[0] ?? null) === 'module' && $from[1] !== $to[1]) {
                    $modules[$from[1]][] = $to[1];
                }
            }
        }
        foreach ($classes as &$targets) {
            $targets = array_values(array_unique($targets));
            sort($targets, SORT_STRING);
        }
        unset($targets);
        foreach ($modules as &$targets) {
            $targets = array_values(array_unique($targets));
            sort($targets, SORT_STRING);
        }
        unset($targets);
        ksort($unresolved);
        return [
            'class_cycles' => DependencyGraph::cycles($classes),
            'module_cycles' => DependencyGraph::cycles($modules),
            'unresolved_references' => $unresolved,
        ];
    }

    /** Framework helpers and dynamic invocation are forbidden in pure core layers. */
    public static function coreViolations(string $source): array
    {
        $nodes = (new ParserFactory())->createForNewestSupportedVersion()->parse($source) ?? [];
        $traverser = new NodeTraverser();
        $traverser->addVisitor(new NameResolver());
        $nodes = $traverser->traverse($nodes);
        $finder = new NodeFinder();
        $errors = [];
        $forbidden = ['app','resolve','config','request','response','abort','abort_if','abort_unless','auth','session','cache','dispatch','event','now','today','route','view','redirect','env','db','logger','report','collect','validator','storage_path','base_path','public_path','resource_path','database_path','file_get_contents','file_put_contents','fopen','curl_exec','exec','shell_exec','system','passthru','proc_open','call_user_func','call_user_func_array'];
        foreach ($finder->findInstanceOf($nodes, Node\Expr\FuncCall::class) as $call) {
            if (!$call->name instanceof Node\Name) {
                $errors[] = 'Dynamic function invocation at line '.$call->getStartLine();
                continue;
            }
            $parts = explode('\\', $call->name->toString());
            $name = strtolower(end($parts));
            if (in_array($name, $forbidden, true)) {
                $errors[] = 'Forbidden core function '.$name.' at line '.$call->getStartLine();
            }
        }
        return $errors;
    }

    public static function scan(string $root, array $policy): array
    {
        $errors = [];
        $edges = [];
        $paths = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            $root.'/app', \FilesystemIterator::SKIP_DOTS
        ));
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root)+1));
            $paths[] = $path;
            $from = self::location($path, $policy);
            if ($from === null) {
                $errors[] = $path.': no declared owner or valid module layer';
                continue;
            }
            $source = file_get_contents($file->getPathname());
            if ($source === false) {
                throw new \RuntimeException('Cannot read '.$path);
            }
            if ($from[0] === 'module' && in_array($from[2], ['Domain','Contracts','Application'], true)) {
                foreach (self::coreViolations($source) as $reason) {
                    $errors[] = $path.': '.$reason;
                }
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
        $graph = self::graph($edges, $paths, $policy);
        foreach ($graph['module_cycles'] as $cycle) {
            $errors[] = 'Module dependency cycle: '.implode(' -> ', $cycle);
        }
        foreach ($graph['class_cycles'] as $cycle) {
            if (array_filter($cycle, fn ($path) => str_starts_with($path, 'app/Modules/'))) {
                $errors[] = 'Class dependency cycle involving modular code: '.implode(', ', $cycle);
            }
        }
        sort($errors);
        return ['edges' => $edges, 'errors' => $errors] + $graph;
    }
}
