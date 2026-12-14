@extends('layouts.app')

@section('content')
@php
    $visibleServices = $services->take(5);
    $status = optional($currentComplaint)->status;
    $concernSteps = [
        ['label' => 'Submitted', 'done' => (bool) $currentComplaint, 'current' => $status === 'Pending'],
        ['label' => 'Reviewed', 'done' => $currentComplaint && $status !== 'Pending', 'current' => $status === 'Reviewed'],
        ['label' => 'Consultation', 'done' => $currentComplaint && in_array($status, ['In Consultation', 'Completed'], true), 'current' => $status === 'In Consultation'],
        ['label' => 'Completed', 'done' => $status === 'Completed' || $status === 'Counter Resolved', 'current' => $status === 'Completed' || $status === 'Counter Resolved'],
    ];
    $statusTone = [
        'Completed' => 'is-completed',
        'Counter Resolved' => 'is-completed',
        'In Consultation' => 'is-consultation',
        'Reviewed' => 'is-reviewed',
        'Pending' => 'is-submitted',
    ][$status] ?? 'is-submitted';
    $currentDoctor = $currentComplaint && $currentComplaint->consultation
        ? optional($currentComplaint->consultation->doctor)->fullName()
        : null;
@endphp

<div class="student-dashboard student-portal-page student-dashboard-portal">
    @if ($message = Session::get('success'))
        <div class="alert alert-success">{{ $message }}</div>
    @endif

    <div class="student-dashboard-grid">
        <main class="student-main-stack">
            <section class="student-hero-card">
                <div>
                    <p class="eyebrow student-portal-eyebrow">
                        <span>Clinic patient portal</span>
                        <span class="student-account-type">
                            <i class="fa {{ $account->patient_type === 'student' ? 'fa-graduation-cap' : 'fa-id-badge' }}" aria-hidden="true"></i>
                            {{ ucfirst($account->patient_type) }}
                        </span>
                    </p>
                    <h1>Welcome, {{ $student->first_name }}</h1>
                    <p>Manage your clinic concerns, prescriptions, and health records.</p>
                    <div class="student-hero-meta">
                        <span><i class="fa fa-id-card-o"></i>{{ $student->student_id_number }}</span>
                        <span><i class="fa fa-university"></i>{{ \App\Support\College::display($student->college_department) }}</span>
                    </div>
                </div>
                <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#studentConcernModal"><i class="fa fa-plus"></i> Submit New Concern</button>
            </section>

            <section class="student-update-cards student-status-cards is-two-card" aria-label="Patient status">
                <article class="student-update-card"><div class="student-update-copy"><strong>Health Assessment</strong><small>{{ str_replace('_',' ',ucfirst($account->health_assessment_status)) }}</small>@if($assessment)<a href="{{ route('health-assessments.pdf',$assessment) }}">Download PDF</a>@endif</div><span class="student-update-icon"><i class="fa fa-file-text-o"></i></span></article>
                <article class="student-update-card patient-queue-card" id="patientLiveQueueCard" data-queue-url="{{ route('patient.queue.status') }}" data-presence-template="{{ url('/patient/queue/__QUEUE__/presence') }}" data-ack-template="{{ url('/patient/queue/__QUEUE__/acknowledge') }}">
                    <div class="student-update-copy"><strong>Queue Status</strong>@if($activeQueue)<small>Your Queue Number: <b>{{ $activeQueue->ticket_number }}</b></small><b>{{ ucfirst($activeQueue->status) }}</b>@else<small>No active queue number</small>@endif</div>
                    <span class="student-update-icon"><i class="fa fa-users"></i></span>
                    <div class="patient-presence-controls" data-presence-controls role="group" aria-label="Update queue presence" @unless($activeQueue && in_array($activeQueue->status, ['waiting', 'called'], true)) hidden @endunless>
                        <button type="button" data-presence="waiting_inside">Waiting Inside</button>
                        <button type="button" data-presence="temporarily_away">Wait Outside Temporarily</button>
                        <button type="button" data-presence="returning">I'm Returning</button>
                    </div>
                </article>
            </section>

            <section class="student-update-cards student-clinic-update-cards" aria-label="Clinic updates">
                <article class="student-update-card">
                    <div class="student-update-copy">
                        <span class="student-update-dot"></span>
                        <strong>Clinic Hours</strong>
                        <small>Monday to Friday</small>
                        <b>8:00 AM - 5:00 PM</b>
                    </div>
                    <span class="student-update-icon"><i class="fa fa-clock-o"></i></span>
                </article>
                <article class="student-update-card">
                    <div class="student-update-copy">
                        <span class="student-update-dot is-warning"></span>
                        <strong>Emergency Reminder</strong>
                        <small>Severe symptoms?</small>
                        <b>Contact emergency services</b>
                    </div>
                    <span class="student-update-icon is-warning"><i class="fa fa-exclamation-circle"></i></span>
                </article>
                <article class="student-update-card">
                    <div class="student-update-copy">
                        <span class="student-update-dot"></span>
                        <strong>Announcements</strong>
                        <small>Before clinic visit</small>
                        <b>Bring your IIT ID</b>
                    </div>
                    <span class="student-update-icon"><i class="fa fa-bullhorn"></i></span>
                </article>
            </section>

            <section class="dashboard-panel student-current-complaint student-focus-card">
                @if ($currentComplaint)
                    <div class="student-concern-modern">
                        <div class="student-concern-modern-header">
                            <h2><i class="fa fa-heartbeat"></i> Latest Clinic Concern</h2>
                            <span class="student-status-pill {{ $statusTone }}">{{ $currentComplaint->status }}</span>
                        </div>

                        <div class="student-concern-primary">
                            <h3>{{ $currentComplaint->chief_complaint }}</h3>
                            <p>
                                {{ $currentComplaint->complaint_category ?: 'General Consultation' }}
                                <span>&bull;</span>
                                Triage: {{ ucfirst($currentComplaint->triage_priority) }}
                                <span>&bull;</span>
                                {{ $currentComplaint->submitted_at->format('M j, Y') }}
                                <span>&bull;</span>
                                {{ $currentComplaint->submitted_at->format('g:i A') }}
                            </p>
                        </div>

                        <div class="student-symptom-quote">
                            <span>Symptoms</span>
                            <p>{{ $currentComplaint->symptoms_description ?: 'No additional details provided.' }}</p>
                        </div>

                        <div class="student-concern-info-grid">
                            <div><i class="fa fa-exclamation-triangle"></i><span>Priority</span><strong>{{ $currentComplaint->triage_priority_label }}</strong></div>
                            <div><i class="fa fa-calendar-o"></i><span>Submitted</span><strong>{{ $currentComplaint->submitted_at->format('M j, Y') }}</strong></div>
                            <div><i class="fa fa-stethoscope"></i><span>Category</span><strong>{{ $currentComplaint->complaint_category ?: 'General Consultation' }}</strong></div>
                            <div><i class="fa fa-user-md"></i><span>Physician</span><strong>{{ $currentDoctor ?: 'Not assigned' }}</strong></div>
                        </div>

                        <div class="student-workflow-line" aria-label="Concern progress">
                            @foreach ($concernSteps as $step)
                                <span class="{{ $step['done'] ? 'is-done' : '' }} {{ $step['current'] ? 'is-current' : '' }}">
                                    <i class="fa {{ $step['done'] ? 'fa-check' : 'fa-circle-o' }}"></i>
                                    <b>{{ $step['label'] }}</b>
                                </span>
                            @endforeach
                        </div>

                        <div class="student-quick-actions">
                            <a href="{{ route('student.complaints.show', $currentComplaint) }}" class="student-action-card"><i class="fa fa-file-text-o"></i><strong>View Details</strong><span>See consultation information</span></a>
                            <a href="{{ route('student.medical-history') }}" class="student-action-card"><i class="fa fa-heartbeat"></i><strong>Health History</strong><span>Past clinic visits</span></a>
                            <a href="{{ route('student.prescriptions.index') }}" class="student-action-card"><i class="fa fa-medkit"></i><strong>My Prescriptions</strong><span>View prescriptions</span></a>
                        </div>
                    </div>
                @else
                    @include('includes.empty-state', [
                        'title' => 'No current concern submitted.',
                        'message' => 'Submit a concern when you need assistance from the clinic.',
                        'icon' => 'fa-file-text-o'
                    ])
                @endif
            </section>

        </main>

        <aside class="student-side-stack">
            <section class="dashboard-panel student-information-card">
                <div class="dashboard-panel-header">
                    <div><p class="eyebrow">Before your visit</p><h2>Important Information</h2></div>
                    <span class="student-information-icon" aria-hidden="true"><i class="fa fa-info"></i></span>
                </div>
                <div class="student-information-body">
                    <p>Bring your university ID when visiting the clinic.</p>
                    <p>For severe or life-threatening symptoms, contact emergency services immediately.</p>
                </div>
            </section>

            <a href="{{ route('patient.clinic-staff') }}" class="dashboard-panel clinic-staff-directory-card">
                <span class="clinic-directory-icon"><i class="fa fa-user-md" aria-hidden="true"></i></span>
                <span class="clinic-directory-copy"><small>Clinic team</small><strong>Clinic Available Staff</strong><span>View all available clinic personnel</span></span>
                <i class="fa fa-chevron-right clinic-directory-arrow" aria-hidden="true"></i>
            </a>

            <section class="dashboard-panel">
                <div class="dashboard-panel-header"><div><p class="eyebrow">Doctors</p><h2>Consultation Hours</h2></div></div>
                <div class="student-service-list compact-student-list">
                    @foreach($consultationHours as $doctor)
                        <article><div><strong>{{ $doctor['name'] }}</strong><span>{{ $doctor['hours'] }}</span></div></article>
                    @endforeach
                </div>
            </section>

            <section class="dashboard-panel">
                <div class="dashboard-panel-header">
                    <div><p class="eyebrow">Clinic support</p><h2>Available Services</h2></div>
                </div>
                <div class="student-service-list compact-student-list">
                    @forelse ($visibleServices as $service)
                        <article>
                            <div>
                                <strong>{{ $service->name }}</strong>
                                <span class="service-category-badge">{{ $service->category }}</span>
                            </div>
                            <p>{{ \Illuminate\Support\Str::limit($service->description ?: 'Service details are available from clinic staff.', 86) }}</p>
                        </article>
                    @empty
                        @include('includes.empty-state', ['title' => 'No clinic services available.', 'icon' => 'fa-medkit'])
                    @endforelse
                </div>
            </section>

        </aside>
    </div>

    @include('student.complaints.partials.intake-modal')
</div>
@endsection
@push('css')
<style>
.clinic-staff-directory-card{display:grid!important;grid-template-columns:48px minmax(0,1fr) 20px;gap:14px;align-items:center;padding:18px!important;color:#123b56!important;text-decoration:none!important;transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease}.clinic-staff-directory-card:hover{transform:translateY(-2px);border-color:#65b6da!important;box-shadow:0 8px 20px rgba(28,105,143,.12)!important}.clinic-directory-icon{display:flex;width:48px;height:48px;align-items:center;justify-content:center;border-radius:11px;background:#dff1f9;color:#2387b5;font-size:20px}.clinic-directory-copy{display:flex;min-width:0;flex-direction:column}.clinic-directory-copy small{color:#5f91aa;font-size:10px;font-weight:800;letter-spacing:.08em;text-transform:uppercase}.clinic-directory-copy strong{margin:2px 0;color:#123b56;font-size:16px;line-height:1.25}.clinic-directory-copy>span{color:#64879c;font-size:12px}.clinic-directory-arrow{justify-self:end;color:#3a98c2;font-size:14px}
</style>
@endpush
@push('js')
<script>(function(){var card=document.getElementById('patientQueueCard');if(!card)return,last=null;function poll(){fetch(card.dataset.queueUrl,{cache:'no-store',credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}}).then(function(r){if(!r.ok)throw new Error('Queue refresh failed');return r.json()}).then(function(d){if(!d.queue){card.querySelector('.student-update-copy').innerHTML='<strong>Queue Status</strong><small>No active queue number</small>';last=null;return;}var q=d.queue;card.querySelector('.student-update-copy').innerHTML='<strong>'+q.type.charAt(0).toUpperCase()+q.type.slice(1)+' Queue</strong><small>Your Queue Number: <b>'+q.ticket+'</b> · Now Serving: '+(q.now_serving||'—')+'</small><b>'+q.patients_ahead+' People Ahead · '+q.status+'</b>';if(q.status==='called'&&last!=='called'){var a=document.createElement('div');a.className='queue-turn-banner';a.textContent='It is your turn. Please proceed to the designated clinic area.';document.body.appendChild(a);setTimeout(function(){a.remove()},10000)}last=q.status;}).catch(function(){});}poll();setInterval(poll,20000);document.addEventListener('visibilitychange',function(){if(!document.hidden)poll()});})();</script>
<script>
(function(){
 var card=document.getElementById('patientLiveQueueCard');if(!card||!window.fetch)return;
 var copy=card.querySelector('.student-update-copy'),controls=card.querySelector('[data-presence-controls]'),csrf=document.querySelector('meta[name="csrf-token"]').content,current=null;
 function endpoint(template,id){return template.replace('__QUEUE__',id)}
 function request(url,payload){return fetch(url,{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(payload||{})}).then(function(r){if(!r.ok)throw new Error('Unable to update queue.');return r.json()})}
 function banner(q){var old=document.getElementById('patientTurnBanner');if(q.status!=='called'||q.acknowledged){if(old)old.remove();return}if(old)return;var node=document.createElement('aside');node.id='patientTurnBanner';node.className='queue-turn-banner persistent';node.setAttribute('role','alert');var text=document.createElement('strong');text.textContent="It's your turn. Please proceed to the clinic.";var ack=document.createElement('button');ack.type='button';ack.className='btn btn-light btn-sm';ack.textContent='Acknowledge';ack.onclick=function(){request(endpoint(card.dataset.ackTemplate,q.id)).then(poll).catch(showError)};var view=document.createElement('a');view.href='#patientLiveQueueCard';view.className='btn btn-outline-light btn-sm';view.textContent='View Queue';node.append(text,ack,view);document.body.appendChild(node)}
 function showError(e){window.alert(e.message||'Unable to update queue.')}
 function render(q){current=q;if(!q){copy.innerHTML='<strong>Queue Status</strong><small>No active queue number</small>';controls.hidden=true;banner({status:null});return}controls.hidden=!['waiting','called'].includes(q.status);
 var type=q.type.charAt(0).toUpperCase()+q.type.slice(1);
 var status={waiting:'Waiting',called:'Called',serving:'In service'}[q.status] || q.status;
 var presence={waiting_inside:'Waiting inside',temporarily_away:'Outside temporarily',returning:'Returning',present:'Present'}[q.presence_status];
 var updated=new Date(q.updated_at).toLocaleTimeString('en-PH',{timeZone:'Asia/Manila',hour:'numeric',minute:'2-digit'});
 copy.innerHTML='<strong>'+type+' Queue</strong><b class="patient-queue-ticket">'+q.ticket+'</b><small>Now serving: '+(q.now_serving||'No patient currently in service')+'</small><b>'+status+(q.is_next?" · You're next in this queue":'')+'</b><small>Presence: '+(presence||'Not recorded')+'</small><small>Updated '+updated+' Philippine time</small>';
 controls.querySelectorAll('[data-presence]').forEach(function(button){
   var selected=button.dataset.presence===q.presence_status;
   button.classList.toggle('active',selected);
   button.setAttribute('aria-pressed',String(selected));
 });
 banner(q)}
 function poll(){if(document.hidden)return;fetch(card.dataset.queueUrl,{cache:'no-store',credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}}).then(function(r){if(!r.ok)throw new Error();return r.json()}).then(function(d){render(d.queue)}).catch(function(){})}
 controls.addEventListener('click',function(e){var b=e.target.closest('[data-presence]');if(!b||!current)return;b.disabled=true;request(endpoint(card.dataset.presenceTemplate,current.id),{presence_status:b.dataset.presence}).then(poll).catch(showError).then(function(){b.disabled=false})});
 poll();window.setInterval(poll,{{ config('clinic_queue.patient_poll_seconds',20)*1000 }});document.addEventListener('visibilitychange',function(){if(!document.hidden)poll()});
})();
</script>
@endpush
