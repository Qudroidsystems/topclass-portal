<?php

namespace App\Services\Staff;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Staff sign-in details: usernames, temporary passwords and the printable
 * login slips. Staff are users that are not students and hold a role other
 * than Student / Parent (or have a staff record).
 */
class StaffLoginService
{
    /** Roles that are not staff. */
    public const NON_STAFF_ROLES = ['Student', 'Parent'];

    /** Roles allowed to manage any account, including other user managers. */
    public const TOP_ROLES = ['Super Admin', 'super-admin'];

    /** Words dropped from names when building a username. */
    protected const TITLES = ['mr', 'mrs', 'miss', 'ms', 'dr', 'prof', 'rev', 'revd', 'pastor', 'engr', 'barr', 'chief', 'alhaji', 'alhaja', 'mallam', 'sir', 'madam', 'hon'];

    public static function staffQuery(): Builder
    {
        return User::query()
            ->whereNull('users.student_id')
            ->whereDoesntHave('roles', fn ($r) => $r->where('name', 'Student'))
            ->where(function ($q) {
                $q->whereHas('roles', fn ($r) => $r->whereNotIn('name', self::NON_STAFF_ROLES))
                  ->orWhereHas('staff');
            });
    }

    /** Readable temporary password: 8 characters, letters and digits, no look-alikes (0/O, 1/l). */
    public static function tempPassword(int $length = 8): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ';
        $digits  = '23456789';
        $all     = $letters . $digits;
        $chars   = [$letters[random_int(0, strlen($letters) - 1)], $digits[random_int(0, strlen($digits) - 1)]];
        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        shuffle($chars);
        return implode('', $chars);
    }

    /** Username rule shared by the admin page and the staff "login details" page. */
    public static function usernameRules(?int $ignoreUserId = null): array
    {
        return [
            'required', 'string', 'min:3', 'max:30',
            'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/',
            'regex:/[A-Za-z]/', // not digits only, so it can't be mistaken for a phone number
            \Illuminate\Validation\Rule::unique('users', 'username')->ignore($ignoreUserId),
        ];
    }

    public static function usernameMessages(): array
    {
        return [
            'username.regex'  => 'Usernames may use letters, numbers, dots, dashes and underscores, must start with a letter or number and contain at least one letter.',
            'username.unique' => 'That username is already taken.',
        ];
    }

    /** firstname.lastname from the user's name, made unique. */
    public static function makeUsername(User $user): string
    {
        $words = collect(preg_split('/[\s,]+/', Str::ascii((string) $user->name)))
            ->map(fn ($w) => strtolower(preg_replace('/[^A-Za-z0-9]/', '', $w)))
            ->filter(fn ($w) => $w !== '' && !in_array($w, self::TITLES, true))
            ->values();

        $base = match (true) {
            $words->count() >= 2 => $words->first() . '.' . $words->last(),
            $words->count() === 1 => $words->first(),
            default => 'staff' . $user->id,
        };
        $base = substr($base, 0, 24);
        if (!preg_match('/[a-z]/', $base)) $base = 'staff' . $base;

        $username = $base;
        $n = 1;
        while (User::where('username', $username)->where('id', '!=', $user->id)->exists()) {
            $n++;
            $username = $base . $n;
        }
        return $username;
    }

    /** Can $actor change $target's sign-in details? */
    public static function canManage(User $actor, User $target): bool
    {
        if ($actor->hasRole(self::TOP_ROLES)) return true;
        if ($target->hasRole(self::TOP_ROLES)) return false;
        // Other user managers only by someone holding all their roles.
        if ($target->can('Update user') || $target->can('Create user')) {
            return $target->roles->pluck('name')->diff($actor->roles->pluck('name'))->isEmpty();
        }
        return true;
    }

    /**
     * New password for one staff member. Also gives them a username if they have none.
     * @param string|null $password  shared password, or null for a random one
     * @param string|null $hash      pre-computed hash of a shared password
     */
    public function resetPassword(User $user, ?string $password, bool $mustChange, ?string $hash = null): array
    {
        $plain = $password ?? self::tempPassword();
        $upd = ['password' => $hash ?? Hash::make($plain, ['rounds' => 10])];
        if (empty($user->username)) $upd['username'] = self::makeUsername($user);
        if (Schema::hasColumn('users', 'must_change_password')) $upd['must_change_password'] = $mustChange;
        if (Schema::hasColumn('users', 'credentials_sent_at')) $upd['credentials_sent_at'] = now();
        $user->forceFill($upd)->save();

        $this->log($user->id, 'reset');

        return self::slipRow($user, $plain);
    }

    /** Give a username to someone who has none (or a fresh one when $overwrite). Returns the new username or null. */
    public function ensureUsername(User $user, bool $overwrite = false): ?string
    {
        if (!empty($user->username) && !$overwrite) return null;
        $u = self::makeUsername($user);
        $user->forceFill(['username' => $u])->save();
        return $u;
    }

    public static function slipRow(User $user, ?string $password = null): array
    {
        return [
            'id'       => $user->id,
            'name'     => $user->name,
            'username' => $user->username,
            'email'    => $user->email,
            'roles'    => $user->roles->pluck('name')->reject(fn ($r) => in_array($r, self::NON_STAFF_ROLES, true))->implode(', '),
            'password' => $password,
        ];
    }

    protected function log(int $userId, string $action): void
    {
        try {
            if (Schema::hasTable('password_reset_logs')) {
                DB::table('password_reset_logs')->insert([
                    'user_id' => $userId, 'action' => $action, 'password_hash' => null,
                    'reset_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('password_reset_logs insert failed: ' . $e->getMessage());
        }
    }
}
