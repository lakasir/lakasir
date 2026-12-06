<?php

namespace App\Http\Controllers\Api\Tenants;

use App\Http\Controllers\Controller;
use App\Models\Tenants\User;
use Illuminate\Http\Request;

class RegisterFCMTokenController extends Controller
{
    public function __invoke(Request $request)
    {
        $request->validate([
            'fcm_token' => ['required', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $user->update(['fcm_token' => $request->input('fcm_token')]);

        return $this->success([]);
    }
}
