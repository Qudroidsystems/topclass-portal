{{-- resources/views/staff-logins/slips.blade.php — printable staff login slips (own page, no layout) --}}
@php
    $schoolName = $school?->school_name ?? config('app.name');
    $logo = null;
    try { $logo = $school?->logo_url; } catch (\Throwable $e) {}
    $rows = $batch['rows'];
    $withPw = $batch['passwords'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Staff Login Slips — {{ $schoolName }}</title>
<style>
    * { box-sizing: border-box; }
    body { font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #0f172a; margin: 0; background: #f1f5f9; }
    .bar { position: sticky; top: 0; background: #0f172a; color: #fff; padding: 10px 16px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap; z-index: 5; }
    .bar .msg { flex: 1 1 260px; font-size: 13px; }
    .bar a, .bar button { background: #fff; color: #0f172a; border: 0; border-radius: 6px; padding: 7px 12px; font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer; }
    .bar .primary { background: #14b8a6; color: #fff; }
    .bar .warn { background: #fee2e2; color: #991b1b; }
    .note { max-width: 900px; margin: 12px auto 0; padding: 10px 14px; background: #fff7ed; border: 1px solid #fed7aa; border-radius: 8px; font-size: 13px; color: #7c2d12; }
    .sheet { max-width: 900px; margin: 12px auto 40px; display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .slip { background: #fff; border: 1.5px dashed #94a3b8; border-radius: 8px; padding: 12px 14px; break-inside: avoid; page-break-inside: avoid; }
    .slip .head { display: flex; gap: 10px; align-items: center; border-bottom: 1px solid #e2e8f0; padding-bottom: 6px; margin-bottom: 8px; }
    .slip .head img { width: 34px; height: 34px; object-fit: contain; }
    .slip .school { font-weight: 700; font-size: 13px; line-height: 1.2; }
    .slip .sub { font-size: 10.5px; color: #64748b; text-transform: uppercase; letter-spacing: .05em; }
    .slip .name { font-weight: 700; font-size: 14px; }
    .slip .role { font-size: 11px; color: #64748b; margin-bottom: 6px; }
    .slip table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
    .slip td { padding: 3px 0; vertical-align: top; }
    .slip td:first-child { color: #64748b; width: 82px; }
    .slip .val { font-family: "SFMono-Regular", Menlo, Consolas, monospace; font-weight: 700; font-size: 13.5px; letter-spacing: .03em; }
    .slip .pw { background: #f0fdfa; border: 1px solid #99f6e4; border-radius: 4px; padding: 1px 6px; }
    .slip .foot { margin-top: 6px; font-size: 10.5px; color: #475569; }
    @media (max-width: 640px) { .sheet { grid-template-columns: 1fr; padding: 0 8px; } }
    @media print {
        body { background: #fff; }
        .bar, .note { display: none !important; }
        .sheet { margin: 0; max-width: none; gap: 8px; }
        .slip { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
        @page { margin: 10mm; }
    }
</style>
</head>
<body>
<div class="bar">
    <div class="msg">
        @if(session('success')){{ session('success') }} @endif
        {{ count($rows) }} slip{{ count($rows) === 1 ? '' : 's' }}.
        @if($withPw) Passwords are shown only here. @endif
    </div>
    <button type="button" class="primary" onclick="window.print()">Print slips</button>
    <a href="{{ route('staff-logins.slips.csv') }}">Download list (CSV)</a>
    <a href="{{ route('staff-logins.index') }}">Back to Staff Logins</a>
    @if($withPw)
        <form method="POST" action="{{ route('staff-logins.slips.clear') }}" style="margin:0" onsubmit="return confirm('Remove these passwords from the screen? You will not be able to see them again.')">@csrf
            <button class="warn">Done — clear passwords</button></form>
    @endif
</div>

@if($withPw)
    <div class="note">Cut out each slip and hand it to the staff member. They sign in at <strong>{{ $loginUrl }}</strong> with the username (or their email) and the password on the slip, and can then change both under <em>My Account → Login Details</em>. These passwords disappear from this page after two hours or when you clear them.</div>
@endif

<div class="sheet">
@foreach($rows as $r)
    <div class="slip">
        <div class="head">
            @if($logo)<img src="{{ $logo }}" alt="">@endif
            <div><div class="school">{{ $schoolName }}</div><div class="sub">Staff portal login</div></div>
        </div>
        <div class="name">{{ $r['name'] }}</div>
        @if($r['roles'])<div class="role">{{ $r['roles'] }}</div>@endif
        <table>
            <tr><td>Website</td><td>{{ $loginUrl }}</td></tr>
            <tr><td>Username</td><td class="val">{{ $r['username'] ?: '—' }}</td></tr>
            <tr><td>or email</td><td>{{ $r['email'] }}</td></tr>
            <tr><td>Password</td><td>@if(!empty($r['password']))<span class="val pw">{{ $r['password'] }}</span>@else<em>your current password</em>@endif</td></tr>
        </table>
        <div class="foot">
            @if(!empty($r['password']))Change this password after you sign in: My Account → Login Details. @endif
            Keep your login private.
        </div>
    </div>
@endforeach
</div>
</body>
</html>
