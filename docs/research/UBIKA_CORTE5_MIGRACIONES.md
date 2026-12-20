# Migraciones del quinto corte

## 38 adiciones respecto de main 997556d

- `2026_12_16_100000_create_location_capacity_settings.php`
- `2026_12_16_110000_create_stock_putaways.php`
- `2026_12_16_153700_protect_pilot_locations.php`
- `2026_12_17_070000_create_putaway_pilot_closures.php`
- `2026_12_17_083500_create_pilot_retirements.php`
- `2026_12_17_100000_create_guided_pickings.php`
- `2026_12_17_100000_create_packing_station.php`
- `2026_12_17_100100_extend_guided_picking_continuation.php`
- `2026_12_17_104500_create_client_delivery_recipients_table.php`
- `2026_12_17_110000_add_blind_counts_to_stock_inventory.php`
- `2026_12_17_110000_create_dispatch_manifests.php`
- `2026_12_17_120000_link_guided_pickings_to_dispatches.php`
- `2026_12_17_121000_create_return_inspections.php`
- `2026_12_17_130000_add_portal_reference_to_merchandise_requests.php`
- `2026_12_17_140000_create_logistics_billing.php`
- `2026_12_17_150000_add_dispatch_delivery_tracking.php`
- `2026_12_17_150000_add_portal_return_request_key.php`
- `2026_12_17_150000_create_portal_self_service_tables.php`
- `2026_12_17_150100_add_optional_two_factor_to_users.php`
- `2026_12_17_150200_add_return_reference_to_portal_cases.php`
- `2026_12_18_060000_complete_logistics_billing.php`
- `2026_12_18_060000_create_warehouse_plan_revisions.php`
- `2026_12_18_073000_create_capacity_scenarios.php`
- `2026_12_18_090000_create_integration_lab_tables.php`
- `2026_12_18_090000_create_picking_waves.php`
- `2026_12_18_091000_create_buyer_operation_access.php`
- `2026_12_18_091000_create_picking_replenishments.php`
- `2026_12_18_092000_add_lab_catalog_and_incremental_changes.php`
- `2026_12_18_092000_add_physical_custody_to_picking_waves.php`
- `2026_12_18_093000_add_pda_execution_to_picking_replenishments.php`
- `2026_12_18_093000_create_simulated_carrier_labels.php`
- `2026_12_18_094000_create_order_process_versions.php`
- `2026_12_18_095000_create_cross_dock_links.php`
- `2026_12_18_101000_create_packing_recipient_checks.php`
- `2026_12_18_110000_add_client_logistics_profiles.php`
- `2026_12_18_111000_allow_partial_cross_dock_receipts.php`
- `2026_12_18_143000_create_training_workspaces.php`
- `2026_12_18_160000_add_packing_billing_service.php`

## Ocho adiciones respecto del cuarto corte 608c691

- `2026_12_18_073000_create_capacity_scenarios.php`
- `2026_12_18_093000_add_pda_execution_to_picking_replenishments.php`
- `2026_12_18_094000_create_order_process_versions.php`
- `2026_12_18_095000_create_cross_dock_links.php`
- `2026_12_18_101000_create_packing_recipient_checks.php`
- `2026_12_18_111000_allow_partial_cross_dock_receipts.php`
- `2026_12_18_143000_create_training_workspaces.php`
- `2026_12_18_160000_add_packing_billing_service.php`

La reversión de la migración PDA de reposición elimina la clave foránea de operario antes de retirar el índice compuesto. El ensayo se limita al esquema aislado previo a la activación. En producción, usar el plan de recuperación publicado.


## Adiciones al incorporar los resultados U15

- Cross-docking amplía el índice de los vínculos de recepción, añade un UUID de operación anulable y conserva los registros anteriores. El descenso a un solo vínculo por línea falla si existen líneas con más de una recepción o si hay claves de operación que se perderían, incluso en una línea con un único vínculo. Si ya hay actividad, el retorno se planifica conservando el esquema y suspendiendo el circuito afectado hasta conciliar.
- El catálogo incorpora PACKING sin crear tarifas, cargos ni activaciones. La reversión se bloquea cuando la fila tiene una tarifa u operación asociada. Antes de promover, que Administración compruebe por lectura cualquier colisión de código con un servicio creado previamente. El caso NIMBO ensayó la aplicación, reversión y reaplicación del catálogo sobre esquema 126, con stock, movimientos, reservas y registros económicos de laboratorio conservados.
