<?php
namespace App\FluxMcp;

use App\Models\McpConnection;

/** Owner-assigned risk levels for MCP tools. Unknown or unset tools are medium. */
final class RiskPolicy
{
    public const LEVELS = ['low', 'medium', 'high'];
    public const DEFAULT = 'medium';

    public static function level(McpConnection $connection, string $tool): string
    {
        $level = ($connection->tool_risks ?? [])[$tool] ?? self::DEFAULT;
        return in_array($level, self::LEVELS, true) ? $level : self::DEFAULT;
    }

    /** Low-risk requests run without a second click only when the owner enabled it. */
    public static function runsWithoutSecondClick(McpConnection $connection, string $tool): bool
    {
        return (bool) $connection->auto_run_low && self::level($connection, $tool) === 'low';
    }

    public static function label(?string $level): string
    {
        return match ($level) {
            'low' => 'Low risk',
            'high' => 'High risk',
            default => 'Medium risk',
        };
    }

    /**
     * Plain-language description of what an approval will do. Values are shortened for
     * reading only; the full arguments stay visible beside it.
     *
     * @return array{action:string,details:array<int,string>,more:int}
     */
    public static function describe(string $tool, string $endpoint, string $arguments): array
    {
        $host = parse_url($endpoint, PHP_URL_HOST) ?: 'the remote server';
        $decoded = json_decode($arguments, true, 16);
        $details = [];
        $more = 0;
        if (is_array($decoded)) {
            foreach ($decoded as $key => $value) {
                if (count($details) >= 10) {
                    $more++;
                    continue;
                }
                $text = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $text = (string) $text;
                if (mb_strlen($text) > 80) {
                    $text = mb_substr($text, 0, 77).'...';
                }
                $details[] = $key.': '.$text;
            }
        }
        return ['action' => 'Run the tool “'.$tool.'” on '.$host, 'details' => $details, 'more' => $more];
    }
}
