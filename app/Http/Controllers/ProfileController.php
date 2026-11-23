<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\HseReport;
use App\Models\HseReportAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;

class ProfileController extends Controller
{
    /**
     * Display the user's profile: identity card, activity summary and password change.
     */
    public function edit(Request $request)
    {
        $user = $request->user();

        return Inertia::render('Profile/Edit', [
            'user' => $user->only('id', 'name', 'email', 'role', 'created_at'),
            'canEditIdentity' => $this->canEditIdentity($user),
            'stats' => [
                'reports' => HseReport::where('user_id', $user->id)->count(),
                'open_actions' => HseReportAction::open()->where('assigned_to', $user->id)->count(),
                'overdue_actions' => HseReportAction::overdue()->where('assigned_to', $user->id)->count(),
                'unread_notifications' => $user->unreadNotifications()->count(),
            ],
            'status' => session('status'),
            'labels' => array_filter(__('messages'), 'is_string'),
        ]);
    }

    /**
     * Update name / email. Employees cannot change their own identity: the email is their login
     * and the name appears on official reports, so an admin changes these from user management.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        abort_unless($this->canEditIdentity($request->user()), 403);

        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    private function canEditIdentity($user): bool
    {
        return $user->isAdmin() || $user->isHseOfficer();
    }
}
