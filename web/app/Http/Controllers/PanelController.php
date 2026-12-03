<?php

namespace App\Http\Controllers;

use App\Models\StudyGroup;
use Illuminate\Http\Request;

class PanelController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $groups = match (true) {
            $user->isAdmin() => StudyGroup::with('teacher')->latest()->get(),
            $user->isTeacher() => $user->taughtGroups()->with('teacher')->latest()->get(),
            default => $user->memberGroups()->with('teacher')->latest()->get(),
        };

        // Clases en vivo de mis grupos, para entrar con un clic.
        $live = \App\Models\Lesson::with('group')
            ->where('status', \App\Models\Lesson::LIVE)
            ->whereIn('study_group_id', $groups->pluck('id'))
            ->get();

        return view('panel', compact('groups', 'live'));
    }
}
