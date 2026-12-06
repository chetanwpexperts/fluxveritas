<?php
declare(strict_types=1);

namespace Tests\Architecture;

/** Deterministic strongly connected components of a directed graph. */
final class DependencyGraph
{
    public static function cycles(array $edges): array
    {
        $index = 0;
        $indices = $low = $onStack = $stack = $cycles = [];
        $visit = function (string $node) use (&$visit, &$index, &$indices, &$low, &$onStack, &$stack, &$cycles, $edges): void {
            $indices[$node] = $low[$node] = $index++;
            $stack[] = $node;
            $onStack[$node] = true;
            foreach ($edges[$node] ?? [] as $next) {
                if (!isset($indices[$next])) {
                    $visit($next);
                    $low[$node] = min($low[$node], $low[$next]);
                } elseif (isset($onStack[$next])) {
                    $low[$node] = min($low[$node], $indices[$next]);
                }
            }
            if ($low[$node] !== $indices[$node]) {
                return;
            }
            $component = [];
            do {
                $member = array_pop($stack);
                unset($onStack[$member]);
                $component[] = $member;
            } while ($member !== $node);
            if (count($component) > 1 || in_array($node, $edges[$node] ?? [], true)) {
                sort($component, SORT_STRING);
                $cycles[] = $component;
            }
        };
        $nodes = array_keys($edges);
        sort($nodes, SORT_STRING);
        foreach ($nodes as $node) {
            if (!isset($indices[$node])) {
                $visit($node);
            }
        }
        usort($cycles, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));
        return $cycles;
    }
}
