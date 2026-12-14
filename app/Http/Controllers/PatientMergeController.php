<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Patient;
use App\PatientAccount;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PatientMergeController extends Controller
{
    public function create(Patient $patient)
    {
        if ($patient->profile_status === 'merged') {
            $targetId = DB::table('patient_merge_logs')->where('source_patient_id', $patient->id)
                ->latest('id')->value('target_patient_id');
            if ($targetId && Patient::whereKey($targetId)->exists()) {
                return redirect()->route('patients.show', $targetId)
                    ->with('success', 'This provisional record is already linked to the patient shown below.');
            }
        }

        abort_unless($patient->profile_status === 'provisional', 422);

        return $this->identificationView($patient);
    }

    public function search(Request $request, Patient $patient)
    {
        abort_unless($patient->isUnidentifiedEmergency(), 422);
        $validation = Validator::make($request->all(), ['student_id' => 'required|string|max:80']);
        if ($validation->fails()) {
            return redirect()->route('patient-merges.create', $patient)->withErrors($validation);
        }
        $identifier = trim($validation->validated()['student_id']);
        $matches = $this->studentMatches($identifier);
        $target = $matches->count() === 1 ? $matches->first() : null;
        $accounts = $matches->isEmpty() ? $this->studentAccounts($identifier)->with('user')->limit(2)->get() : collect();
        $accountStatus = $this->studentAccountStatus($accounts);
        $pendingAccount = $accountStatus === 'pending' && $request->user()->role->name === 'Administrator'
            ? $accounts->first() : null;
        $confirmation = $target ? Crypt::encrypt([
            'source' => $patient->id,
            'target' => $target->id,
            'identifier' => $identifier,
            'actor' => $request->user()->id,
            'expires' => now()->addMinutes(15)->timestamp,
        ]) : null;

        return $this->identificationView($patient, compact('identifier', 'target', 'matches', 'accountStatus', 'pendingAccount', 'confirmation'));
    }

    public function verifyStudentAccount(Request $request, Patient $patient, PatientAccount $account)
    {
        $data = $request->validate([
            'official_id' => 'required|string|max:80',
            'university_id_checked' => 'accepted',
        ]);
        $identifier = trim($data['official_id']);

        DB::transaction(function () use ($request, $patient, $account, $identifier) {
            $source = Patient::whereKey($patient->id)->lockForUpdate()->firstOrFail();
            abort_unless($source->isUnidentifiedEmergency(), 422, 'This emergency record is already identified.');

            $matches = $this->studentAccounts($identifier)->orderBy('id')->limit(2)->lockForUpdate()->get();
            $match = $matches->first();
            abort_unless($matches->count() === 1 && $match->id === $account->id
                && $match->verification_status === 'pending_verification', 422,
                'The official ID did not match exactly one pending student account.');

            $user = $match->user()->lockForUpdate()->first();
            abort_unless($user && $user->status === 'Active'
                && strcasecmp(trim((string) optional($user->student)->student_id_number), $identifier) === 0,
                422, 'The student registration and portal account must agree before verification.');

            $match->update(['verification_status' => 'verified']);
            ActivityLog::create([
                'user_id' => $request->user()->id,
                'action' => 'Student account identity verified',
                'description' => 'Portal account #'.$match->id.' verified against official university ID during emergency reconciliation.',
            ]);
        }, 3);

        return redirect()->route('patient-merges.create', $patient)
            ->with('success', 'Student account verified. Search again to check permanent profile eligibility and confirm the emergency link.');
    }

    public function store(Request $request, Patient $patient)
    {
        $proof = null;
        abort_unless($patient->profile_status === 'provisional', 422, 'This record is no longer eligible for linking.');
        $identifying = $patient->isUnidentifiedEmergency();
        if ($identifying) {
            $validation = Validator::make($request->all(), [
                'confirmation' => 'required|string|max:4096',
                'identity_confirmed' => 'accepted',
            ]);
            if ($validation->fails()) {
                return redirect()->route('patient-merges.create', $patient)->withErrors($validation);
            }
            $data = $validation->validated();

            try {
                $proof = Crypt::decrypt($data['confirmation']);
            } catch (DecryptException $exception) {
                abort(422, 'Search again before confirming the identity.');
            }

            abort_unless($proof['source'] === $patient->id
                && $proof['actor'] === $request->user()->id
                && $proof['expires'] >= now()->timestamp, 422, 'Search again before confirming the identity.');
            $data = ['target_patient_id' => $proof['target'], 'matching_evidence' => 'id_number', 'notes' => null];
        } else {
            $data = $request->validate([
                'target_patient_id' => 'required|integer|exists:patients,id',
                'matching_evidence' => 'required|in:id_number,birth_date_and_contact,staff_verified_documents',
                'notes' => 'required|string|max:2000',
            ]);
        }

        abort_if($patient->id === (int) $data['target_patient_id'], 422, 'Choose a different patient record.');

        $encounterId = DB::transaction(function () use ($request, $patient, $data, $identifying, $proof) {
            $locked = Patient::whereIn('id', [$patient->id, $data['target_patient_id']])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $locked->get($patient->id);
            $target = $locked->get($data['target_patient_id']);

            abort_unless($source && $source->profile_status === 'provisional', 422, 'This record is no longer eligible for linking.');
            abort_unless($target && $target->profile_status === 'verified' && $target->status === 'Active', 422, 'The target must be an active verified patient.');
            abort_if($source->patientAccount()->exists(), 422, 'The source has a portal account and requires record reconciliation.');

            if ($identifying) {
                $account = $target->patientAccount()->lockForUpdate()->first();
                if ($account) {
                    $accountUser = $account->user()->lockForUpdate()->first();
                    abort_unless($accountUser && $accountUser->status === 'Active'
                        && $account->patient_type === 'student' && $account->verification_status === 'verified'
                        && strcasecmp(trim($account->student_id_number ?? ''), $proof['identifier']) === 0,
                        422, 'The verified match changed. Search again before linking.');
                }
                abort_if(DB::table('health_assessments')->where('patient_id', $source->id)
                    ->where('patient_account_id', '<>', $account ? $account->id : 0)->exists(),
                    422, 'The source has an assessment under a different account. Review the records before linking.');
                $matches = $this->studentMatches($proof['identifier'], true);
                abort_unless($source->isUnidentifiedEmergency() && $matches->count() === 1
                    && $matches->first()->id === $target->id, 422, 'The verified match changed. Search again before linking.');
            } else {
                abort_if($source->isUnidentifiedEmergency(), 422, 'Use the student ID search to identify this patient.');
            }

            $encounterId = $source->emergencyEncounters()->latest('id')->value('id');
            $counts = [];
            foreach (['medical_records', 'student_complaints', 'consultations', 'dental_referrals',
                'emergency_encounters', 'medical_certificates', 'prescriptions',
                'counter_services', 'perform_services', 'health_assessments', 'health_assessment_audits'] as $table) {
                $counts[$table] = DB::table($table)->where('patient_id', $source->id)->update(['patient_id' => $target->id]);
            }
            $counts['notifications'] = DB::table('notifications')->where('related_patient_id', $source->id)
                ->update(['related_patient_id' => $target->id]);

            DB::table('patient_merge_logs')->insert([
                'source_patient_id' => $source->id,
                'target_patient_id' => $target->id,
                'merged_by' => $request->user()->id,
                'matching_evidence' => $data['matching_evidence'],
                'moved_counts' => json_encode($counts),
                'notes' => $data['notes'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $source->update(['profile_status' => 'merged', 'status' => 'Inactive', 'updated_by' => $request->user()->id]);
            ActivityLog::create([
                'user_id' => $request->user()->id,
                'action' => $identifying ? 'Emergency patient identified' : 'Provisional patient reconciled',
                'description' => 'Source record #'.$source->id
                    .($source->temporary_identifier ? ' ('.$source->temporary_identifier.')' : '')
                    .'; target record #'.$target->id
                    .($encounterId ? '; encounter #'.$encounterId : '')
                    .'; provisional to merged; successful.',
            ]);

            return $encounterId;
        }, 3);

        if ($identifying && $encounterId) {
            return redirect()->route('emergency-intakes.show', $encounterId)->with(
                'success',
                'Emergency patient successfully identified and linked to the existing patient record. All previously recorded emergency information has been preserved.'
            );
        }

        return redirect()->route('patients.show', $data['target_patient_id'])
            ->with('success', 'Provisional record merged; all clinical history was retained.');
    }

    private function identificationView(Patient $patient, array $data = [])
    {
        $encounterId = $patient->isUnidentifiedEmergency()
            ? $patient->emergencyEncounters()->latest('id')->value('id')
            : null;
        $cancelUrl = $encounterId ? route('emergency-intakes.show', $encounterId) : route('patients.show', $patient);

        return response()->view('emergency.merge', $data + compact('patient', 'cancelUrl'))
            ->header('Cache-Control', 'no-store');
    }

    private function studentAccountStatus(\Illuminate\Support\Collection $accounts): ?string
    {
        if ($accounts->isEmpty()) {
            return null;
        }
        if ($accounts->count() > 1) {
            return 'ambiguous';
        }

        $account = $accounts->first();
        if (optional($account->user)->status !== 'Active') {
            return 'unavailable';
        }
        if ($account->verification_status === 'pending_verification') {
            return 'pending';
        }
        if ($account->verification_status !== 'verified' || $account->patient_id) {
            return 'unavailable';
        }

        return 'missing_profile';
    }

    private function studentAccounts(string $identifier)
    {
        return PatientAccount::where('patient_type', 'student')
            ->whereRaw('TRIM(student_id_number) = ?', [$identifier]);
    }

    private function studentMatches(string $identifier, bool $lock = false)
    {
        if ($this->studentAccounts($identifier)->limit(2)->pluck('id')->count() > 1) {
            return collect();
        }

        $query = Patient::where('profile_status', 'verified')->where('status', 'Active')
            ->where(function ($query) use ($identifier) {
                $query->where(function ($legacy) use ($identifier) {
                    $legacy->where('type', 'Student')->whereRaw('TRIM(id_number) = ?', [$identifier])->doesntHave('patientAccount')
                        ->whereNotExists(function ($accounts) use ($identifier) {
                            $accounts->selectRaw('1')->from('patient_accounts')
                                ->where('patient_type', 'student')->whereRaw('TRIM(student_id_number) = ?', [$identifier]);
                        });
                })->orWhereHas('patientAccount', function ($account) use ($identifier) {
                    $account->where('patient_type', 'student')->whereRaw('TRIM(student_id_number) = ?', [$identifier])
                        ->where('verification_status', 'verified')
                        ->whereHas('user', function ($user) {
                            $user->where('status', 'Active');
                        });
                });
            })->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->limit(2)->get();
    }
}
