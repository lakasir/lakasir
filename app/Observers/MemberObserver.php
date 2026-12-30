<?php

namespace App\Observers;

use App\Models\Tenants\Member;
use Illuminate\Support\Facades\DB;

class MemberObserver
{
    /**
     * The next customer code numbers only the codes this observer generates
     * (`CUS####`). A code typed by hand can be anything, and reading its
     * digits used to produce 0 — or a number that was already taken — which
     * the unique index then rejected.
     */
    public function creating(Member $member)
    {
        if ($member->code) {
            return;
        }

        $lastNumber = (int) Member::query()
            ->where('code', 'regexp', '^CUS[0-9]{1,15}$')
            ->max(DB::raw('CAST(SUBSTRING(code, 4) AS UNSIGNED)'));

        $member->code = 'CUS'.str_pad((string) ($lastNumber + 1), 4, '0', STR_PAD_LEFT);
    }
}
