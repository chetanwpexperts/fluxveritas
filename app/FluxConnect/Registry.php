<?php
namespace App\FluxConnect;
use InvalidArgumentException;
final class Registry {
    public const DRIVERS=['github'=>GitHubConnector::class,'gitlab'=>GitLabConnector::class,'rest'=>RestConnector::class];
    public function resolve(string $driver): Connector {
        $class=self::DRIVERS[$driver]??throw new InvalidArgumentException('Unsupported connector.');
        return app($class);
    }
}
