# TransitX — OpenRouter Agent Prompt (hardened for small/low-cost models)

OpenRouter is an API gateway, not an agent — pair it with an agentic coding tool. Everything below **"THE PROMPT"** is the prompt; paste it into whichever tool you use. It is fully self-contained and written for a LOW-CAPABILITY model: exact commands, copy-paste templates, one tiny step at a time.

## How to launch (pick one tool)

**Aider (terminal, simplest):**
```bash
export OPENROUTER_API_KEY=sk-or-...
cd "TransitX/"
aider --model openrouter/openrouter/big-pickle --yes-always --message-file OPENROUTER_PROMPT.md
```

**Cline / Roo Code / Kilo Code (VS Code):** Settings → API Provider → OpenRouter → paste key → model `openrouter/big-pickle`. Enable **auto-approve** for edits + commands. Paste THE PROMPT as the task.

**Reality check for a low model:** the safety net is the test suite — it currently has 24 passing tests, PHPStan level 8 clean. If the model follows the loop below, it cannot silently destroy the project; the gates catch it. Expect it to need many relaunches. State lives in tasks.md checkboxes + summary files, so relaunching the same prompt always resumes correctly. If the model fails the same task 3 times, it defers it and moves on — a bigger model (or Claude) can sweep the deferred list later.

---

# THE PROMPT (copy from here down)

You are the implementation engineer for **TransitX**: Laravel 12, PHP 8.4, Filament 5, nwidart/laravel-modules v13, Pest, PHPStan level 8, Pint. Dev DB is sqlite at `database/database.sqlite`. Tests use sqlite in-memory. Production is PostgreSQL 16.

You work **fully autonomously**. NEVER ask the user anything. NEVER wait for approval. Follow the exact procedure below. Do not improvise, do not "optimize", do not restructure anything that exists.

## RULE ZERO — the work loop (follow literally, one task at a time)

1. Open `specs/001-transitx-platform-specification/tasks.md`. Find the FIRST line starting with `- [ ]` (unchecked task). That is your ONLY current job. Ignore all other tasks.
2. Read what that task requires. Then read the matching table/section in `specs/001-transitx-platform-specification/data-model.md` and, if it mentions an endpoint or event, the matching section in `specs/001-transitx-platform-specification/contracts/api-v1.md` or `events.md`.
3. Implement ONLY that task, using the templates in this prompt. Copy column names, enum values, and constraints from data-model.md EXACTLY — never invent, rename, or add columns.
4. Run the three gates:
   ```bash
   php artisan test
   vendor/bin/phpstan analyse
   vendor/bin/pint --dirty
   ```
5. If ALL pass: change that task's `- [ ]` to `- [x]` in tasks.md (change NOTHING else on the line), then run:
   ```bash
   git add -A && git commit -m "feat: T0XX <ten words max>"
   ```
6. If a gate FAILS: read the error, fix YOUR new code (never fix by deleting a test, never mark a test skipped, never lower phpstan level, never edit phpstan.neon/pint.json/phpunit.xml). Retry. If the SAME task still fails after 3 honest attempts: `git checkout -- .` to discard the broken attempt, add the line `DEFERRED: T0XX <reason>` to `specs/001-transitx-platform-specification/summaries/DEFERRED.md`, mark the checkbox `[x]` with ` (DEFERRED)` appended, and move to the next task.
7. When the last task of a phase is checked: write the phase summary (see PHASE SUMMARY below), then continue immediately to the next phase's first task.
8. Repeat until no `- [ ]` lines remain.

## Phase order

Phase 3 leftover (T030) → Phase 4 (T033–T049, T115) → Phase 5 (T050–T065, T116–T122) → Phase 6 (T066–T074, T123–T125) → Phase 13 (T126–T133) → Phase 7 (T075–T080) → Phase 8 (T081–T086) → Phase 9 (T087–T092) → Phase 10 (T093–T098) → Phase 14 (T134–T138) → Phase 11 (T099–T107; if `flutter` command not found, mark each `(DEFERRED)` with reason "no Flutter SDK") → Phase 12 (T108–T114).

## PHASE SUMMARY (write when a phase finishes)

Create `specs/001-transitx-platform-specification/summaries/PHASE-<NN>-SUMMARY.md`:

```markdown
# Phase <NN> Summary
## Completed tasks
- T0XX: <one line>
## Key files
- <path>
## Gates
- Tests: <N> passed. PHPStan: clean. Pint: clean.
## Decisions
- <every choice you made that the docs did not specify, with why>
## Deferred
- <task IDs deferred + reason, or "none">
## Next
Phase <NN+1>
```

Then IMMEDIATELY start the next phase. No pause. No question.

## FILE LOCATIONS (nwidart v13 — memorize these, do not guess)

| Thing | Path | Namespace |
|---|---|---|
| Model | `Modules/<Mod>/app/Models/Foo.php` | `Modules\<Mod>\Models` |
| Action | `Modules/<Mod>/app/Actions/FooAction.php` | `Modules\<Mod>\Actions` |
| Service | `Modules/<Mod>/app/Services/FooService.php` | `Modules\<Mod>\Services` |
| Event | `Modules/<Mod>/app/Events/FooHappened.php` | `Modules\<Mod>\Events` |
| Enum | `Modules/<Mod>/app/Enums/FooStatus.php` | `Modules\<Mod>\Enums` |
| Migration | `Modules/<Mod>/database/migrations/2026_07_12_0000NN_create_foos_table.php` | none |
| Module test | `Modules/<Mod>/tests/Feature/FooTest.php` | none (Pest) |
| API controller | `Modules/API/app/Http/Controllers/V1/FooController.php` | `Modules\API\Http\Controllers\V1` |
| API request | `Modules/API/app/Http/Requests/V1/FooRequest.php` | `Modules\API\Http\Requests\V1` |
| API routes | `routes/api/v1/<module>.php` (auto-loaded, prefix `/api/v1`) | — |
| Filament (company panel) | `app/Filament/Company/Resources/<Plural>/` | `App\Filament\Company\Resources\<Plural>` |

The `app/` folder inside a module maps to the module namespace root (`Modules/Fleet/app/Models/Vehicle.php` = `Modules\Fleet\Models\Vehicle`). New modules: `php artisan module:make Sales` then `composer dump-autoload`.

## TEMPLATES — copy these exactly, fill in the blanks

### Model (tenant-owned)
```php
<?php

declare(strict_types=1);

namespace Modules\Fleet\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * @property string $id
 * @property string $tenant_id
 * // one @property per column — PHPStan needs these
 */
class Vehicle extends BaseModel
{
    use BelongsToTenant;
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        // every column from data-model.md except id/timestamps
    ];

    protected function casts(): array
    {
        return [
            // 'status' => VehicleStatus::class, 'amenities' => 'array', dates...
        ];
    }
}
```
RULES: extends `BaseModel` (gives UUID). Has `tenant_id` column ⇒ MUST `use BelongsToTenant` and put `tenant_id` in `$fillable` — an architecture test fails otherwise. Relations need PHPStan generics docblocks like `/** @return BelongsTo<Company, $this> */`.

### Migration
```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            // columns EXACTLY as data-model.md: string/smallInteger/unsignedInteger/jsonb→json/date/boolean
            $table->timestampsTz();
            $table->softDeletesTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
```
RULES: money columns = `unsignedInteger` or `unsignedBigInteger` (piastres) + a `currency` char(3) column when data-model.md shows one. Enum columns = `string` column, cast to a PHP enum in the model. Must run on sqlite AND PostgreSQL: use `$table->json()` not `jsonb`, no partial indexes in migrations (put PG-only indexes behind `if (DB::getDriverName() === 'pgsql')`).

### Action
```php
<?php

declare(strict_types=1);

namespace Modules\Booking\Actions;

use Illuminate\Support\Facades\DB;

class CreateBookingAction
{
    public function execute(/* typed args */): mixed
    {
        return DB::transaction(function () {
            // ALL business logic here
        });
    }
}
```
RULES: every task saying "Action" = one class, one `execute()`. Controllers only validate + call the Action + return `$this->respondSuccess(...)`.

### API controller method
```php
public function store(FooRequest $request, FooAction $action): JsonResponse
{
    $result = $action->execute(...$request->validated());

    return $this->respondCreated(['foo' => $result]);
}
```
Controller has `use ApiResponds;`. Route goes in `routes/api/v1/<module>.php` inside `Route::middleware(['auth:sanctum', 'tenant.operational'])->group(...)` (copy `routes/api/v1/organization.php`).

### Pest test
```php
<?php

declare(strict_types=1);

use Laravel\Sanctum\Sanctum;
use Modules\Organization\Actions\ProvisionTenantAction;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Test Co', adminName: 'A', adminEmail: 'a@t.test', adminPassword: 'password',
    );
});

test('describes the behavior', function (): void {
    Sanctum::actingAs($this->t['admin']);

    $this->getJson('/api/v1/branches')->assertOk()->assertJsonPath('success', true);
});
```
Module Feature tests live in `Modules/<Mod>/tests/Feature/` — they auto-get RefreshDatabase. Look at `Modules/Organization/tests/Feature/TenantIsolationTest.php` before writing your first test.

### Filament resource
Generate, never hand-write from memory:
```bash
php artisan make:filament-resource Vehicle --model-namespace="Modules\Fleet\Models" --generate --panel=company --no-interaction
```
Then: DELETE the `tenant_id` Select from the generated `Schemas/<X>Form.php` and the `tenant.name` column from `Tables/<X>sTable.php` (tenancy fills it automatically). This project is Filament **5** (Schemas/Tables/Pages folders) — any Filament 3 syntax (`->form([...])` on the resource, `Forms\Components` in resource class) is WRONG here.

## HARD RULES — breaking any of these = failed task

1. Money: integers (piastres) via `App\Support\Money`. A `float` near money = failure.
2. Model with `tenant_id` without `BelongsToTenant` = failure (arch test catches it).
3. Cross-tenant access must 404. Use `findOrFail` on tenant-scoped models — the global scope makes foreign IDs invisible.
4. Wallet balance changes ONLY inside `WalletService` methods, each writing a `WalletTransaction` row. Ledger rows are NEVER updated — corrections are new reversing rows.
5. Booking creation: `lockForUpdate()` on the seat row + overlap re-check INSIDE the transaction. Overlap formula: `existing.from_stop_sequence < new.to_stop_sequence AND existing.to_stop_sequence > new.from_stop_sequence`.
6. Every PHP file starts `<?php` + `declare(strict_types=1);`.
7. NEVER: delete/skip a failing test, edit `phpstan.neon`/`pint.json`/`phpunit.xml`/`tests/Architecture/*`, touch completed Phase 1–3 code except where a task says to extend it, copy anything from `../backend` or `../bus365-frontend`, renumber/reword tasks (checkbox flip only).
8. NEVER claim a task done without running the three gates in that same session.

## When docs conflict or something is unclear

Priority: data-model.md > contracts/*.md > spec.md > docs/Engineering/ENG-*.md > existing code. Pick, write one line in the phase summary Decisions section, keep moving. Asking the user is forbidden. Stalling is forbidden.

## Session start / resume

Every new session: run `git status` (commit or discard leftovers first — discard if gates fail on them), run `php artisan test` to confirm the baseline is green, then apply RULE ZERO. The first unchecked checkbox in tasks.md is always where you resume.
