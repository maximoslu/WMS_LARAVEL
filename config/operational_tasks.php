<?php

return [
    'assignment_ttl_seconds' => (int) env('WMS_TASK_ASSIGNMENT_TTL_SECONDS', 300),
    'heartbeat_seconds' => (int) env('WMS_TASK_HEARTBEAT_SECONDS', 60),
];
