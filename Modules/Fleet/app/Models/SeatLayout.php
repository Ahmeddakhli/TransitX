<?php

declare(strict_types=1);

namespace Modules\Fleet\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * Reusable visual seat map built with the layout designer (FR-053, FR-054).
 *
 * Each grid cell carries {deck, row, col, element, label} where element
 * is one of: seat, driver, door, wc, aisle, empty.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property int $decks
 * @property array<int, array{deck: int, row: int, col: int, element: string, label?: string}> $grid
 * @property bool $is_active
 */
class SeatLayout extends BaseModel
{
    use BelongsToTenant;

    public const ELEMENT_SEAT = 'seat';
    public const ELEMENT_DRIVER = 'driver';
    public const ELEMENT_DOOR = 'door';
    public const ELEMENT_WC = 'wc';
    public const ELEMENT_AISLE = 'aisle';
    public const ELEMENT_EMPTY = 'empty';

    /** @var list<string> */
    public const ELEMENTS = [
        self::ELEMENT_SEAT,
        self::ELEMENT_DRIVER,
        self::ELEMENT_DOOR,
        self::ELEMENT_WC,
        self::ELEMENT_AISLE,
        self::ELEMENT_EMPTY,
    ];

    protected $fillable = [
        'tenant_id',
        'name',
        'decks',
        'grid',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'decks' => 'integer',
            'grid' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Vehicle, $this>
     */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'seat_layout_id');
    }

    /**
     * Return only seat cells from the grid.
     *
     * @return list<array{deck: int, row: int, col: int, element: string, label?: string}>
     */
    public function getSeatCells(): array
    {
        return array_values(array_filter(
            $this->grid,
            static fn (array $cell): bool => $cell['element'] === self::ELEMENT_SEAT,
        ));
    }
}
