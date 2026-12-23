<?php

namespace App\Services\ModuleSuppliers;

use App\Contracts\ModuleBookingSupplier;
use InvalidArgumentException;
use LogicException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ModuleSupplierRegistry
{
    /** @var array<string, ModuleBookingSupplier> */
    private array $resolved = [];

    public function get(string $module, string $supplier): ModuleBookingSupplier
    {
        if (! in_array($module, ['flights', 'tours', 'cars'], true)) {
            throw new InvalidArgumentException('Unsupported supplier booking module.');
        }

        $key = strtolower(trim($supplier));
        $configFile = $this->configFile($module);
        $definition = config($configFile.'.providers.'.$key);
        $savedEnabled = $module === 'flights' && Schema::hasTable('supplier_integrations')
            ? DB::table('supplier_integrations')->where('provider', $key)->value('enabled')
            : null;
        $enabled = $savedEnabled === null
            ? (bool) (is_array($definition) ? ($definition['enabled'] ?? false) : false)
            : (bool) $savedEnabled;

        if (! is_array($definition) || ! $enabled) {
            throw new LogicException("The {$module} supplier [{$key}] is not configured or enabled.");
        }

        $class = $definition['adapter'] ?? null;
        if (! is_string($class) || ! class_exists($class)) {
            throw new LogicException("The {$module} supplier [{$key}] has no valid adapter configured.");
        }

        $cacheKey = $module.':'.$key;
        if (! isset($this->resolved[$cacheKey])) {
            $adapter = app($class);
            if (! $adapter instanceof ModuleBookingSupplier) {
                throw new InvalidArgumentException("The {$module} supplier adapter [{$class}] must implement ModuleBookingSupplier.");
            }
            $this->resolved[$cacheKey] = $adapter;
        }

        return $this->resolved[$cacheKey];
    }

    private function configFile(string $module): string
    {
        return match ($module) {
            'flights' => 'flight_suppliers',
            'tours' => 'tour_suppliers',
            'cars' => 'car_suppliers',
        };
    }
}
