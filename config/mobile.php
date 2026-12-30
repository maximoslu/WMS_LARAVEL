<?php

return [
    'enabled' => env('WMS_MOBILE_LAB_ENABLED', false),
    'relocations_enabled' => env('WMS_MOBILE_RELOCATIONS_LAB_ENABLED', false),
    'lab_id' => env('WMS_MOBILE_LAB_ID'),
    'portal_drafts' => env('WMS_MOBILE_LAB_PORTAL_DRAFTS', false),
    'revision' => 1,
    'minimum_revision' => 1,
];
