# Horizon access in production

Horizon shows queue throughput, failed jobs and **job payloads** — booking
references, wallet amounts, phone numbers — for every tenant at once. It is a
platform-level view even when the job belongs to one company.

## What was wrong

The gate was:

```php
Gate::define('viewHorizon', fn ($user = null) => in_array(optional($user)->email, [
    //
]));
```

`in_array($email, [])` is always false. Outside `local` that denied **everyone**,
including the platform administrators it was written for. A queue dashboard
nobody can open is indistinguishable from not having one, and the failure it
exists to surface — a worker draining nothing, leaving seat holds unreleased and
seats unsellable — would have stayed invisible.

## What it is now

Two ways in, in order:

1. **`users.is_platform_admin`.** Already the application's answer to "who
   operates the platform" — it is what `/admin` checks. Keeping a second,
   hand-maintained list of administrators would drift from it the first time
   somebody joined or left.

2. **`HORIZON_ALLOWED_EMAILS`** — a comma-separated break-glass list for an
   on-call engineer who needs to read the queue without being granted a
   platform-admin account. Matched case-insensitively, whitespace trimmed.

```bash
HORIZON_ALLOWED_EMAILS=oncall@transitx.eg,sre@transitx.eg
```

Empty is the default and is safe: it means **platform admins only**, not
everyone.

Tenant staff and drivers are never admitted by either route, however senior
they are inside their own company.

## Verified

`tests/Feature/HorizonAccessTest.php` pins both directions — closing the
"nobody gets in" hole must not open a "tenant staff read every tenant's job
payloads" one:

| Who | Result |
|---|---|
| Platform admin | allowed |
| Address on the break-glass list | allowed |
| Same address, different case or padded | allowed |
| Anonymous | denied |
| Ordinary passenger | denied |
| Signed-in user not on the list | denied |
| **Company Admin** (tenant) | denied |
| **Driver** | denied |
| Empty list → non-admin | denied |
| `HORIZON_ALLOWED_EMAILS=","` → user with no email | denied |

That last one matters: comma-only input parses to empty strings, and under a
loose comparison those would match an empty email. The gate filters blanks and
compares strictly.

## Checking it before launch

```bash
php artisan tinker --execute="
  \$u = App\Models\User::where('email','you@example.com')->first();
  var_dump(Illuminate\Support\Facades\Gate::forUser(\$u)->allows('viewHorizon'));
"
```

If this prints `false` for everyone you intend to admit, `/horizon` is
unreachable in production — which is exactly the state that shipped before.

## Related

Horizon is **redis-only**. If `QUEUE_CONNECTION=database`, jobs land in the
`jobs` table and Horizon silently drains nothing while looking healthy. The
production entrypoint refuses to start the worker role as Horizon unless the
connection is redis, and `tests/Feature/QueueWorkerAlignmentTest.php` pins it.
