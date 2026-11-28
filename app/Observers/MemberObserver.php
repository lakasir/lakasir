<?php

namespace App\Observers;

use App\Models\Tenants\Member;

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

        $lastCode = Member::query()
            ->where('code', 'like', '%CUS%')
            ->orderByRaw('LENGTH(code) desc, code desc')
            ->value('code');

        $lastNumber = $lastCode ? (int) substr($lastCode, 3) : 0;

        $member->code = 'CUS'.str_pad((string) ($lastNumber + 1), 4, '0', STR_PAD_LEFT);
    }
}
