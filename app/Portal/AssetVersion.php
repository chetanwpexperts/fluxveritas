<?php
namespace App\Portal;

/**
 * Public asset URL with a content-based version, so browsers fetch the new file
 * after every deploy instead of keeping a stale cached copy.
 */
final class AssetVersion
{
    /** @var array<string,string> */
    private static array $versions = [];

    public static function url(string $path): string
    {
        $path = ltrim($path, '/');
        if (!array_key_exists($path, self::$versions)) {
            $file = public_path($path);
            self::$versions[$path] = is_file($file) ? substr((string) md5_file($file), 0, 12) : '';
        }
        $version = self::$versions[$path];
        return asset($path).($version !== '' ? '?v='.$version : '');
    }
}
