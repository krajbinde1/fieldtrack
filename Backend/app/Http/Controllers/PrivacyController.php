<?php

namespace App\Http\Controllers;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PrivacyController extends Controller
{
    public function show(): View
    {
        $path = dirname(base_path()).DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'play-store'.DIRECTORY_SEPARATOR.'PRIVACY_POLICY.md';
        $markdown = is_file($path)
            ? (string) file_get_contents($path)
            : 'The SkillNexus privacy policy draft is not available on this server.';

        return view('privacy.show', [
            'policy' => Str::markdown($markdown),
        ]);
    }

    public function deletionForm(): View
    {
        return view('privacy.deletion');
    }

    public function storeDeletion(Request $request): View
    {
        $validated = $request->validate([
            'login_id' => ['required', 'string', 'max:255'],
            'statement' => ['nullable', 'string', 'max:2000'],
        ]);

        $userId = User::query()->where('login_id', $validated['login_id'])->value('id');

        AccountDeletionRequest::query()->create([
            'user_id' => $userId,
            'login_id' => $validated['login_id'],
            'channel' => 'web',
            'statement' => $validated['statement'] ?? null,
            'status' => 'pending',
        ]);

        return view('privacy.deletion', [
            'submitted' => true,
        ]);
    }
}
