<?php

namespace App\Http\Controllers;

use App\HealthAssessment;
use App\Models\ActivityLog;
use App\Patient;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class HealthAssessmentController extends Controller
{
    const MEDICAL_CONDITIONS = ['Allergies','Amoebiasis','Anemia','Arthritis','Back and joint pains','Previous fracture','Asthma','Chest pains','Chicken pox','Diabetes mellitus','Epilepsy','Eye or ear problem','Gallbladder stone','Goiter','Gout','Hemorrhoids','Hepatitis A/B/C','Hyperacidity or ulcer','Hypertension','Kidney or bladder stones','Loss of consciousness','Measles','Mumps','Pneumonia','Prostate problems','Seizure','Sinusitis or allergic rhinitis','Skin disorders','STI/HIV','Stroke','Surgery or injury','Thyroid problems','Tonsillitis','Tuberculosis','Urinary tract infection','Other'];
    const FAMILY_CONDITIONS = ['High blood pressure','Tuberculosis','Heart disease','Asthma','Diabetes','Allergies','Cancer','Other hereditary disease'];
    const EXAMINATION_SYSTEMS = ['skin','head','eyes','ears','nose','mouth','neck','chest','lungs','heart','abdomen','back','genitourinary_system','extremities','neurologic','endocrine','other'];

    public function edit(Request $request)
    {
        $account = $request->user()->patientAccount;
        abort_unless($account, 403);
        $assessment = $account->latestAssessment()->with(['medicalHistories','familyHistories','medications'])->first();
        return view('patient.assessments.form', ['account'=>$account, 'assessment'=>$assessment, 'medicalConditions'=>self::MEDICAL_CONDITIONS, 'familyConditions'=>self::FAMILY_CONDITIONS]);
    }

    public function show(Request $request, HealthAssessment $assessment)
    {
        abort_unless(in_array(optional($request->user()->role)->name, ['Administrator','Nurse','Doctor','Staff'], true), 403);
        $assessment->load(['account.user','account.dependents','medicalHistories','familyHistories','medications','nursingInterventions']);
        return view('patient.assessments.show', compact('assessment'));
    }

    public function clinicalEdit(Request $request, HealthAssessment $assessment)
    {
        $role=optional($request->user()->role)->name; abort_unless(in_array($role,['Nurse','Doctor'],true),403);
        $assessment->load('nursingInterventions');
        return view('patient.assessments.clinical-edit',['assessment'=>$assessment,'systems'=>self::EXAMINATION_SYSTEMS,'role'=>$role]);
    }

    public function clinicalUpdate(Request $request, HealthAssessment $assessment)
    {
        $role=optional($request->user()->role)->name; abort_unless(in_array($role,['Nurse','Doctor'],true),403);
        $data=$request->validate([
            'physical_examination'=>'nullable|array','vital_signs'=>'nullable|array','clinical_assessment'=>'nullable|array',
            'clinical_assessment.fitness'=>'nullable|in:physically_fit,not_physically_fit',
            'clinical_assessment.fitness_remarks'=>'nullable|string|max:2000',
            'clinical_assessment.time'=>'nullable|date_format:H:i',
            'interventions'=>'nullable|array','interventions.*.intervention'=>'nullable|string|max:1000',
            'interventions.*.intervention_date'=>'nullable|date','interventions.*.intervention_time'=>'nullable|date_format:H:i',
            'interventions.*.notes'=>'nullable|string|max:2000','complete_assessment'=>'nullable|boolean'
        ]);
        DB::transaction(function()use($request,$assessment,$role,$data){$a=HealthAssessment::whereKey($assessment->id)->lockForUpdate()->firstOrFail();$before=['physical_examination'=>$a->physical_examination,'vital_signs'=>$a->vital_signs,'clinical_assessment'=>$a->clinical_assessment];$updates=['clinical_assessment'=>$data['clinical_assessment']??[],'reviewed_by'=>$request->user()->id,'reviewed_at'=>now(),'status'=>$request->boolean('complete_assessment')?'clinically_completed':'under_review'];if($role==='Nurse'){$updates+=['physical_examination'=>$data['physical_examination']??[],'vital_signs'=>$data['vital_signs']??[]];}$a->fill($updates);if($request->boolean('complete_assessment')){$a->clinically_completed_by=$request->user()->id;$a->clinically_completed_at=now();}$a->save();if($role==='Nurse'){foreach($data['interventions']??[] as $item){if(!empty($item['intervention']))$a->nursingInterventions()->create($item+['intervention_date'=>$item['intervention_date']??now()->toDateString(),'intervention_time'=>$item['intervention_time']??now()->format('H:i'),'performed_by'=>$request->user()->id]);}}$a->account()->update(['health_assessment_status'=>$a->status,'health_assessment_completed_at'=>$request->boolean('complete_assessment')?now():null]);DB::table('health_assessment_audits')->insert(['health_assessment_id'=>$a->id,'patient_id'=>$a->patient_id,'changed_by'=>$request->user()->id,'role'=>$role,'sections_changed'=>json_encode($role==='Nurse'?['physical_examination','vital_signs','nursing_interventions','clinical_assessment']:['clinical_assessment']),'previous_values'=>json_encode($before),'new_values'=>json_encode(['physical_examination'=>$a->physical_examination,'vital_signs'=>$a->vital_signs,'clinical_assessment'=>$a->clinical_assessment]),'created_at'=>now(),'updated_at'=>now()]);ActivityLog::create(['user_id'=>$request->user()->id,'action'=>'Health assessment clinical record updated','description'=>'Assessment #'.$a->id.' updated by '.$role.'; clinical content omitted.']);});
        return redirect()->route('patient.assessment.staff',$assessment)->with('success','Health Assessment clinical record updated.');
    }

    public function save(Request $request)
    {
        return $this->persist($request, false);
    }

    public function submit(Request $request)
    {
        return $this->persist($request, true);
    }

    private function persist(Request $request, $submit)
    {
        $account = $request->user()->patientAccount;
        abort_unless($account, 403);
        $required = $submit ? 'required' : 'nullable';
        $photoRequired = $submit && ! $request->user()->avatar ? 'required' : 'nullable';
        $rules = [
            'formal_photo'=>$photoRequired.'|image|mimes:jpg,jpeg,png|max:4096',
            'opd_number'=>'nullable|string|max:50','examination_date'=>$required.'|date',
            'college_department'=>$required.'|string|max:255','last_name'=>$required.'|string|max:100',
            'first_name'=>$required.'|string|max:100','middle_name'=>'nullable|string|max:100','suffix'=>'nullable|string|max:20',
            'home_address'=>$required.'|string|max:500','present_address'=>$required.'|string|max:500',
            'sex'=>$required.'|string|max:30',
            'civil_status'=>$required.'|string|max:50','mobile_number'=>$required.'|string|max:50','email'=>$required.'|email',
            'medical_conditions'=>'array','medical_conditions.*'=>'in:'.implode(',', self::MEDICAL_CONDITIONS),
            'medical_details'=>'array','other_medical_condition'=>'nullable|string|max:500',
            'family_conditions'=>'array','family_conditions.*'=>'in:'.implode(',', self::FAMILY_CONDITIONS),
            'family_details'=>'array','other_family_condition'=>'nullable|string|max:255',
            'smoking_status'=>$required.'|in:Never,Current smoker,Former smoker',
            'smoking_packs'=>($submit ? 'required_if:smoking_status,Current smoker' : 'nullable').'|numeric|min:0|max:100',
            'drinks_alcohol'=>$required.'|in:No,Yes',
            'alcohol_frequency'=>'nullable|required_if:drinks_alcohol,Yes|in:Occasional,Seldom',
            'takes_medications'=>$required.'|in:No,Yes',
            'medications'=>'array','medications.*'=>'nullable|string|max:255',
            'last_menstrual_period'=>'nullable|date','menstrual_pattern'=>'nullable|in:Regular,Irregular,Prefer not to answer',
        ];
        $data = $request->validate($rules);
        if ($submit && in_array('Other', $data['medical_conditions'] ?? [], true)) {
            $request->validate(['other_medical_condition'=>'required|string|max:500']);
        }
        if ($submit && in_array('Other hereditary disease', $data['family_conditions'] ?? [], true)) {
            $request->validate(['other_family_condition'=>'required|string|max:255']);
        }
        if ($submit && ($data['takes_medications'] ?? 'No') === 'Yes'
            && empty(array_filter($data['medications'] ?? []))) {
            $request->validate(['medications.0'=>'required|string|max:255']);
        }

        $photoUrl = null;
        if ($request->hasFile('formal_photo') && $request->file('formal_photo')->isValid()) {
            $photoPath = Storage::disk('public')->putFile('avatars', $request->file('formal_photo'), 'public');
            $photoUrl = Storage::disk('public')->url($photoPath);
        }

        DB::transaction(function () use ($request, $account, $data, $submit, $photoUrl) {
            $account = $account->newQuery()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            $assessment = $account->latestAssessment()->first();
            if (! $assessment || in_array($assessment->status, ['patient_submitted','under_review','clinically_completed'], true)) {
                $assessment = new HealthAssessment(['version'=>($assessment ? $assessment->version + 1 : 1)]);
                $assessment->patient_account_id = $account->id;
            }
            $birthdateValue=optional($request->user()->birthdate)->format('Y-m-d') ?: optional($request->user()->student)->birth_date;
            $birthDate = $birthdateValue ? new \DateTime($birthdateValue) : null;
            $personal = collect($data)->only(['opd_number','examination_date','college_department','last_name','first_name','middle_name','suffix','home_address','present_address','sex','civil_status','mobile_number','email'])->all();
            $personal['birth_date']=$birthdateValue;
            $personal['age'] = $birthDate ? $birthDate->diff(new \DateTime('today'))->y : null;
            $assessment->fill([
                'patient_id'=>$account->patient_id, 'patient_type'=>$account->patient_type,
                'status'=>$submit ? 'patient_submitted' : 'draft',
                'submitted_at'=>$submit ? now() : null, 'personal_information'=>$personal,
                'womens_health'=>collect($data)->only(['last_menstrual_period','menstrual_pattern'])->all(),
                'social_history'=>array_merge(collect($data)->only(['smoking_status','smoking_packs','drinks_alcohol','alcohol_frequency','takes_medications'])->all(),['smoking_packs'=>($data['smoking_status']??'Never')==='Current smoker'?($data['smoking_packs']??0):0]),
            ])->save();

            $assessment->medicalHistories()->delete();
            foreach ($data['medical_conditions'] ?? [] as $condition) {
                $details = $data['medical_details'][$condition] ?? [];
                $assessment->medicalHistories()->create([
                    'condition'=>$condition === 'Other' ? 'Other: '.$data['other_medical_condition'] : $condition,
                    'diagnosis_date'=>$details['diagnosis_date'] ?? null,'current_status'=>$details['current_status'] ?? null,
                    'medication'=>$details['medication'] ?? null,'notes'=>$details['notes'] ?? null,
                ]);
            }
            $assessment->familyHistories()->delete();
            foreach ($data['family_conditions'] ?? [] as $condition) {
                $details = $data['family_details'][$condition] ?? [];
                $assessment->familyHistories()->create([
                    'condition'=>$condition,
                    'relationship'=>$details['relationship'] ?? null,
                    'details'=>$condition === 'Other hereditary disease'
                        ? ($data['other_family_condition'] ?? null)
                        : ($details['details'] ?? null),
                ]);
            }
            $assessment->medications()->delete();
            foreach (array_filter($data['medications'] ?? []) as $order=>$medication) {
                $assessment->medications()->create(['medication'=>$medication,'display_order'=>$order]);
            }
            if ($submit && ! $account->patient_id) {
                if (Patient::withTrashed()->where('id_number', $account->identifier)->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'identity' => 'A clinic profile already uses this ID. Contact clinic staff to reconcile the existing profile with this account.',
                    ]);
                }

                $patient = Patient::create([
                    'id_number'=>$account->identifier,'first_name'=>$personal['first_name'],'middle_name'=>$personal['middle_name'] ?? null,
                    'last_name'=>$personal['last_name'],'gender'=>$personal['sex'],'phone_number'=>$personal['mobile_number'],
                    'college_department'=>$personal['college_department'],'type'=>$account->type_label,'status'=>'Active',
                    'home_address'=>$personal['home_address'],'present_address'=>$personal['present_address'],'age'=>$personal['age'],
                    'birthdate'=>$personal['birth_date'],'avatar'=>$photoUrl ?: $request->user()->avatar,
                    'email'=>$personal['email'],'civil_status'=>$personal['civil_status'],
                    'added_by'=>$request->user()->id,
                ]);
                $account->patient_id = $patient->id;
                $assessment->patient_id = $patient->id;
                $assessment->save();
            }
            if ($photoUrl) {
                $request->user()->update(['avatar'=>$photoUrl]);
                if ($account->patient_id) {
                    Patient::whereKey($account->patient_id)->update(['avatar'=>$photoUrl]);
                }
            }
            $account->update(['health_assessment_status'=>$assessment->status,'health_assessment_completed_at'=>$submit ? now() : null]);
            ActivityLog::create(['user_id'=>$request->user()->id,'action'=>$submit ? 'Health assessment submitted' : 'Health assessment draft saved','description'=>'Assessment #'.$assessment->id.'; clinical content omitted.']);
        });
        return redirect()->route($submit ? 'student.dashboard' : 'patient.assessment.edit')->with('success', $submit ? 'Health assessment submitted.' : 'Draft saved.');
    }

    public function pdf(Request $request, HealthAssessment $assessment)
    {
        $account = optional($request->user())->patientAccount;
        $role = optional(optional($request->user())->role)->name;
        $owns = $account && ($assessment->patient_account_id === $account->id || $account->dependents()->where('patient_account_id', $assessment->patient_account_id)->exists());
        abort_unless($owns || in_array($role, ['Administrator','Nurse','Doctor','Staff'], true), 403);
        $assessment->load(['account.user','account.sponsor.user','account.dependents','medicalHistories','familyHistories','medications','nursingInterventions']);
        ActivityLog::create(['user_id'=>$request->user()->id,'action'=>'Health assessment PDF downloaded','description'=>'Assessment #'.$assessment->id]);
        $logoPath = public_path('img/msu-iit-logo-print.jpg');
        $logoData = is_file($logoPath)
            ? 'data:image/jpeg;base64,'.base64_encode(file_get_contents($logoPath))
            : null;
        return Pdf::loadView('patient.assessments.pdf', compact('assessment', 'logoData'))->setPaper('a4')->download('health-assessment-'.$assessment->id.'.pdf');
    }
}
