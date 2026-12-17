{{-- resources/views/staff-logins/index.blade.php --}}
@extends('layouts.master')

@section('content')
<div class="main-content">
<div class="page-content">
<div class="container-fluid">
    <x-cb.hero title="Staff Logins" icon="ri-shield-user-line"
               subtitle="Give staff usernames and passwords, print login slips, and reset passwords one by one or in bulk. Staff sign in with their username or email.">
        @if($hasSlips)
            <x-slot:actions>
                <a href="{{ route('staff-logins.slips') }}" class="cb-hero-btn"><i class="ri-printer-line"></i>Last login slips</a>
            </x-slot:actions>
        @endif
    </x-cb.hero>

    @if(session('success'))<div class="cb-banner info"><i class="ri-checkbox-circle-line"></i><div>{{ session('success') }}</div></div>@endif
    @if(session('error'))<div class="cb-banner warning"><i class="ri-error-warning-line"></i><div>{{ session('error') }}</div></div>@endif
    @if($errors->any())<div class="cb-banner warning"><i class="ri-error-warning-line"></i><div>{{ $errors->first() }}</div></div>@endif

    <div class="row g-3 mb-3">
        <div class="col-md col-6"><x-cb.stat label="Staff accounts" :value="number_format($stats['total'])" icon="ri-team-line" accent="teal" /></div>
        <div class="col-md col-6"><x-cb.stat label="No username yet" :value="number_format($stats['no_username'])" icon="ri-user-unfollow-line" accent="amber" /></div>
        <div class="col-md col-6"><x-cb.stat label="Temporary password" :value="number_format($stats['temp'])" icon="ri-key-2-line" accent="violet" /></div>
        <div class="col-md col-6"><x-cb.stat label="Never signed in" :value="number_format($stats['never'])" icon="ri-login-circle-line" accent="green" /></div>
        <div class="col-md col-6"><x-cb.stat label="Disabled" :value="number_format($stats['disabled'])" icon="ri-forbid-line" accent="rose" /></div>
    </div>

    <x-cb.card title="Staff" icon="ri-list-check-2" :count="$staff->total()" :flush="true">
        <form class="cb-toolbar gap-2 flex-wrap" method="GET" id="filterForm">
            <input type="search" name="search" class="cb-search" value="{{ request('search') }}" placeholder="Name, username, email or phone">
            <select name="role" class="cb-select" onchange="this.form.submit()" aria-label="Role">
                <option value="">All roles</option>
                @foreach($roles as $r)<option value="{{ $r }}" @selected(request('role') === $r)>{{ $r }}</option>@endforeach
            </select>
            <select name="status" class="cb-select" onchange="this.form.submit()" aria-label="Status">
                <option value="">Any status</option>
                <option value="no_username" @selected(request('status') === 'no_username')>No username</option>
                <option value="temp" @selected(request('status') === 'temp')>Temporary password</option>
                <option value="never" @selected(request('status') === 'never')>Never signed in</option>
                <option value="disabled" @selected(request('status') === 'disabled')>Disabled</option>
            </select>
            <select name="per_page" class="cb-select" onchange="this.form.submit()" aria-label="Rows per page">
                @foreach([25, 50, 100, 200] as $n)<option value="{{ $n }}" @selected((int) request('per_page', 50) === $n)>{{ $n }} per page</option>@endforeach
            </select>
            <button class="action-btn btn-open"><i class="ri-search-line"></i>Search</button>
        </form>

        @if($canEdit)
        {{-- Bulk actions --}}
        <form method="POST" action="{{ route('staff-logins.bulk') }}" id="bulkForm" class="border-bottom px-3 py-3 bg-light-subtle">
            @csrf
            <input type="hidden" name="search" value="{{ request('search') }}">
            <input type="hidden" name="role" value="{{ request('role') }}">
            <input type="hidden" name="status" value="{{ request('status') }}">
            <div class="row g-2 align-items-end">
                <div class="col-md-3 col-sm-6">
                    <label class="form-label small mb-1" for="bulkAction">Bulk action</label>
                    <select name="action" id="bulkAction" class="form-select form-select-sm">
                        <option value="passwords">Make new passwords &amp; print slips</option>
                        <option value="usernames">Create missing usernames</option>
                        <option value="reprint">Reprint slips (no password)</option>
                        <option value="disable">Disable login</option>
                        <option value="enable">Enable login</option>
                    </select>
                </div>
                <div class="col-md-3 col-sm-6">
                    <label class="form-label small mb-1" for="bulkScope">Apply to</label>
                    <select name="scope" id="bulkScope" class="form-select form-select-sm">
                        <option value="selected">Ticked staff (0)</option>
                        <option value="filtered">All {{ number_format($staff->total()) }} staff matching the filter</option>
                    </select>
                </div>
                <div class="col-md-6 bulk-opt" data-for="passwords">
                    <div class="d-flex flex-wrap gap-3 align-items-center">
                        <label class="form-check mb-0"><input class="form-check-input" type="radio" name="password_mode" value="random" checked> <span class="form-check-label small">Different password for each person</span></label>
                        <label class="form-check mb-0"><input class="form-check-input" type="radio" name="password_mode" value="same"> <span class="form-check-label small">Same password for all:</span></label>
                        <input type="text" name="shared_password" class="form-control form-control-sm" style="max-width:150px" placeholder="e.g. Welcome2026" autocomplete="off" aria-label="Shared password" disabled>
                    </div>
                    <div class="d-flex flex-wrap gap-3 mt-1">
                        <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="must_change" value="1" checked> <span class="form-check-label small">Must choose their own password at first sign-in</span></label>
                        <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="only_missing" value="1"> <span class="form-check-label small">Skip staff who already got a password from this page</span></label>
                    </div>
                </div>
                <div class="col-md-6 bulk-opt" data-for="usernames" hidden>
                    <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="overwrite" value="1"> <span class="form-check-label small">Also replace existing usernames (firstname.lastname)</span></label>
                </div>
                <div class="col-12">
                    <button class="action-btn btn-primary-cb" id="bulkGo"><i class="ri-flashlight-line"></i>Run</button>
                    <span class="small text-muted ms-2">Passwords are shown only once, on the slips page. Print them or download the list before leaving it.</span>
                </div>
            </div>
        </form>
        @endif

        @if($staff->isEmpty())
            <div class="empty-state"><i class="ri-team-line"></i><h6>No staff found</h6><p>Try a different search or filter.</p></div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr>
                        @if($canEdit)<th style="width:32px"><input type="checkbox" class="form-check-input" id="checkAll" aria-label="Tick all on this page"></th>@endif
                        <th>Staff</th><th>Username</th><th>Sign-in</th>@if($canEdit)<th class="text-end">Actions</th>@endif
                    </tr></thead>
                    <tbody>
                    @foreach($staff as $s)
                        <tr class="{{ $s->is_disabled ? 'opacity-50' : '' }}">
                            @if($canEdit)<td><input type="checkbox" class="form-check-input row-check" name="ids[]" value="{{ $s->id }}" form="bulkForm" aria-label="Tick {{ $s->name }}"></td>@endif
                            <td><strong>{{ $s->name }}</strong>
                                <div class="small text-muted">{{ $s->email }}@if($s->phone_number) · {{ $s->phone_number }}@endif</div>
                                <div class="small">{{ $s->roles->pluck('name')->reject(fn ($r) => in_array($r, ['Student', 'Parent']))->implode(', ') }}</div></td>
                            <td>
                                @if($s->username)<code class="fs-6">{{ $s->username }}</code>@else<span class="status-pill st-warning">none</span>@endif
                            </td>
                            <td class="small">
                                <div>Last in: {{ $s->last_login_at?->diffForHumans() ?? 'never' }}</div>
                                @if($s->credentials_sent_at)<div class="text-muted">Password made: {{ $s->credentials_sent_at->format('d M Y') }}</div>@endif
                                @if($s->must_change_password)<span class="status-pill st-violet">Temp password</span>@endif
                                @if($s->is_disabled)<span class="status-pill st-danger">Disabled</span>@endif
                            </td>
                            @if($canEdit)
                            <td class="text-end">
                                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                    <button type="button" class="action-btn btn-open js-username" data-url="{{ route('staff-logins.username', $s->id) }}" data-name="{{ $s->name }}" data-username="{{ $s->username }}"><i class="ri-user-settings-line"></i>Username</button>
                                    @if($s->id !== auth()->id())
                                        <form method="POST" action="{{ route('staff-logins.reset', $s->id) }}" onsubmit="return confirm('Make a new password for {{ addslashes($s->name) }}? Their old password will stop working.')">@csrf
                                            <button class="action-btn btn-go"><i class="ri-key-2-line"></i>New password</button></form>
                                        <form method="POST" action="{{ route('staff-logins.toggle', $s->id) }}">@csrf
                                            <button class="action-btn btn-open">{!! $s->is_disabled ? '<i class="ri-checkbox-circle-line"></i>Enable' : '<i class="ri-forbid-line"></i>Disable' !!}</button></form>
                                    @else
                                        <a href="{{ route('account.login-details') }}" class="action-btn btn-open"><i class="ri-lock-password-line"></i>My login</a>
                                    @endif
                                </div>
                            </td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3">{{ $staff->links() }}</div>
        @endif
    </x-cb.card>
</div>
</div>
</div>

@if($canEdit)
{{-- Set username --}}
<div class="modal fade" id="usernameModal" tabindex="-1" aria-labelledby="usernameModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content" id="usernameForm">@csrf
            <div class="modal-header"><h5 class="modal-title" id="usernameModalTitle">Username</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <label class="form-label" for="usernameInput">Username for <strong id="usernameFor"></strong></label>
                <input type="text" name="username" id="usernameInput" class="form-control" required minlength="3" maxlength="30" pattern="[A-Za-z0-9][A-Za-z0-9._\-]*" autocomplete="off">
                <div class="form-text">Letters, numbers, dots, dashes or underscores. They can also still sign in with their email.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="action-btn btn-primary-cb"><i class="ri-save-line"></i>Save</button></div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('bulkForm');
    const action = document.getElementById('bulkAction');
    const scope = document.getElementById('bulkScope');
    const checks = () => Array.from(document.querySelectorAll('.row-check'));
    const ticked = () => checks().filter(c => c.checked).length;

    function refreshScope() {
        const n = ticked();
        scope.options[0].text = 'Ticked staff (' + n + ')';
        if (n > 0) scope.value = 'selected';
    }
    function refreshOpts() {
        document.querySelectorAll('.bulk-opt').forEach(el => el.hidden = el.dataset.for !== action.value);
    }
    document.getElementById('checkAll')?.addEventListener('change', e => { checks().forEach(c => c.checked = e.target.checked); refreshScope(); });
    checks().forEach(c => c.addEventListener('change', refreshScope));
    action.addEventListener('change', refreshOpts);
    form.querySelectorAll('input[name=password_mode]').forEach(r => r.addEventListener('change', () => {
        const same = form.querySelector('input[name=password_mode]:checked').value === 'same';
        const box = form.querySelector('input[name=shared_password]');
        box.disabled = !same; box.required = same; if (same) box.focus();
    }));
    refreshOpts(); refreshScope();

    form.addEventListener('submit', function (e) {
        const n = scope.value === 'selected' ? ticked() : {{ (int) $staff->total() }};
        if (n === 0) { e.preventDefault(); alert('Tick at least one staff member, or choose “All staff matching the filter”.'); return; }
        const label = action.options[action.selectedIndex].text;
        const warn = action.value === 'passwords' ? '\n\nTheir current passwords will stop working.' : '';
        if (!confirm(label + ' for ' + n + ' staff?' + warn)) { e.preventDefault(); return; }
        document.getElementById('bulkGo').disabled = true;
    });

    const modalEl = document.getElementById('usernameModal');
    document.querySelectorAll('.js-username').forEach(btn => btn.addEventListener('click', function () {
        document.getElementById('usernameForm').action = this.dataset.url;
        document.getElementById('usernameFor').textContent = this.dataset.name;
        document.getElementById('usernameInput').value = this.dataset.username || '';
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        setTimeout(() => document.getElementById('usernameInput').focus(), 300);
    }));
});
</script>
@endif
@endsection
