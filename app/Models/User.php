<?php

declare(strict_types=1);

namespace App\Models;

use App\Domains\Identity\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'email', 'role', 'password', 'timezone', 'locale', 'preferences'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Atomically mutate users.preferences inside a row-locked transaction to prevent lost updates.
     *
     * @param  callable(array<string, mixed>): array<string, mixed>  $mutator
     * @return array<string, mixed>
     */
    public function updatePreferencesAtomically(callable $mutator): array
    {
        return DB::transaction(function () use ($mutator): array {
            /** @var self $locked */
            $locked = self::query()
                ->whereKey($this->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $current = is_array($locked->preferences) ? $locked->preferences : [];
            $next = $mutator($current);

            $locked->forceFill(['preferences' => $next])->save();
            $this->forceFill(['preferences' => $next]);

            return $next;
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'preferences' => 'array',
            'last_login_at' => 'datetime',
        ];
    }
}
