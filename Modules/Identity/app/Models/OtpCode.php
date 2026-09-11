<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $phone
 * @property string|null $email
 * @property string $code
 * @property string $purpose
 * @property \Illuminate\Support\Carbon $expires_at
 * @property \Illuminate\Support\Carbon|null $verified_at
 * @property \Illuminate\Support\Carbon $created_at
 */
class OtpCode extends Model
{
    public const PURPOSE_LOGIN = 'login';

    public const PURPOSE_REGISTER = 'register';

    public const PURPOSE_PASSWORD_RESET = 'password_reset';

    public const PURPOSE_PHONE_CHANGE = 'phone_change';

    protected $table = 'otp_codes';

    public $timestamps = false;

    protected $fillable = [
        'phone',
        'email',
        'code',
        'purpose',
        'expires_at',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Scope: only unverified codes that haven't expired.
     *
     * @param  Builder<OtpCode>  $query
     */
    public function scopeValid(Builder $query, string $phone, string $code, string $purpose): void
    {
        $query->where('phone', $phone)
            ->where('code', $code)
            ->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->where('expires_at', '>', now());
    }

    /**
     * Check if this code is still valid (not expired and not used).
     */
    public function isValid(): bool
    {
        return $this->verified_at === null && $this->expires_at->isFuture();
    }

    /**
     * Generate a random N-digit OTP code.
     */
    public static function generate(int $length = 6): string
    {
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= random_int(0, 9);
        }

        return $code;
    }

    /**
     * In dev mode, always return a fixed code so testing is easy.
     */
    public static function generateDevCode(): string
    {
        return '123456';
    }
}
