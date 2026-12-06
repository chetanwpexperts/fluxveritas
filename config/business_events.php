<?php
return [
    'batch_size' => (int)env('BUSINESS_EVENT_BATCH_SIZE',50),
    'retention_days' => (int)env('BUSINESS_EVENT_RETENTION_DAYS',90),
];
