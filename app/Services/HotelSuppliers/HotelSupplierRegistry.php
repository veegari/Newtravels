<?php

namespace App\Services\HotelSuppliers;

use App\Contracts\HotelSupplier;
use InvalidArgumentException;
use LogicException;

class HotelSupplierRegistry
{
    /** @var array<string, HotelSupplier> */
    private array $resolved = [];

    public function get(string $supplier): HotelSupplier
    {
        $key = strtolower(trim($supplier));
        $definition = config("hotel_suppliers.providers.{$key}");

        if (! is_array($definition) || empty($definition['enabled'])) {
            throw new LogicException("The hotel supplier [{$key}] is not configured or enabled.");
        }

        $class = $definition['adapter'] ?? null;
        if (! is_string($class) || ! class_exists($class)) {
            throw new LogicException("The hotel supplier [{$key}] has no valid adapter configured.");
        }

        if (! isset($this->resolved[$key])) {
            $adapter = app($class);
            if (! $adapter instanceof HotelSupplier) {
                throw new InvalidArgumentException("The hotel supplier adapter [{$class}] must implement HotelSupplier.");
            }

            $this->resolved[$key] = $adapter;
        }

        return $this->resolved[$key];
    }

    /** @return array<string, array{enabled: bool, configured: bool}> */
    public function availability(): array
    {
        $providers = config('hotel_suppliers.providers', []);

        $availability = [];
        foreach ($providers as $name => $definition) {
            $class = is_array($definition) ? ($definition['adapter'] ?? null) : null;
            $availability[$name] = [
                'enabled' => (bool) (is_array($definition) ? ($definition['enabled'] ?? false) : false),
                'configured' => is_string($class) && class_exists($class),
            ];
        }

        return $availability;
    }
}