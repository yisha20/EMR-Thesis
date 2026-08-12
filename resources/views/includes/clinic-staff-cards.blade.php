<style>
.clinic-id-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}.clinic-id-card{overflow:hidden;min-width:0;border:1px solid #b9d9eb;border-radius:15px;background:#fff;box-shadow:0 5px 16px rgba(25,82,115,.09)}.clinic-id-card::before{content:"";display:block;height:8px;background:linear-gradient(90deg,#238ebf,#61badb)}.clinic-id-header{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;border-bottom:1px solid #dbeaf2}.clinic-id-brand{display:flex;align-items:center;gap:9px;min-width:0;color:#174c6b;font-size:11px;font-weight:800;letter-spacing:.04em;text-transform:uppercase}.clinic-id-brand img{width:30px;height:30px;flex:none;object-fit:contain}.clinic-id-status{display:inline-flex;align-items:center;gap:5px;flex:none;padding:5px 9px;border-radius:99px;background:#def5e9;color:#087249;font-size:10px;font-weight:800}.clinic-id-status::before{content:"";width:6px;height:6px;border-radius:50%;background:#18a76c}.clinic-id-body{display:grid;grid-template-columns:82px minmax(0,1fr);gap:16px;align-items:center;min-height:138px;padding:20px 17px}.clinic-id-photo{width:82px;height:96px;display:flex;align-items:center;justify-content:center;border:1px solid #b9d9eb;border-radius:10px;background:linear-gradient(145deg,#e8f5fb,#c9e6f3);color:#247da6;font-size:29px;font-weight:800}.clinic-id-copy{min-width:0}.clinic-id-copy small{display:block;margin-bottom:5px;color:#6d91a7;font-size:10px;font-weight:800;letter-spacing:.08em;text-transform:uppercase}.clinic-id-copy h2{overflow-wrap:anywhere;margin:0 0 6px;color:#123b56;font-size:18px;font-weight:800;line-height:1.25}.clinic-id-copy p{margin:0;color:#3983aa;font-size:13px;font-weight:700;line-height:1.35}@media(max-width:1100px){.clinic-id-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:650px){.clinic-id-grid{grid-template-columns:1fr}.clinic-id-body{grid-template-columns:72px minmax(0,1fr)}.clinic-id-photo{width:72px;height:86px}.clinic-id-copy h2{font-size:16px}}
</style>

<div class="clinic-id-grid">
    @forelse($clinicStaff as $staff)
        @php
            $initials = collect(preg_split('/\s+/', $staff['name']))->filter()
                ->reject(function ($part) { return strlen($part) <= 2 && substr($part, -1) === '.'; })
                ->map(function ($part) { return strtoupper(substr($part, 0, 1)); })->take(2)->implode('');
        @endphp
        <article class="clinic-id-card">
            <header class="clinic-id-header">
                <span class="clinic-id-brand"><img src="{{ asset('img/msu-iit-logo.png') }}" alt=""> MSU-IIT Clinic</span>
                <span class="clinic-id-status">Available</span>
            </header>
            <div class="clinic-id-body">
                <div class="clinic-id-photo" aria-hidden="true">{{ $initials }}</div>
                <div class="clinic-id-copy"><small>Clinic Personnel</small><h2>{{ $staff['name'] }}</h2><p>{{ $staff['role'] }}</p></div>
            </div>
        </article>
    @empty
        @include('includes.empty-state', ['title' => 'No clinic staff are listed at the moment.', 'icon' => 'fa-user-md'])
    @endforelse
</div>
