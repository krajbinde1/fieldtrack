<?php

namespace App\Http\Controllers;

use App\Services\AccountDeletionService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PrivacyController extends Controller
{
    public function __construct(private readonly AccountDeletionService $deletions) {}

    public function show(): View
    {
        $path = dirname(base_path()).DIRECTORY_SEPARATOR.'docs'.DIRECTORY_SEPARATOR.'play-store'.DIRECTORY_SEPARATOR.'PRIVACY_POLICY.md';
        $markdown = is_file($path)
            ? (string) file_get_contents($path)
            : 'The SkillNexus privacy policy is not available on this server.';

        return view('privacy.show', [
            'policy' => Str::markdown($markdown),
            'brand' => config('brand'),
        ]);
    }

    public function deletionForm(): View
    {
        return view('privacy.deletion', [
            'brand' => config('brand'),
        ]);
    }

    public function storeDeletion(Request $request): View
    {
        $validated = $request->validate([
            'login_id' => ['required', 'string', 'max:255'],
            'contact' => ['required', 'string', 'max:255'],
            'statement' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->deletions->submitFromWeb(
            $validated['login_id'],
            $validated['contact'],
            $validated['statement'] ?? null,
        );

        return view('privacy.deletion', [
            'brand' => config('brand'),
            'submitted' => true,
        ]);
    }
}
