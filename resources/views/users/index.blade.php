@extends('layouts.app')

@section('content')
<div class="card border-info user-table-card">
    <div class="card-header border-info user-table-header">
        <ul class="nav nav-tabs card-header-tabs">
            <li class="nav-item"><a class="nav-link active" href="{{ route('users.index') }}">Users</a></li>
            <li class="nav-item"><a class="nav-link" href="{{ route('users.create') }}">Add New User</a></li>
            <li class="nav-item"><a class="nav-link" href="{{ route('users.archive') }}">Archive</a></li>
        </ul>
    </div>
    <div class="card-body">
        <div class="emr-filter-search filter-search emr-local-search">
            <i class="fa fa-search"></i>
            <input type="search" id="userSearch" placeholder="Search by name, username, email, or role" aria-label="Search users">
        </div>
        <form method="GET" class="account-filter-grid themed-filter-toolbar mb-3">
            <label class="themed-filter-field"><span>System Role</span><span class="themed-select-wrap"><i class="fa fa-user-md"></i><select name="role" aria-label="System role"><option value="">All system roles</option>@foreach(\App\Role::orderBy('name')->get() as $role)<option value="{{ $role->name }}" {{ request('role')===$role->name?'selected':'' }}>{{ $role->name }}</option>@endforeach</select><i class="fa fa-angle-down"></i></span></label>
            <label class="themed-filter-field"><span>Account Type</span><span class="themed-select-wrap"><i class="fa fa-id-card-o"></i><select name="account_type" aria-label="Account type"><option value="">All account types</option>@foreach(['student','faculty','dependent'] as $type)<option value="{{ $type }}" {{ request('account_type')===$type?'selected':'' }}>{{ ucfirst($type) }}</option>@endforeach</select><i class="fa fa-angle-down"></i></span></label>
            <label class="themed-filter-field"><span>Account Status</span><span class="themed-select-wrap"><i class="fa fa-check-circle-o"></i><select name="status" aria-label="Status"><option value="">All statuses</option><option value="Active" {{ request('status')==='Active'?'selected':'' }}>Active</option></select><i class="fa fa-angle-down"></i></span></label>
            <button class="btn themed-filter-button"><i class="fa fa-filter"></i> Apply Filters</button>
        </form>
        <div class="table-responsive-shell emr-data-table-wrap">
            <table class="table table-hover user-data-table emr-data-table data-table is-wide">
                <thead>
                    <tr><th>Role</th><th>Account Type</th><th>Identifier</th><th>Full Name</th><th>Email</th><th>Account Status</th><th>Last Login</th><th class="text-right">Actions</th></tr>
                </thead>
                <tbody id="userTable">
                    @forelse ($users as $user)
                        <tr>
                            <td><span class="role-badge">{{ $user->patientAccount ? 'Patient' : $user->role->name }}</span></td>
                            <td><span class="role-badge">{{ $user->patientAccount ? ucfirst($user->patientAccount->patient_type) : 'Staff' }}</span></td>
                            <td>{{ optional($user->patientAccount)->student_id_number ?: (optional($user->patientAccount)->faculty_id_number ?: $user->username) }}</td>
                            <td><strong>{{ $user->fullName() }}</strong></td>
                            <td>{{ $user->email }}</td>
                            <td><span class="emr-status-badge {{ $user->status === 'Active' ? 'active' : '' }}">{{ $user->status }}</span></td>
                            <td>{{ $user->last_login_at ? $user->last_login_at->format('M j, Y g:i A') : 'Never' }}</td>
                            <td class="action-cell">
                                <form action="{{ route('users.destroy', $user->id) }}" method="POST" class="table-action-group">
                                    @csrf @method('DELETE')
                                    <a href="{{ route('users.show', $user->id) }}" class="table-action-button" aria-label="View user" title="View user" data-toggle="tooltip"><i class="fa fa-eye"></i></a>
                                    <a href="{{ route('users.edit', $user->id) }}" class="table-action-button" aria-label="Edit user" title="Edit user" data-toggle="tooltip"><i class="fa fa-edit"></i></a>
                                    @php
                                        $archivePatient = optional($user->patientAccount)->patient;
                                        $archiveCounts = $archivePatient ? app(\App\Services\ArchiveWorkflowService::class)->countsForPatient($archivePatient->id) : ['pending_complaints'=>0,'waiting_queues'=>0,'pending_consultations'=>0,'blocked'=>false];
                                        $archiveMessage = "Archive User?\n\nThis will:\n- deactivate the user account;\n- archive the linked patient profile;\n- remove the patient from active clinic queues;\n- preserve historical medical records.\n\nPending complaints: {$archiveCounts['pending_complaints']}\nWaiting queue entries: {$archiveCounts['waiting_queues']}\nPending consultations: {$archiveCounts['pending_consultations']}";
                                    @endphp
                                    <button type="submit" class="table-action-button table-action-danger btn" aria-label="Archive user" title="{{ $archiveCounts['blocked'] ? 'Archive unavailable while the patient has an active clinic encounter.' : 'Archive user' }}" data-toggle="tooltip" data-confirm="{{ $archiveMessage }}" data-confirm-title="Archive user" {{ $archiveCounts['blocked'] ? 'disabled' : '' }}><i class="fa fa-archive"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8">@include('includes.empty-state', ['title' => 'No users found.', 'icon' => 'fa-users'])</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('css')
<style>
.themed-filter-toolbar{align-items:end;padding:14px;border:1px solid #c6dfed;border-radius:12px;background:#f4f9fc;gap:12px!important}.themed-filter-field{display:flex;min-width:0;flex-direction:column;gap:6px;margin:0}.themed-filter-field>span:first-child{color:#527b94;font-size:10px;font-weight:800;letter-spacing:.06em;text-transform:uppercase}.themed-select-wrap{display:grid;grid-template-columns:18px minmax(0,1fr) 12px;gap:8px;align-items:center;height:44px;padding:0 13px;border:1px solid #b8d6e7;border-radius:9px;background:#fff;color:#3989b1;transition:border-color .18s,box-shadow .18s}.themed-select-wrap:focus-within{border-color:#3197c6;box-shadow:0 0 0 3px rgba(49,151,198,.13)}.themed-select-wrap select{width:100%;height:42px;padding:0;border:0!important;outline:0;background:transparent;color:#153f58;font-size:13px;appearance:none;-webkit-appearance:none}.themed-select-wrap .fa-angle-down{color:#6a94ab}.themed-filter-button{height:44px!important;padding:0 17px!important;border:1px solid #2d91bf!important;border-radius:9px!important;background:#2d91bf!important;color:#fff!important;font-weight:800!important;white-space:nowrap}.themed-filter-button:hover{background:#237fa9!important;border-color:#237fa9!important}@media(max-width:900px){.themed-filter-toolbar{grid-template-columns:repeat(2,minmax(0,1fr))!important}.themed-filter-button{width:100%}}@media(max-width:575px){.themed-filter-toolbar{grid-template-columns:1fr!important;padding:12px}}
</style>
@endpush

@push('js')
<script>
document.getElementById('userSearch').addEventListener('input', function () {
    var value = this.value.toLowerCase();
    document.querySelectorAll('#userTable tr').forEach(function (row) {
        row.style.display = row.textContent.toLowerCase().indexOf(value) > -1 ? '' : 'none';
    });
});
</script>
@endpush
