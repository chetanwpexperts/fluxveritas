<?php
namespace App\FluxConnect;
use App\Models\ToolConnection;
interface Connector {
    /** Return a bounded batch of normalized events, or throw on failure. */
    public function fetch(ToolConnection $connection): array;
}
