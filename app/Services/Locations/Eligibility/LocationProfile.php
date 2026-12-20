<?php

declare(strict_types=1);

namespace App\Services\Locations\Eligibility;

final readonly class LocationProfile
{
    /**
     * @param  list<int>|null  $clientIds
     * @param  list<string>|null  $familyCodes  Null means policy unknown. An empty list denies all families.
     */
    public function __construct(
        public ?string $type,
        public ?LocationUse $use,
        public LocationMeasures $limits,
        public LocationMeasures $occupied,
        public ?array $clientIds = null,
        public ?array $familyCodes = null,
        public bool $anyFamily = false,
        public bool $requiresDimensions = false,
        public ?string $orientation = null,
    ) {}
}
