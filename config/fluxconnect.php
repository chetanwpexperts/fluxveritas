<?php
return [
    // Exact HTTPS hostnames controlled by the deployment operator.
    'rest_hosts' => array_values(array_filter(array_map('trim',explode(',',(string)env('FLUXCONNECT_REST_HOSTS',''))))),
];
