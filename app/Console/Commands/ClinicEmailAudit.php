<?php

namespace App\Console\Commands;

use App\User;
use Illuminate\Console\Command;

class ClinicEmailAudit extends Command
{
    protected $signature = 'clinic:audit-emails';
    protected $description = 'Report legacy email readiness without modifying accounts';

    public function handle()
    {
        $users = User::withTrashed()->with(['role', 'patientAccount'])->get();
        $valid = $users->filter(fn ($u) => filter_var($u->email, FILTER_VALIDATE_EMAIL));
        $duplicates = $users->groupBy(fn ($u) => strtolower(trim((string) $u->email)))->filter(fn ($g) => $g->count() > 1);
        $this->table(['Category', 'Count'], [
            ['Existing staff with email', $users->filter(fn ($u) => ! $u->patientAccount && $u->email)->count()],
            ['Existing patients with email', $users->filter(fn ($u) => $u->patientAccount && $u->email)->count()],
            ['Existing patients without email', $users->filter(fn ($u) => $u->patientAccount && ! $u->email)->count()],
            ['Duplicate normalized emails', $duplicates->count()],
            ['Invalid email formats', $users->count() - $valid->count()],
        ]);
        return ($duplicates->isEmpty() && $valid->count() === $users->count()) ? 0 : 1;
    }
}
