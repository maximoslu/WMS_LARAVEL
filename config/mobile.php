<?php

$grouped = env('WMS_MOBILE_LAB_VARIANT') === 'grouped';

return [
    'location_capacity' => $grouped && env('WMS_MOBILE_LAB_LOCATION_CAPACITY', false) === true,
    'inventory_movement_history' => $grouped && env('WMS_MOBILE_LAB_INVENTORY_MOVEMENT_HISTORY', false) === true,
    'packing_read' => env('WMS_MOBILE_LAB_PACKING_READ', false),
    'dispatch_loading_read' => $grouped && env('WMS_MOBILE_LAB_DISPATCH_LOADING_READ', false) === true,
    'packing_parcel' => $grouped && env('WMS_MOBILE_LAB_PACKING_PARCEL', false) === true,
    'packing_confirm' => $grouped && env('WMS_MOBILE_LAB_PACKING_CONFIRM', false) === true,
    'enabled' => env('WMS_MOBILE_LAB_ENABLED', false),
    'variant' => $grouped ? 'grouped' : 'stable',
    'relocations_enabled' => $grouped || (env('WMS_MOBILE_RELOCATIONS_LAB_ENABLED', false) === true),
    'lab_id' => env('WMS_MOBILE_LAB_ID'),
    'portal_drafts' => $grouped || (env('WMS_MOBILE_LAB_PORTAL_DRAFTS', false) === true),
    'portal_draft_edit' => $grouped && env('WMS_MOBILE_LAB_PORTAL_DRAFT_EDIT', false) === true,
    'portal_draft_submit' => $grouped && env('WMS_MOBILE_LAB_PORTAL_DRAFT_SUBMIT', false) === true,
    'portal_incident_cases' => $grouped && env('WMS_MOBILE_LAB_PORTAL_INCIDENT_CASES', false) === true,
    'inbound_inbox' => $grouped,
    'inbound_alert_preferences' => $grouped && env('WMS_MOBILE_LAB_INBOUND_ALERT_PREFERENCES', false) === true,
    'blind_counts' => $grouped,
    'putaway_confirm' => $grouped && env('WMS_MOBILE_LAB_PUTAWAY_CONFIRM', false) === true,
    'blind_capture' => $grouped && env('WMS_MOBILE_LAB_BLIND_CAPTURE', false) === true,
    'picking_planning' => $grouped,
    'picking_detail' => $grouped,
    'picking_confirm' => $grouped && env('WMS_MOBILE_LAB_PICKING_CONFIRM', false) === true,
    'picking_shortage' => $grouped && env('WMS_MOBILE_LAB_PICKING_SHORTAGE', false) === true,
    'picking_shortage_read' => $grouped && env('WMS_MOBILE_LAB_PICKING_SHORTAGE_READ', false) === true,
    'receipt_quarantine_read' => $grouped && env('WMS_MOBILE_LAB_RECEIPT_QUARANTINE_READ', false) === true,
    'guided_receipts' => $grouped && env('WMS_MOBILE_LAB_GUIDED_RECEIPTS', false) === true,
    'revision' => 1,
    'minimum_revision' => 1,
];
