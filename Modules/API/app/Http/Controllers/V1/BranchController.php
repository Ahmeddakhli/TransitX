<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Organization\Models\Branch;

class BranchController extends Controller
{
    use ApiResponds;

    public function index(): JsonResponse
    {
        $branches = Branch::query()
            ->with('company:id,name')
            ->orderBy('name')
            ->get();

        return $this->respondSuccess(['branches' => $branches]);
    }

    public function show(string $id): JsonResponse
    {
        // Cross-tenant IDs never match the tenant-scoped query → 404.
        $branch = Branch::query()->with('company:id,name')->findOrFail($id);

        return $this->respondSuccess(['branch' => $branch]);
    }
}
