@php
    $activeServing=$queueEntries->whereIn('status',['called','serving']);
    $waitingEntries=$queueEntries->where('status','waiting')->values();
    $nextWaitingEntries=$waitingEntries->take(3);
    $visibleQueueEntries=$activeServing->concat($nextWaitingEntries)->unique('id')->values();
    $remainingWaiting=max(0,$waitingEntries->count()-$nextWaitingEntries->count());
    $patientName=function($entry){ return optional($entry->complaint)->student_name ?: optional(optional($entry->account)->user)->fullName(); };
@endphp
<section class="dashboard-panel queue-workspace" aria-labelledby="queue-operations-title">
    <div class="dashboard-panel-header">
        <div><p class="eyebrow">Queue operations</p><h2 id="queue-operations-title">{{ auth()->user()->role->name === 'Doctor' ? 'My Assigned Consultation Queue' : 'Shared Clinic Queue' }}</h2></div>
        @if(auth()->user()->role->name!=='Doctor')
        <div class="queue-header-actions">
        <a href="{{ route('emergency-intakes.create') }}" class="btn queue-intake-button" data-confirm="Open the intake workspace for a walk-in or emergency patient?" data-confirm-title="New Walk-in / Emergency Intake"><i class="fa fa-plus-circle" aria-hidden="true"></i> New Walk-in / Emergency Intake</a>
        <form method="POST" action="{{ route('clinic-queues.policy') }}" class="queue-policy-form">@csrf @method('PATCH')
            <label for="queue-policy">Dispatch policy</label>
            <select id="queue-policy" name="policy" class="custom-select" onchange="this.form.submit()">
                <option value="alternating" {{ $queuePolicy==='alternating'?'selected':'' }}>Alternating queues</option>
                <option value="strict_priority" {{ $queuePolicy==='strict_priority'?'selected':'' }}>Strict priority then oldest</option>
                <option value="manual" {{ $queuePolicy==='manual'?'selected':'' }}>Manual selection</option>
            </select>
        </form>
        </div>
        @endif
    </div>
    <div class="queue-focus-grid">
        <article><h3>Now Serving</h3>
            @forelse($activeServing as $entry)<strong class="queue-ticket">{{ $entry->ticket_number }}</strong><span>{{ $patientName($entry) }} · {{ ucfirst($entry->status) }}</span>@empty<p>None</p>@endforelse
        </article>
        <article><h3>Next Patient</h3>
            @if($nextQueue)<strong class="queue-ticket">{{ $nextQueue->ticket_number }}</strong><span>{{ $patientName($nextQueue) }} · {{ ucfirst($nextQueue->queue_type) }} · {{ ucfirst($nextQueue->priority) }}</span>
                @if(auth()->user()->role->name!=='Doctor')<div class="queue-lane-actions"><form method="POST" action="{{ route('clinic-queues.call-next') }}">@csrf<input type="hidden" name="queue_type" value="{{ $nextQueue->queue_type }}"><button class="btn btn-primary">Call Next {{ ucfirst($nextQueue->queue_type) }} · {{ $nextQueue->ticket_number }}</button></form></div>@endif
            @else<p>{{ $queuePolicy==='manual'?'Manual selection enabled.':'No patient waiting.' }}</p>@endif
        </article>
    </div>
    <div class="table-responsive-shell">
        <table class="table queue-table"><thead><tr><th>Queue</th><th>Patient</th><th>Type / ID</th><th>Complaint</th><th>Route</th><th>Priority</th><th>Waiting</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>@forelse($visibleQueueEntries as $entry)<tr>
            <td><strong>{{ $entry->ticket_number }}</strong></td><td>{{ $patientName($entry) }}</td>
            <td>{{ ucfirst(optional($entry->account)->patient_type ?: 'patient') }}<br><small>{{ optional($entry->complaint)->student_id_number }}</small></td>
            <td>{{ \Illuminate\Support\Str::limit(optional($entry->complaint)->chief_complaint,50) }}</td><td>{{ ucfirst($entry->queue_type) }}</td>
            <td><span class="urgency-badge urgency-{{ $entry->priority }}">{{ ucfirst($entry->priority) }}</span></td><td>{{ $entry->created_at->diffForHumans(null,true) }}</td><td>{{ ucfirst($entry->status) }}<br><span class="presence-badge presence-{{ $entry->presence_status }}" data-presence-badge="{{ $entry->id }}">{{ ucwords(str_replace('_',' ',$entry->presence_status)) }}</span></td>
            <td class="queue-actions">
            @if(auth()->user()->role->name==='Doctor')
                @if(in_array($entry->status,['waiting','called'],true))<form method="POST" action="{{ route('doctor.consultations.start',$entry->consultation) }}">@csrf<button class="btn btn-sm btn-primary" data-submit-loading="Starting...">Start Consultation</button></form>@elseif($entry->status==='serving')<a class="btn btn-sm btn-primary" href="{{ route('student-complaints.show',$entry->complaint) }}">Continue Consultation</a>@endif
                <a class="btn btn-sm btn-light" href="{{ route('doctor.patients.health-record',$entry->consultation->patient_id) }}">View Patient Record</a>
            @else
                @if($entry->queue_type==='counter' && $entry->status==='called')
                    <form method="POST" action="{{ route('counter-services.start',$entry) }}">@csrf<button class="btn btn-sm btn-primary" data-submit-loading="Starting...">Start Service</button></form>
                @elseif($entry->queue_type==='counter' && $entry->status==='serving')
                    <a class="btn btn-sm btn-primary" href="{{ route('counter-services.show',$entry) }}">Open Service Workspace</a>
                @endif
                @foreach(['waiting'=>['called'=>'Call'],'called'=>['called'=>'Recall','missed'=>'Mark Missed']] [$entry->status] ?? [] as $state=>$label)
                <form method="POST" action="{{ route('clinic-queues.update',$entry) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $state }}">@if($state==='missed')<input type="hidden" name="reason" value="Did not respond after recalls and grace period">@endif<button class="btn btn-sm {{ $state==='missed'?'btn-danger':'btn-primary' }}" data-confirm="{{ $state==='missed'?'Mark this patient as missed? The complaint record will remain.':$label.' '.$entry->ticket_number.'?' }}">{{ $label }}</button></form>
                @endforeach
                @if(in_array($entry->status,['waiting','called'],true) && $entry->queue_type==='counter')<a class="btn btn-sm btn-light" href="{{ route('counter-services.show',$entry) }}">Transfer to Doctor</a>@elseif(in_array($entry->status,['waiting','called'],true))<form method="POST" action="{{ route('clinic-queues.transfer',$entry) }}">@csrf<input type="hidden" name="queue_type" value="counter"><input type="hidden" name="reason" value="Transferred by clinic staff"><button class="btn btn-sm btn-light" data-confirm="Transfer {{ $entry->ticket_number }} to the counter queue?">Transfer</button></form>@endif
                @if($entry->status==='missed')<form method="POST" action="{{ route('clinic-queues.requeue',$entry) }}">@csrf<button class="btn btn-sm btn-light" data-confirm="Return this missed patient to the end of the active queue?">Return to Queue</button></form>@endif
                @if(in_array($entry->status,['waiting','called'],true))<form method="POST" action="{{ route('clinic-queues.update',$entry) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="cancelled"><input type="hidden" name="reason" value="Cancelled from queue dashboard"><button class="btn btn-sm btn-outline-danger" data-confirm="Cancel {{ $entry->ticket_number }}?">Cancel</button></form>@endif
            @endif
            </td>
        </tr>@empty<tr><td colspan="9">No patients waiting in line.</td></tr>@endforelse
        @if($remainingWaiting > 0)
            <tr class="queue-overflow-summary">
                <td colspan="9">
                    <span class="queue-overflow-badge"><i class="fa fa-users" aria-hidden="true"></i> +{{ $remainingWaiting }} more {{ \Illuminate\Support\Str::plural('patient', $remainingWaiting) }} waiting</span>
                    <small>{{ $waitingEntries->count() }} total patients currently in line</small>
                </td>
            </tr>
        @endif
        </tbody></table>
    </div>
</section>
@push('js')
<script>
(function(){var root=document.getElementById('queue-operations-title');if(!root||!window.fetch)return;var url='{{ route('clinic-queues.live') }}',known={{ $queueEntries->count() }};function poll(){if(document.hidden)return;fetch(url,{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json'}}).then(function(r){return r.json()}).then(function(data){if(data.entries.length!==known){window.location.reload();return}data.entries.forEach(function(entry){var badge=document.querySelector('[data-presence-badge="'+entry.id+'"]');if(badge){badge.className='presence-badge presence-'+entry.presence_status;badge.textContent=entry.presence_label}})}).catch(function(){})}window.setInterval(poll,{{ config('clinic_queue.staff_poll_seconds',30)*1000 }});document.addEventListener('visibilitychange',function(){if(!document.hidden)poll()});})();
</script>
@endpush
