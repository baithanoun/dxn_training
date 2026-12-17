<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;

/** A team leader edits the basic data and password of their own direct members (sponsor link). */
class LeaderMemberController extends Controller
{
    public function update(Request $request, string $id)
    {
        $member = $this->ownMember($request, $id);
        // App sends camelCase (project convention).
        $data = $request->validate([
            'fullName' => 'sometimes|string|max:255',
            'email' => 'sometimes|nullable|email|max:255|unique:users,email,'.$member->id,
            'phone' => 'sometimes|nullable|string|max:32|unique:users,phone,'.$member->id,
            'gender' => 'sometimes|nullable|in:male,female',
        ], [], ['fullName' => 'الاسم', 'email' => 'البريد', 'phone' => 'الهاتف']);

        if (array_key_exists('fullName', $data)) {
            $member->name = $data['fullName'];
        }
        foreach (['email', 'phone', 'gender'] as $key) {
            if (array_key_exists($key, $data)) {
                $member->{$key} = $data[$key];
            }
        }
        if (! $member->email && ! $member->phone) {
            return response()->json(['message' => 'يجب أن يبقى بريد أو هاتف للدخول', 'errors' => ['email' => ['يجب أن يبقى بريد أو هاتف للدخول']]], 422);
        }
        $member->save();

        return new UserResource($member);
    }

    /** Set a new password; the member must pick their own at next login and is signed out elsewhere. */
    public function password(Request $request, string $id)
    {
        $member = $this->ownMember($request, $id);
        $data = $request->validate(['password' => 'required|string|min:8'], [], ['password' => 'كلمة المرور']);

        $member->forceFill(['password' => $data['password'], 'must_change_password' => true])->save();
        $member->tokens()->delete();

        return response()->noContent();
    }

    private function ownMember(Request $request, string $id): User
    {
        $leader = $request->user();
        abort_unless($leader->role === 'leader', 403, 'متاح لقائد الفريق فقط');

        return User::where('sponsor_id', $leader->id)->where('role', 'trainee')->findOrFail($id);
    }
}
