<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Staff\StaffLoginService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin: staff sign-in details. Give staff usernames, create or reset
 * passwords one by one or in bulk, print login slips, disable logins.
 * Passwords are only shown right after they are made (they are stored hashed).
 */
class StaffLoginController extends Controller
{
    protected const SLIPS_KEY = 'staff_login_slips';
    protected const SLIPS_TTL = 7200; // seconds the last batch stays printable

    public function __construct(protected StaffLoginService $logins)
    {
        $this->middleware('permission:View user');
        $this->middleware('permission:Update user')->only(['bulk', 'resetOne', 'setUsername', 'toggle']);
    }

    public function index(Request $request)
    {
        $q = $this->filtered($request)->with('roles');
        $perPage = in_array((int) $request->get('per_page'), [25, 50, 100, 200], true) ? (int) $request->get('per_page') : 50;
        $staff = $q->orderBy('name')->paginate($perPage)->withQueryString();

        $base = StaffLoginService::staffQuery();
        $hasMust = Schema::hasColumn('users', 'must_change_password');
        $hasLast = Schema::hasColumn('users', 'last_login_at');
        $hasDis  = Schema::hasColumn('users', 'is_disabled');
        $stats = [
            'total'       => (clone $base)->count(),
            'no_username' => (clone $base)->where(fn ($w) => $w->whereNull('username')->orWhere('username', ''))->count(),
            'temp'        => $hasMust ? (clone $base)->where('must_change_password', true)->count() : 0,
            'never'       => $hasLast ? (clone $base)->whereNull('last_login_at')->count() : 0,
            'disabled'    => $hasDis ? (clone $base)->where('is_disabled', true)->count() : 0,
        ];

        return view('staff-logins.index', [
            'pagetitle' => 'Staff Logins',
            'staff'     => $staff,
            'stats'     => $stats,
            'roles'     => Role::whereNotIn('name', StaffLoginService::NON_STAFF_ROLES)->orderBy('name')->pluck('name'),
            'hasSlips'  => (bool) $this->currentBatch(),
            'canEdit'   => $request->user()->can('Update user'),
        ]);
    }

    /** Bulk: usernames, passwords, reprint, disable / enable — for ticked staff or everyone matching the filter. */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action'          => 'required|in:usernames,passwords,reprint,disable,enable',
            'scope'           => 'required|in:selected,filtered',
            'ids'             => 'array',
            'ids.*'           => 'integer',
            'password_mode'   => 'nullable|in:random,same',
            'shared_password' => 'nullable|required_if:password_mode,same|string|min:6|max:64',
            'must_change'     => 'nullable|boolean',
            'overwrite'       => 'nullable|boolean',
            'only_missing'    => 'nullable|boolean',
        ], ['shared_password.required_if' => 'Type the password to give everyone, or choose a different password for each person.']);

        $q = $data['scope'] === 'selected'
            ? StaffLoginService::staffQuery()->whereIn('users.id', $data['ids'] ?? [])
            : $this->filtered($request);
        $users = $q->with('roles')->orderBy('name')->get();

        if ($users->isEmpty()) {
            return back()->with('error', $data['scope'] === 'selected' ? 'Tick at least one staff member first.' : 'No staff match the filter.');
        }

        @set_time_limit(600);
        $me = $request->user();
        $rows = [];
        $skipped = [];
        $done = 0;

        $shared = ($data['password_mode'] ?? 'random') === 'same' ? $data['shared_password'] : null;
        $sharedHash = $shared !== null ? Hash::make($shared) : null;
        $mustChange = $request->boolean('must_change');

        foreach ($users as $u) {
            if (in_array($data['action'], ['passwords', 'disable'], true) && $u->id === $me->id) {
                $skipped[] = $u->name . ' (your own account — use Login Details)';
                continue;
            }
            if ($data['action'] !== 'reprint' && !StaffLoginService::canManage($me, $u)) {
                $skipped[] = $u->name . ' (needs a higher role to change)';
                continue;
            }
            try {
                switch ($data['action']) {
                    case 'usernames':
                        if ($this->logins->ensureUsername($u, $request->boolean('overwrite'))) $done++;
                        break;
                    case 'passwords':
                        if ($request->boolean('only_missing') && Schema::hasColumn('users', 'credentials_sent_at') && $u->credentials_sent_at) {
                            continue 2;
                        }
                        $rows[] = $this->logins->resetPassword($u, $shared, $mustChange, $sharedHash);
                        $done++;
                        break;
                    case 'reprint':
                        $rows[] = StaffLoginService::slipRow($u);
                        $done++;
                        break;
                    case 'disable':
                    case 'enable':
                        $u->forceFill(['is_disabled' => $data['action'] === 'disable'])->save();
                        $done++;
                        break;
                }
            } catch (\Throwable $e) {
                Log::error('Staff login bulk action failed', ['user' => $u->id, 'action' => $data['action'], 'error' => $e->getMessage()]);
                $skipped[] = $u->name . ' (error: ' . $e->getMessage() . ')';
            }
        }

        $skipNote = $skipped ? ' Skipped ' . count($skipped) . ': ' . implode('; ', array_slice($skipped, 0, 8)) . (count($skipped) > 8 ? '…' : '') : '';

        if (in_array($data['action'], ['passwords', 'reprint'], true)) {
            if (!$rows) return back()->with('error', 'Nothing to print.' . $skipNote);
            $this->storeSlips($rows, $data['action'] === 'passwords');
            return redirect()->route('staff-logins.slips')->with('success',
                ($data['action'] === 'passwords' ? "New passwords made for {$done} staff." : "{$done} login slips ready.") . $skipNote);
        }

        $msg = match ($data['action']) {
            'usernames' => "{$done} usernames created.",
            'disable'   => "{$done} staff can no longer sign in.",
            'enable'    => "{$done} staff can sign in again.",
        };
        return back()->with('success', $msg . $skipNote);
    }

    /** New password for one person, then straight to their slip. */
    public function resetOne(Request $request, User $user)
    {
        abort_unless(StaffLoginService::staffQuery()->whereKey($user->id)->exists(), 404);
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'Change your own password under Login Details.');
        }
        if (!StaffLoginService::canManage($request->user(), $user)) {
            return back()->with('error', "You can't change {$user->name}'s login: they need a higher role to manage.");
        }
        $row = $this->logins->resetPassword($user->load('roles'), null, true);
        $this->storeSlips([$row], true);
        return redirect()->route('staff-logins.slips')->with('success', "New password made for {$user->name}.");
    }

    public function setUsername(Request $request, User $user)
    {
        abort_unless(StaffLoginService::staffQuery()->whereKey($user->id)->exists(), 404);
        if (!StaffLoginService::canManage($request->user(), $user)) {
            return back()->with('error', "You can't change {$user->name}'s login: they need a higher role to manage.");
        }
        $request->merge(['username' => strtolower(trim((string) $request->input('username')))]);
        $request->validate(['username' => StaffLoginService::usernameRules($user->id)], StaffLoginService::usernameMessages());
        $user->forceFill(['username' => $request->input('username')])->save();
        return back()->with('success', "{$user->name} now signs in as “{$user->username}”.");
    }

    public function toggle(Request $request, User $user)
    {
        abort_unless(StaffLoginService::staffQuery()->whereKey($user->id)->exists(), 404);
        if ($user->id === $request->user()->id) return back()->with('error', "You can't disable your own login.");
        if (!StaffLoginService::canManage($request->user(), $user)) {
            return back()->with('error', "You can't change {$user->name}'s login: they need a higher role to manage.");
        }
        $user->forceFill(['is_disabled' => !$user->is_disabled])->save();
        return back()->with('success', $user->name . ($user->is_disabled ? ' can no longer sign in.' : ' can sign in again.'));
    }

    /** Printable slips for the last batch. */
    public function slips()
    {
        $batch = $this->currentBatch();
        if (!$batch) {
            return redirect()->route('staff-logins.index')->with('error', 'There are no login slips to print. Make new passwords or choose “Reprint slips” first.');
        }
        $school = null;
        try {
            $school = \App\Models\SchoolInformation::getActiveSchool() ?? \App\Models\SchoolInformation::first();
        } catch (\Throwable $e) {}

        return view('staff-logins.slips', [
            'pagetitle' => 'Staff Login Slips',
            'batch'     => $batch,
            'school'    => $school,
            'loginUrl'  => rtrim(config('app.url'), '/') . '/login',
        ]);
    }

    public function slipsCsv(): StreamedResponse|\Illuminate\Http\RedirectResponse
    {
        $batch = $this->currentBatch();
        if (!$batch) return redirect()->route('staff-logins.index')->with('error', 'There are no login slips to download.');

        return response()->streamDownload(function () use ($batch) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Role', 'Username', 'Email', 'Password']);
            foreach ($batch['rows'] as $r) {
                fputcsv($out, [$r['name'], $r['roles'], $r['username'], $r['email'], $r['password'] ?? '(unchanged)']);
            }
            fclose($out);
        }, 'staff-logins-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv']);
    }

    public function clearSlips()
    {
        session()->forget(self::SLIPS_KEY);
        return redirect()->route('staff-logins.index')->with('success', 'Printed passwords cleared from this browser session.');
    }

    // ── helpers ─────────────────────────────────────────────────────────

    protected function filtered(Request $request)
    {
        $q = StaffLoginService::staffQuery();
        if ($s = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%")
                ->orWhere('username', 'like', "%$s%")->orWhere('phone_number', 'like', "%$s%"));
        }
        if ($role = $request->input('role')) {
            $q->whereHas('roles', fn ($r) => $r->where('name', $role));
        }
        match ($request->input('status')) {
            'no_username' => $q->where(fn ($w) => $w->whereNull('username')->orWhere('username', '')),
            'temp'        => Schema::hasColumn('users', 'must_change_password') ? $q->where('must_change_password', true) : null,
            'never'       => Schema::hasColumn('users', 'last_login_at') ? $q->whereNull('last_login_at') : null,
            'disabled'    => Schema::hasColumn('users', 'is_disabled') ? $q->where('is_disabled', true) : null,
            default       => null,
        };
        return $q;
    }

    protected function currentBatch(): ?array
    {
        $batch = session(self::SLIPS_KEY);
        if ($batch && (time() - ($batch['at'] ?? 0)) > self::SLIPS_TTL) {
            session()->forget(self::SLIPS_KEY);
            return null;
        }
        return $batch ?: null;
    }

    protected function storeSlips(array $rows, bool $withPasswords): void
    {
        session()->put(self::SLIPS_KEY, ['at' => time(), 'passwords' => $withPasswords, 'rows' => $rows]);
    }
}
