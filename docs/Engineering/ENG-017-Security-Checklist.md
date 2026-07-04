# ENG-017 · Security Checklist
> **Security — OWASP-Based Security Requirements**
> Version: 1.0 | Status: ACTIVE | OWASP Top 10

---

## 1. Authentication & Authorization

- [ ] **Sanctum tokens** used for API auth — never raw API keys in headers
- [ ] **Token expiration** configured (24h for mobile, 8h for web)
- [ ] **Token rotation** on sensitive actions (password change, etc.)
- [ ] **Rate limiting** on auth endpoints (5 attempts/minute per email)
- [ ] **Account lockout** after N failed attempts (10 attempts = 15min lock)
- [ ] **Email verification** required before full access
- [ ] **Strong password policy** enforced (min 8 chars, mixed case, number)
- [ ] **Policies** defined for every resource (never just `authorize()`)
- [ ] **Multi-tenancy isolation** — every query scoped to tenant
- [ ] **Role-based access** via spatie/laravel-permission for every action

```php
// ✅ Always use policies
$this->authorize('create', Booking::class);
$this->authorize('cancel', $booking);

// ❌ Never skip authorization
// (no authorize call = security hole)

// ✅ Tenant scope in every model
// Verified by architecture tests
```

---

## 2. Input Validation

- [ ] **Form Requests** used for all controller inputs
- [ ] **UUID validation** on all ID parameters: `'uuid', 'exists:trips,id'`
- [ ] **Strict type validation** — no implicit type coercion
- [ ] **Maximum lengths** on all string fields
- [ ] **Enum validation** on all enum fields: `'in:' . implode(',', Status::values())`
- [ ] **File upload restrictions** — allowed types, max size, virus scan
- [ ] **No mass assignment** — explicit `$fillable` only

```php
// ✅ Comprehensive validation
public function rules(): array
{
    return [
        'amount'   => ['required', 'integer', 'min:100', 'max:' . PaymentLimits::MAX],
        'currency' => ['required', 'string', 'size:3', 'in:EGP,USD,AED'],
        'trip_id'  => ['required', 'uuid', 'exists:trips,id,deleted_at,NULL'],
    ];
}
```

---

## 3. SQL Injection Prevention

- [ ] **Never raw SQL** with user input
- [ ] **Eloquent bindings** always used
- [ ] **`whereRaw()` with bound parameters** only

```php
// ✅ Safe — parameterized
Trip::where('status', $status)->where('tenant_id', $tenantId)->get();
Trip::whereRaw('departure_at > ?', [$date])->get();

// ❌ BANNED — SQL injection risk
Trip::whereRaw("status = '{$status}'")->get();
DB::select("SELECT * FROM trips WHERE id = " . $id);
```

---

## 4. XSS Prevention

- [ ] **Blade auto-escaping** — never use `{!! !!}` with user input
- [ ] **Content-Security-Policy** header configured in Nginx
- [ ] **All user content** stored raw, escaped on output
- [ ] **HTML Purifier** for any rich text fields

---

## 5. CSRF Protection

- [ ] **CSRF middleware** active on all web routes
- [ ] **API routes use Sanctum** (stateless = no CSRF needed)
- [ ] **SPA with Sanctum** uses CSRF cookie flow

---

## 6. Encryption & Secrets

- [ ] **`.env` in `.gitignore`** — never committed
- [ ] **All secrets** in environment variables only
- [ ] **Sensitive data encrypted** at rest (national IDs, bank info)
- [ ] **Passwords hashed** with bcrypt (Laravel default) — NEVER stored plain
- [ ] **Wallet amounts** — only modified through `WalletService`, never direct DB update

```php
// ✅ Encrypt sensitive columns
protected function casts(): array
{
    return [
        'national_id' => 'encrypted',
        'bank_account'=> 'encrypted',
    ];
}
```

---

## 7. API Security

- [ ] **HTTPS only** — HTTP redirects to HTTPS
- [ ] **HSTS header** configured
- [ ] **Rate limiting** on all endpoints (see ENG-004)
- [ ] **No sensitive data in URLs** — no tokens, passwords in query strings
- [ ] **Proper HTTP status codes** — 401 vs 403 vs 404 (never 200 for errors)
- [ ] **Error messages** don't reveal internal details (stack traces, DB names)
- [ ] **`X-Content-Type-Options: nosniff`** header set
- [ ] **`X-Frame-Options: SAMEORIGIN`** header set

---

## 8. File Upload Security

- [ ] **Allowed extensions** whitelist (never blacklist)
- [ ] **MIME type validation** — not just extension
- [ ] **Virus scanning** via ClamAV (production)
- [ ] **Never serve uploads** from `public/` directory directly — use S3 signed URLs
- [ ] **Max file size** enforced in both validation and Nginx config

---

## 9. Logging & Audit Trail

- [ ] **All auth events** logged: login, logout, failed attempts
- [ ] **All financial transactions** logged with before/after amounts
- [ ] **All data mutations** logged via spatie/laravel-activitylog
- [ ] **No sensitive data** in logs (passwords, tokens, credit card numbers)
- [ ] **Log retention** — minimum 90 days for financial data

```php
// ✅ Activity logging on critical models
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class Booking extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'total_amount', 'seat_id'])
            ->logOnlyDirty()
            ->setDescriptionForEvent(fn (string $e) => "Booking {$e}");
    }
}
```

---

## 10. Dependency Security

- [ ] **`composer audit`** run in CI — fail on known vulnerabilities
- [ ] **`npm audit`** run in CI for frontend dependencies
- [ ] **Dependabot** or **Renovate** enabled for automated updates
- [ ] **Regular dependency updates** — minimum monthly

```yaml
# .github/workflows/security.yml
- name: Security Audit
  run: composer audit --locked
```

---

## 11. Multi-Tenancy Security Checklist

- [ ] **Global scope** on every tenant-owned model
- [ ] **Architecture test** verifies all models have tenant scope
- [ ] **Cross-tenant URL access** returns 404, never 403 (don't reveal existence)
- [ ] **Cache keys** include tenant_id
- [ ] **File paths** isolated per tenant: `tenants/{tenant_id}/...`
- [ ] **Queue jobs** include tenant_id in payload and restore context

---

## 12. Security Review Process

Before any release, run this checklist:

```bash
# 1. Dependency audit
composer audit

# 2. Static analysis
./vendor/bin/phpstan analyse --level=8

# 3. Check for exposed .env
curl https://your-domain.com/.env  # Should return 403/404

# 4. Check security headers
curl -I https://your-domain.com/api/v1/trips

# 5. Run tests
php artisan test

# 6. Check no dd() or var_dump() in code
grep -r "dd(\|var_dump(\|print_r(" --include="*.php" app/ Modules/
```
