<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Modules\Organization\Models\Concerns\BelongsToTenant;
use Modules\Organization\Models\Tenant;

/**
 * Constitution II — Multi-Tenant Isolation.
 * Every model carrying a tenant_id column MUST use the BelongsToTenant
 * trait so the global scope and auto-fill apply. (SC-005)
 */
test('every tenant-owned model uses BelongsToTenant', function (): void {
    $modelFiles = glob(base_path('Modules/*/app/Models/*.php')) ?: [];

    expect($modelFiles)->not->toBeEmpty();

    foreach ($modelFiles as $file) {
        preg_match('/^Modules\/(\w+)\/app\/Models\/(\w+)\.php$/', str_replace(base_path().'/', '', $file), $m);

        if ($m === []) {
            continue;
        }

        $class = "Modules\\{$m[1]}\\Models\\{$m[2]}";

        if (! class_exists($class)) {
            continue;
        }

        $reflection = new ReflectionClass($class);

        if ($reflection->isAbstract() || ! $reflection->isSubclassOf(Model::class)) {
            continue;
        }

        if ($class === Tenant::class) {
            continue;
        }

        /** @var Model $instance */
        $instance = $reflection->newInstance();

        if (in_array('tenant_id', $instance->getFillable(), true)) {
            expect(in_array(BelongsToTenant::class, class_uses_recursive($class), true))
                ->toBeTrue("{$class} has tenant_id but does not use BelongsToTenant");
        }
    }
});

test('domain actions live in module Actions directories and expose execute', function (): void {
    $actionFiles = glob(base_path('Modules/*/app/Actions/*.php')) ?: [];

    foreach ($actionFiles as $file) {
        preg_match('/^Modules\/(\w+)\/app\/Actions\/(\w+)\.php$/', str_replace(base_path().'/', '', $file), $m);

        if ($m === []) {
            continue;
        }

        $class = "Modules\\{$m[1]}\\Actions\\{$m[2]}";

        expect(method_exists($class, 'execute'))
            ->toBeTrue("{$class} must expose an execute() method (Constitution IV).");
    }
});
