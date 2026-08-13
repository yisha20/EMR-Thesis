<?php

namespace App\Http\Controllers;

use App\Helpers\ActivityLogger;
use App\Role;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use App\Models\ActivityLog;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\ArchiveWorkflowService;

class UserController extends Controller
{
    /**
     * Display active users.
     */
    public function index(Request $request)
    {
        $users = User::with(['role','patientAccount'])->whereNull('deleted_at')
            ->when($request->filled('role'), function ($query) use ($request) {
                $query->whereHas('role', function ($role) use ($request) { $role->where('name',$request->role); });
            })->when($request->filled('account_type'), function ($query) use ($request) {
                $query->whereHas('patientAccount', function ($account) use ($request) { $account->where('patient_type',$request->account_type); });
            })->when($request->filled('status'), function ($query) use ($request) {
                $query->where('status',$request->status);
            })->get();
        return view('users.index', compact('users'));
    }

    public function updateAccountType(Request $request, User $user)
    {
        $data=$request->validate(['patient_type'=>'required|in:student,faculty,dependent']);
        abort_unless($user->patientAccount,422,'This user has no patient account.');
        $old=$user->patientAccount->patient_type;
        $user->patientAccount->update(['patient_type'=>$data['patient_type']]);
        ActivityLog::create(['user_id'=>$request->user()->id,'action'=>'Patient account type changed',
            'description'=>'User #'.$user->id.' changed from '.$old.' to '.$data['patient_type'].'.']);
        return redirect()->back()->with('success','Account type updated.');
    }

    public function assistedPasswordReset(Request $request, User $user)
    {
        abort_if($user->isPatientPortalUser() || ! $user->role || $user->role->name === 'Administrator', 422,
            'Admin-assisted temporary passwords are available only for staff accounts.');

        $temporaryPassword = Str::random(20);
        $user->forceFill([
            'password' => Hash::make($temporaryPassword),
            'must_change_password' => true,
            'first_login' => true,
            'remember_token' => null,
            'temporary_password_expires_at' => now()->addMinutes((int) config('auth.temporary_password_expire', 60)),
        ])->save();
        if (Schema::hasTable(config('session.table', 'sessions'))) {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'action' => 'Admin-assisted staff password reset',
            'description' => 'Temporary credential issued for staff user #' . $user->id
                . '; forced-change state activated and persistent login revoked.',
        ]);

        return back()
            ->with('success', 'Temporary credential generated. Share it using the clinic-approved verified channel.')
            ->with('temporary_password', $temporaryPassword);
    }

    /**
     * Display archived users.
     */
    public function archive()
    {
        $users = User::with('role')
            ->onlyTrashed()
            ->get();

        return view('users.archive', compact('users'));
    }

    /**
     * Show the form for creating a new user.
     */
    public function create()
    {
        $roles = Role::all();
        return view('users.create', compact('roles'));
    }

    /**
     * Store a newly created user.
     */
    public function store(Request $request)
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $imagePath = null;
        $selectedRole = Role::find($request->role_id);
        $roleName = $selectedRole ? strtolower($selectedRole->name) : '';
        $requiresLicense = in_array($roleName, ['doctor', 'nurse'], true);

        if ($request->hasFile('avatar') && $request->file('avatar')->isValid()) {
            $request->validate([
                'avatar' => 'image|max:2048|mimes:jpg,jpeg,png',
            ]);

            $avatar = $request->file('avatar');
            $storage = Storage::disk('public');
            $filePath = $storage->putFile('avatars', new File($avatar), 'public');
            $imagePath = Storage::url($filePath);
        }

        $request->validate([
            'first_name' => 'required',
            'middle_name' => 'required',
            'last_name' => 'required',
            'username' => 'required|string|max:255|unique:users,username',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'civil_status' => 'required',
            'age' => 'required',
            'birthdate' => 'required',
            'present_address' => 'required',
            'gender' => 'required',
            'role_id' => 'required|exists:roles,id',
            'phone_number' => 'required',
            'license_number' => $requiresLicense ? 'required' : 'nullable',
        ]);

        $user = User::create([
            'role_id' => $request->role_id,
            'avatar' => $imagePath,
            'email' => $request->email,
            'username' => $request->username,
            'password' => bcrypt($request->password),
            'first_name' => $request->first_name,
            'middle_name' => $request->middle_name,
            'last_name' => $request->last_name,
            'gender' => $request->gender,
            'civil_status' => $request->civil_status,
            'age' => $request->age,
            'birthdate' => $request->birthdate,
            'present_address' => $request->present_address,
            'home_address' => $request->home_address,
            'phone_number' => $request->phone_number,
            'license_number' => $request->license_number,
        ]);

        ActivityLogger::log('added user (' . $user->fullName() . ')');

        return redirect()->back()->with('success', 'A user has been successfully added.');
    }

    /**
     * Show a specific user.
     */
    public function show(User $user)
    {
        return view('users.show')->with('user', $user);
    }

    /**
     * Edit user details.
     */
    public function edit($id)
    {
        $user = User::findOrFail($id);
        return view('users.edit', compact('user'));
    }

    /**
     * Search active users.
     */
    public function search()
    {
        $data = request()->validate([
            'search' => 'required',
        ]);

        $users = User::where(function ($query) use ($data) {
            $query->where('first_name', 'LIKE', '%' . $data['search'] . '%')
                ->orWhere('middle_name', 'LIKE', '%' . $data['search'] . '%')
                ->orWhere('last_name', 'LIKE', '%' . $data['search'] . '%')
                ->orWhere('username', 'LIKE', '%' . $data['search'] . '%')
                ->orWhere('email', 'LIKE', '%' . $data['search'] . '%')
                ->orWhere('gender', 'LIKE', '%' . $data['search'] . '%')
                ->orWhere('phone_number', 'LIKE', '%' . $data['search'] . '%')
                ->orWhere('civil_status', 'LIKE', '%' . $data['search'] . '%')
                ->orWhere('home_address', 'LIKE', '%' . $data['search'] . '%')
                ->orWhere('present_address', 'LIKE', '%' . $data['search'] . '%')
                ->orWhere('age', 'LIKE', '%' . $data['search'] . '%')
                ->orWhere('birthdate', 'LIKE', '%' . $data['search'] . '%');
        })->paginate(20);

        return view('users.search', ['users' => $users]);
    }

    /**
     * Search archived users.
     */
    public function archive_search()
    {
        $data = request()->validate([
            'search' => 'required',
        ]);

        $users = User::onlyTrashed()
            ->where(function ($query) use ($data) {
                $query->where('first_name', 'LIKE', '%' . $data['search'] . '%')
                    ->orWhere('middle_name', 'LIKE', '%' . $data['search'] . '%')
                    ->orWhere('last_name', 'LIKE', '%' . $data['search'] . '%')
                    ->orWhere('username', 'LIKE', '%' . $data['search'] . '%')
                    ->orWhere('email', 'LIKE', '%' . $data['search'] . '%')
                    ->orWhere('gender', 'LIKE', '%' . $data['search'] . '%')
                    ->orWhere('phone_number', 'LIKE', '%' . $data['search'] . '%')
                    ->orWhere('civil_status', 'LIKE', '%' . $data['search'] . '%')
                    ->orWhere('home_address', 'LIKE', '%' . $data['search'] . '%')
                    ->orWhere('present_address', 'LIKE', '%' . $data['search'] . '%')
                    ->orWhere('age', 'LIKE', '%' . $data['search'] . '%')
                    ->orWhere('birthdate', 'LIKE', '%' . $data['search'] . '%');
            })->paginate(20);

        return view('users.archive_search', ['users' => $users]);
    }

    /**
     * Update a user.
     */
    public function update(Request $request, $id)
    {
        $user = User::with('student')->findOrFail($id);
        $selectedRole = Role::find($request->role_id);
        $roleName = $selectedRole ? strtolower($selectedRole->name) : '';
        $requiresLicense = in_array($roleName, ['doctor', 'nurse'], true);
        $isStudent = $roleName === 'student';
        $studentRecordId = $user->student ? $user->student->id : null;

        $validated = $request->validate([
            'first_name' => 'required',
            'middle_name' => 'required',
            'last_name' => 'required',
            'username' => ['required', 'string', 'max:255', Rule::unique('users', 'username')->ignore($id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
            'password' => 'nullable|string|min:8|confirmed',
            'gender' => 'required',
            'civil_status' => 'required',
            'age' => 'required',
            'birthdate' => 'required',
            'present_address' => 'required',
            'role_id' => 'required|exists:roles,id',
            'phone_number' => 'required',
            'license_number' => $requiresLicense ? 'required' : 'nullable',
            'student_id_number' => $isStudent
                ? ['required', 'string', 'max:255', Rule::unique('students', 'student_id_number')->ignore($studentRecordId)]
                : 'nullable',
            'college_department' => $isStudent
                ? ['required', Rule::in(array_keys(config('clinic.colleges')))]
                : 'nullable',
        ]);

        if ($selectedRole && $selectedRole->name === 'Doctor') {
            $user->doctorProfile()->firstOrCreate([], [
                'availability' => 'available',
                'prc_number' => $user->license_number,
                'signature_status' => 'not_uploaded',
            ]);
        }

        $userFields = $request->only([
            'role_id',
            'email',
            'username',
            'first_name',
            'middle_name',
            'last_name',
            'gender',
            'civil_status',
            'age',
            'birthdate',
            'present_address',
            'home_address',
            'phone_number',
        ]);

        // Do not clear a stored license when the selected role does not use it
        // and the role-specific input is intentionally hidden.
        if ($requiresLicense) {
            $userFields['license_number'] = $validated['license_number'];
        }

        $user->fill($userFields);

        if ($request->hasFile('avatar') && $request->file('avatar')->isValid()) {
            $request->validate([
                'avatar' => 'nullable|image|max:2048|mimes:jpg,jpeg,png',
            ]);

            $avatar = $request->file('avatar');
            $storage = Storage::disk('public');
            $filePath = $storage->putFile('avatars', new File($avatar), 'public');
            $user->avatar = Storage::url($filePath);
        }

        if ($request->filled('password')) {
            $user->password = bcrypt($request->password);
        }

        $user->save();

        if ($isStudent) {
            $user->student()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'student_id_number' => $validated['student_id_number'],
                    'college_department' => $validated['college_department'],
                    'contact_number' => $validated['phone_number'],
                    'first_name' => $validated['first_name'],
                    'middle_name' => $validated['middle_name'],
                    'last_name' => $validated['last_name'],
                    'email' => $validated['email'],
                    'gender' => $validated['gender'],
                    'birth_date' => $validated['birthdate'],
                    'age' => $validated['age'],
                    'civil_status' => $validated['civil_status'],
                    'home_address' => $request->home_address,
                    'present_address' => $validated['present_address'],
                ]
            );
        }

        // Patient portal identity is stored in users/students, while the nurse and
        // doctor workspaces read the linked patients row. Keep both views of the
        // same person synchronized after an administrator edits the user profile.
        $account = $user->patientAccount()->with('patient')->first();
        if ($account && ! $account->patient_id && $account->identifier) {
            $matchingPatient = \App\Patient::where('id_number', $account->identifier)->first();
            if ($matchingPatient) {
                $account->update(['patient_id' => $matchingPatient->id]);
                $account->setRelation('patient', $matchingPatient);
            }
        }
        if ($account && $account->patient) {
            $student = $user->student()->first();
            $account->patient->update([
                'first_name' => $user->first_name,
                'middle_name' => $user->middle_name,
                'last_name' => $user->last_name,
                'gender' => $user->gender,
                'email' => $user->email,
                'phone_number' => $user->phone_number,
                'civil_status' => $user->civil_status,
                'age' => $user->age,
                'birthdate' => $user->birthdate,
                'home_address' => $user->home_address,
                'present_address' => $user->present_address,
                'college_department' => optional($student)->college_department
                    ?: $account->patient->college_department,
                'type' => $account->type_label,
                'avatar' => $user->avatar,
                'updated_by' => $request->user()->id,
            ]);
        }

        ActivityLogger::log('updated user (' . $user->fullName() . ')');

        return redirect()->back()->with('success', 'User has been updated successfully.');
    }

    /**
     * Soft delete (archive) user.
     */
    public function destroy($id, ArchiveWorkflowService $archives)
    {
        $user = User::findOrFail($id);

        // prevent deleting the admin itself
        if ($user->role->name === 'Administrator') {
            return redirect()->back()->with('error', 'You cannot archive an Administrator account.');
        }

        try { $archives->archiveUser($user->id, auth()->id()); }
        catch (\DomainException $e) { return redirect()->back()->with('error', $e->getMessage()); }
        return redirect()->back()->with('success', 'User and linked patient profile archived successfully. Historical clinical records were preserved.');
    }

    /**
     * Disable permanent delete.
     */
    public function deleteUser($id)
    {
        return redirect()->back()->with('error', 'Permanent deletion is disabled. Please contact the system administrator.');
    }

    /**
     * Restore archived user.
     */
    public function restoreUser($id, ArchiveWorkflowService $archives)
    {
        $user = User::withTrashed()->find($id);

        if (!$user) {
            return redirect()->back()->with('error', 'Unable to restore user.');
        }

        $archives->restoreUser($id, auth()->id());
        return redirect()->back()->with('success', 'User restored successfully.');
    }
}
