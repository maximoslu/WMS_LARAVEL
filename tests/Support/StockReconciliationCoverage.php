<?php

namespace Tests\Support;

use RuntimeException;

final class StockReconciliationCoverage
{
    public static function forMode(string $mode): array
    {
        $peaks = 'peak_1 peak_2 peak_3 peak_4 peak_5 peak_6 peak_7 peak_8 peak_9 peak_10';
        $tables = [
            'clients' => 'code active merchandise_management_mode unit_managed_sku_prefix allow_unit_stock_deficit stock_reservations_enabled_at stock_rotation_policy allow_order_line_required_units',
            'goods_dispatch_line_allocations' => 'goods_dispatch_line_id stock_pallet_id lot location_text units_per_pallet loaded_pallets loaded_partial_units selected_peaks serial_numbers logistic_unit_codes',
            'goods_dispatch_lines' => 'goods_dispatch_id item_id stock_pallet_id source_request_line_id line_type stock_peak_index sku lot units_per_pallet units_per_peak requested_units requested_pallets requested_peaks loaded_pallets loaded_peaks loaded_partial_units automatic_unit_allocation confirmed_at',
            'goods_dispatches' => 'dispatch_number client_id merchandise_request_id shipment_sequence type status stock_applied_at warehouse_stock_applied_at sent_at completed_at',
            'goods_receipt_lines' => "goods_receipt_id item_id sku lot shelf_life serial_numbers quantity_units units_per_pallet pallet_count pico_units location_id $peaks",
            'goods_receipts' => 'client_id supplier_id receipt_number external_document_number status received_at confirmed_at stock_applied_at inbound_notice_id',
            'inbound_notice_lines' => 'inbound_notice_id item_id expected_units',
            'inbound_notices' => 'client_id warehouse_id supplier_id booking_id expected_on external_source external_id external_key external_fingerprint',
            'inventory_movements' => 'uuid correlation_id idempotency_key client_id item_id stock_pallet_id movement_type source source_type source_id source_line_type source_line_id warehouse_id location_id from_warehouse_id from_location_id to_warehouse_id to_location_id lot units_before units_delta units_after full_pallets_before full_pallets_delta full_pallets_after warehouse_pallets_before warehouse_pallets_delta warehouse_pallets_after peaks_before peaks_delta peaks_after metadata reversal_of_id effective_at recorded_at',
            'items' => 'client_id sku lot lot_key merchandise_management_mode units_per_pallet status stock_category default_location_id active catalog',
            'locations' => 'warehouse_id code active zone aisle rack level position',
            'logistic_unit_events' => 'logistic_unit_id event detail created_at',
            'logistic_units' => 'client_id stock_pallet_id code status kind contents operation_key operation_index operation_fingerprint',
            'merchandise_request_lines' => 'merchandise_request_id item_id stock_pallet_id line_type stock_peak_index lot requested_units required_units requested_pallets requested_peaks units_per_pallet units_per_peak prepared_units prepared_pallets prepared_peaks',
            'merchandise_requests' => 'client_id status service_level requested_date prepared_at shipped_at completed_at cancelled_at completed_with_shortfall remainder_closed_at remainder_close_snapshot',
            'receipt_quarantine_cases' => 'goods_receipt_id goods_receipt_line_id warehouse_id stock_pallet_id quantity_units status operation_key held_at release_operation_key released_at',
            'stock_pallets' => "client_id item_id goods_receipt_id stock_import_id location_id location_text pallet_code lot shelf_life shelf_life_key serial_tracked quantity_units units_per_pallet full_pallets peaks_count warehouse_pallets $peaks received_at status stock_category blocked_reason active unit_management_converted_at",
            'stock_reservation_events' => 'stock_reservation_id merchandise_request_id goods_dispatch_id reverts_event_id operation_key fingerprint event before_units after_units reason details created_at',
            'stock_reservations' => 'client_id merchandise_request_id merchandise_request_line_id stock_pallet_id logistic_unit_id remaining_units serials expires_at',
            'stock_serials' => 'item_id stock_pallet_id goods_receipt_line_id number number_key',
            'warehouses' => 'client_id code active',
        ];

        if ($mode === 'expanded') {
            $tables['clients'] .= ' logistics_preparation';
            $tables['merchandise_request_lines'] .= ' logistics_authorization';
            $tables += [
                'cross_dock_links' => 'merchandise_request_line_id receipt_movement_id stock_reservation_id quantity_units',
                'guided_picking_lines' => 'guided_picking_id operational_task_step_id merchandise_request_line_id stock_reservation_id stock_pallet_id planned_units picked_units plan observation',
                'guided_picking_shortages' => 'guided_picking_line_id reference client_id warehouse_id order_id order_line_id item_id location_id stock_pallet_id missing_units released_units reason reconciled_at',
                'guided_pickings' => 'merchandise_request_id operational_task_id preparation_uuid cancelled_at handed_off_at handoff continued_from_id goods_dispatch_id',
            ];
        } elseif ($mode !== 'classic') {
            throw new RuntimeException('Modo fuera del contrato.');
        }

        ksort($tables, SORT_STRING);

        return array_map(fn (string $columns): array => explode(' ', 'id '.$columns), $tables);
    }
}
