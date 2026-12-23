<?php

namespace App\Services\FlightSuppliers;

use App\Contracts\FlightSupplier;
use InvalidArgumentException;
use LogicException;
use Illuminate\Support\Facades\DB;

class FlightSupplierRegistry
{
    /** @var array<string, FlightSupplier> */
    private array $resolved = [];

    public function get(string $supplier): FlightSupplier
    {
        $key = strtolower(trim($supplier));
        $definition = config("flight_suppliers.providers.{$key}");

        $integrationEnabled = DB::table('supplier_integrations')->where('provider', $key)->value('enabled');
        $enabled = $integrationEnabled === null ? (bool) ($definition['enabled'] ?? false) : (bool) $integrationEnabled;

        if (! is_array($definition) || ! $enabled) {
            throw new LogicException("The flight supplier [{$key}] is not configured or enabled.");
        }

        $class = $definition['adapter'] ?? null;
        if (! is_string($class) || ! class_exists($class)) {
            throw new LogicException("The flight supplier [{$key}] has no valid adapter configured.");
        }

        if (! isset($this->resolved[$key])) {
            $adapter = app($class);
            if (! $adapter instanceof FlightSupplier) {
                throw new InvalidArgumentException("The flight supplier adapter [{$class}] must implement FlightSupplier.");
            }

            $this->resolved[$key] = $adapter;
        }

        return $this->resolved[$key];
    }

    /** @return array<string, array{enabled: bool, configured: bool}> */
    public function availability(): array
    {
        $providers = config('flight_suppliers.providers', []);
        $saved = DB::table('supplier_integrations')->pluck('enabled', 'provider');

        $availability = [];
        foreach ($providers as $name => $definition) {
            $class = is_array($definition) ? ($definition['adapter'] ?? null) : null;
            $availability[$name] = [
                'enabled' => (bool) ($saved->has($name) ? $saved->get($name) : (is_array($definition) ? ($definition['enabled'] ?? false) : false)),
                'configured' => is_string($class) && class_exists($class),
            ];
        }

        return $availability;
    }
}