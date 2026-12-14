@extends('layouts.app')

@section('content')


<div class="card text-center border-info patient-table-card">
    <div class="card-header border-info patient-table-header">
      <ul class="nav nav-tabs card-header-tabs">
        <li class="nav-item">
          <a class="nav-link " href="{{ route('patients.index') }}">Patients</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" href="{{ route('patients.create') }}">Add New Patient</a>
        </li>
        <li class="nav-item">
          <a class="nav-link active" href="{{ route('patients.archive') }}">Archive</a>{{-- sir erik sudgested na walang delete. those student nga nag left sa school kay mabutang diri ilang medical records para maretrieve nila if kailanganin--}}
        </li>
      </ul>
      
</div>
    <div class="card-body">
      <div class="input-group mb-4" style="margin:auto;max-width:250px">
        <form action="{{ route('patients.archive_search') }}" method="POST">
          @csrf
          <div class="row">
              <div class="input-group-prepend">
                <input type="search" autocomplete="off" name="search" placeholder="Search for Patient " class="form-control">
                <button type="submit" class="form-control col-sm-2"><i class="fa fa-search"></i></button>
              </div>
          </div>  
        </form>
      {{--<i class="fa fa-search"></i>--}}
        
      </div>
        <div class="table-responsive-shell patient-table-wrap">
        <table class="table table-bordered table-hover patient-data-table data-table">
            <thead class="text-center thead-light">
              
              <tr>
                <th scope="col">OPD/Id Number</th>
                <th scope="col">Last Name</th>
                <th scope="col">First Name</th>
                <th scope="col">Middle Name</th>
                <th scope="col">Archive Date</th>
                <th scope="col">Archived By</th>
                <th scope="col">Action</th>
              </tr>
            </thead>

            <tbody class="p2 text-center" id="myTable">
	          	@foreach ($patients as $patient)
	          	<tr>
                	<td>{{ $patient->id_number }}</td>
               		<td>{{ $patient->last_name }}</td>
                	<td>{{ $patient->first_name }}</td>
                	<td>{{ $patient->middle_name }}</td>
                  <td>{{ optional($patient->deleted_at)->format('M j, Y g:i A') }}</td>
                  <td>{{ optional($patient->archivedBy)->fullName() ?: 'Unknown' }}</td>
                  <td class="action-cell"><form id="restore-patient-{{ $patient->id }}" action="{{ route('patients.restore', $patient->id) }}" method="post">@csrf</form>
                  <form action="{{ route('patients.delete', $patient->id) }}" class="table-action-group" onsubmit="return false;" method="post">
    @csrf
    @method('DELETE')
    @if(optional(auth()->user()->role)->name==='Administrator')<button type="submit" form="restore-patient-{{ $patient->id }}" class="table-action-button" data-toggle="tooltip" data-placement="top" title="Restore patient" aria-label="Restore patient" data-confirm="Restore {{ $patient->first_name }} {{ $patient->last_name }}?" data-confirm-title="Restore patient" data-confirm-form="restore-patient-{{ $patient->id }}">
        <i class="fa fa-refresh" aria-hidden="true"></i>
    </button>@else<span class="badge badge-secondary">ARCHIVED · Read only</span>@endif

    <!-- Disabled Delete Button -->
    <button type="button" class="btn table-action-button" disabled title="Delete disabled">
        <i class="fa fa-trash" aria-hidden="true"></i>
    </button>
    {{-- archive nalang daw instead of deleting the files of patient --}}
</form>

                  </td>
	      	      </tr>
            @endforeach
            </tbody>
          </table>
        </div><br>
          <div class="pagination justify-content-center">
            {{$patients->links()}}
            </div>
  </div>

  <script>
    $(document).ready(function(){
      $("#myInput").on("keyup", function() {
        var value = $(this).val().toLowerCase();
        $("#myTable tr").filter(function() {
          $(this).toggle($(this).text().toLowerCase().indexOf(value) > -1)
        });
      });
    });
    </script>

<script>
  $(document).ready(function(){
    $('[data-toggle="tooltip"]').tooltip();   
  });
  </script>
@stop
