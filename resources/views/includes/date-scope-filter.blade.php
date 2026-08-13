<select name="date_scope" class="form-control filter-select" aria-label="Date range">
@foreach(['today'=>'Today','yesterday'=>'Yesterday','last7'=>'Last 7 Days','month'=>'This Month','custom'=>'Custom Range','all'=>'All Records'] as $value=>$label)<option value="{{ $value }}" {{ request('date_scope','today')===$value?'selected':'' }}>{{ $label }}</option>@endforeach
</select>
<input type="date" name="from" value="{{ request('from') }}" class="form-control filter-select" aria-label="From date">
<input type="date" name="to" value="{{ request('to') }}" class="form-control filter-select" aria-label="To date">
