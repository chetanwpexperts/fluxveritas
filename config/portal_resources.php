<?php
return [
    'connections'=>50,'webhook_sources'=>50,'mcp_connections'=>20,
    'events'=>(int)env('PORTAL_EVENT_LIMIT',100000),'daily_syncs'=>200,
    'sync_history_days'=>90,
];
