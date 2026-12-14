@extends('layouts.app')

@section('content')
@if ($message = Session::get('success'))
  <div class="alert alert-success alert-block">
      <button type="button" class="close" data-dismiss="alert">×</button>	
      <strong>{{ $message }}</strong>
  </div>
@endif

<div class="card text-center border-info user-table-card">
  <div class="card-header border-info user-table-header">
    <ul class="nav nav-tabs card-header-tabs">
      <li class="nav-item">
        <a class="nav-link" href="{{ route('users.index') }}">Users</a>
      </li>
      <li class="nav-item">
        <a class="nav-link" href="{{ route('users.create') }}">Add New User</a>
      </li>
      <li class="nav-item">
        <a class="nav-link active" href="{{ route('users.archive') }}">Archive</a>
      </li>
    </ul>
  </div>

  <div class="card-body">
    <div class="input-group mb-4" style="margin:auto;max-width:250px">
      <input type="text" id="archiveSearch" placeholder="Search for User" class="form-control">
      <div class="input-group-append">
        <span class="input-group-text"><i class="fa fa-search"></i></span>
      </div>
    </div>

    <div class="user-table-wrap table-responsive-shell">
      <table class="table user-data-table data-table is-wide">
      <thead class="text-center thead-light">
        <tr>
          <th>Role</th>
          <th>Username</th>
          <th>Full Name</th>
          <th>Email Address</th>
          <th>Archive Date</th>
          <th>Archived By</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody class="text-center" id="archiveTable">
        @foreach($users as $user)
          @if($user->deleted_at)
            <tr>
              <td>
                <div class="badge 
                  @if($user->role->name == 'Administrator') badge-danger 
                  @elseif($user->role->name == 'Doctor') badge-success
                  @elseif($user->role->name == 'Nurse') badge-primary @endif">
                  {{ $user->role->name }}
                </div>
              </td>
              <td>{{ $user->username }}</td>
              <td>{{ $user->first_name }} {{ $user->middle_name }} {{ $user->last_name }}</td>
              <td>{{ $user->email }}</td>
              <td>{{ optional($user->deleted_at)->format('M j, Y g:i A') }}</td>
              <td>{{ optional($user->archivedBy)->fullName() ?: 'Unknown' }}</td>
              <td class="action-cell"><form id="restore-user-{{ $user->id }}" action="{{ route('users.restore', $user->id) }}" method="post">@csrf</form>
                <button type="submit" form="restore-user-{{ $user->id }}" class="table-action-button btn btn-success btn-sm" title="Restore user" aria-label="Restore user" data-toggle="tooltip" data-confirm="Restore {{ $user->fullName() }}?" data-confirm-title="Restore user" data-confirm-form="restore-user-{{ $user->id }}">
                  <i class="fa fa-refresh"></i>
                </button>
              </td>
            </tr>
          @endif
        @endforeach
      </tbody>
      </table>
    </div>
  </div>
</div>

<script>
  $(document).ready(function(){
    $("#archiveSearch").on("keyup", function() {
      var value = $(this).val().toLowerCase();
      $("#archiveTable tr").filter(function() {
        $(this).toggle($(this).text().toLowerCase().indexOf(value) > -1);
      });
    });
  });
</script>
@stop
