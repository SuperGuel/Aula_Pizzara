<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\StudyGroup;
use App\Services\Realtime;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LessonController extends Controller
{
    public function store(Request $request, StudyGroup $group): RedirectResponse
    {
        abort_unless($group->isManagedBy($request->user()), 403);

        $data = $request->validate(['title' => ['required', 'string', 'max:120']]);
        $group->lessons()->create(['title' => $data['title']]);

        return back()->with('status', 'Clase creada.');
    }

    public function start(Request $request, Lesson $lesson): RedirectResponse
    {
        abort_unless($lesson->group->isManagedBy($request->user()), 403);

        if ($lesson->status !== Lesson::SCHEDULED) {
            return back()->withErrors(['lesson' => 'Esta clase ya empezó o ya terminó.']);
        }

        try {
            $lesson->update([
                'status' => Lesson::LIVE,
                'live_slot' => $lesson->study_group_id, // la columna es única: solo una clase en vivo por grupo
                'started_at' => now(),
            ]);
        } catch (QueryException) {
            return back()->withErrors(['lesson' => 'Ya hay otra clase en vivo en este grupo. Termínala primero.']);
        }

        return redirect()->route('lessons.room', $lesson);
    }

    public function finish(Request $request, Lesson $lesson, Realtime $realtime): RedirectResponse
    {
        abort_unless($lesson->group->isManagedBy($request->user()), 403);

        if (! $lesson->isLive()) {
            return back()->withErrors(['lesson' => 'La clase no está en vivo.']);
        }

        $lesson->update(['status' => Lesson::FINISHED, 'live_slot' => null, 'ended_at' => now()]);
        $realtime->closeLesson($lesson);

        return redirect()->route('groups.show', $lesson->group)->with('status', 'Clase terminada.');
    }

    /** La pantalla del aula con la pizarra. */
    public function room(Request $request, Lesson $lesson)
    {
        $role = $lesson->roleFor($request->user());
        abort_if($role === null, 403);

        if (! $lesson->isLive()) {
            return redirect()->route('groups.show', $lesson->group)
                ->withErrors(['lesson' => 'Esa clase no está en vivo.']);
        }

        return view('lessons.room', compact('lesson', 'role'));
    }
}
