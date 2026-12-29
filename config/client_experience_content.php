<?php

return [
    'editor_ids' => array_values(array_map(
        'intval',
        array_filter(array_map('trim', explode(',', (string) env('WMS_CLIENT_EXPERIENCE_EDITOR_IDS', ''))),
            static fn (string $id): bool => ctype_digit($id) && (int) $id > 0),
    )),
];
